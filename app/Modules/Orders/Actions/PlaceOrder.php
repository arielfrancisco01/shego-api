<?php

declare(strict_types=1);

namespace App\Modules\Orders\Actions;

use App\Models\User;
use App\Modules\Cart\Actions\LoadCart;
use App\Modules\Catalog\Actions\RecalculateProductSummary;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Inventory\Models\InventoryMovement;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Enums\SellerOrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderItem;
use App\Modules\Orders\Models\SellerOrder;
use App\Modules\Payments\Enums\PaymentMethod;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Support\CommissionRate;
use App\Modules\Shipping\Enums\DeliveryStatus;
use App\Modules\Shipping\Models\Delivery;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class PlaceOrder
{
    public function __construct(
        private readonly LoadCart $loadCart,
        private readonly RecalculateProductSummary $recalculate,
        private readonly RecordOrderEvent $recordEvent,
    ) {
    }

    /**
     * Transforma a sacola do utilizador numa encomenda (uma sub-encomenda por loja).
     * Preços e stock vêm sempre da base de dados, nunca do cliente. É idempotente por
     * `$idempotencyKey`: repetir o pedido devolve a mesma encomenda sem criar outra.
     *
     * @param  array<string, mixed>  $addressSnapshot
     * @return array{order: Order, created: bool, delivery_code: string|null}
     */
    public function handle(User $user, array $addressSnapshot, PaymentMethod $method, string $idempotencyKey): array
    {
        abort_unless($user->hasVerifiedEmail(), 403, 'Confirme o seu e-mail antes de finalizar a compra.');

        $existing = $this->findExisting($user, $idempotencyKey);

        if ($existing !== null) {
            return ['order' => $existing, 'created' => false, 'delivery_code' => null];
        }

        try {
            return DB::transaction(fn(): array => $this->place($user, $addressSnapshot, $method, $idempotencyKey));
        } catch (UniqueConstraintViolationException) {
            // Dois pedidos simultâneos com a mesma chave: fica o primeiro.
            $order = $this->findExisting($user, $idempotencyKey);
            if ($order === null) {
                throw new \RuntimeException('Não foi possível criar a encomenda.');
            }

            return ['order' => $order, 'created' => false, 'delivery_code' => null];
        }
    }

    private function findExisting(User $user, string $key): ?Order
    {
        return Order::query()->where('user_id', $user->id)->where('idempotency_key', $key)->first();
    }

    /**
     * @param  array<string, mixed>  $addressSnapshot
     * @return array{order: Order, created: bool, delivery_code: string|null}
     */
    private function place(User $user, array $addressSnapshot, PaymentMethod $method, string $key): array
    {
        $lines = $this->loadCart->handle($user)->items;

        if ($lines->isEmpty()) {
            throw ValidationException::withMessages(['cart' => ['A sua sacola está vazia.']]);
        }

        // Bloqueia as variantes por ordem de id (evita deadlocks) e confirma o stock.
        $variants = ProductVariant::query()
            ->whereIn('id', $lines->pluck('variant_id'))
            ->orderBy('id')
            ->lockForUpdate()
            ->with('product')
            ->get()
            ->keyBy('id');

        foreach ($lines as $line) {
            $variant = $variants->get($line->variant_id);
            $available = $variant instanceof ProductVariant ? $variant->available() : 0;

            if ($variant === null || $line->quantity > $available) {
                $name = $variant !== null ? $variant->product->name : 'produto';

                throw ValidationException::withMessages([
                    'items' => ["Sem stock suficiente para {$name}. Disponível: {$available}."],
                ]);
            }
        }

        $currency = $variants->first()->currency ?? 'AOA';
        $lineTotal = fn($line): int => ($variants->get($line->variant_id)->price_amount ?? 0) * $line->quantity;
        $subtotal = (int) $lines->sum($lineTotal);

        $order = Order::query()->create([
            'number' => 'PENDING-' . Str::ulid(),
            'user_id' => $user->id,
            'status' => OrderStatus::Placed->value,
            'currency' => $currency,
            'subtotal_amount' => $subtotal,
            'shipping_amount' => 0,
            'total_amount' => $subtotal,
            'shipping_address' => $addressSnapshot,
            'idempotency_key' => $key,
            'placed_at' => now(),
        ]);
        $order->forceFill(['number' => sprintf('SH-%s-%06d', now()->format('Y'), $order->id)])->save();

        $this->recordEvent->handle($order, 'order_placed', null, OrderStatus::Placed->value, $user);

        $rate = CommissionRate::get();

        foreach ($lines->groupBy(fn($line) => $variants->get($line->variant_id)?->product->store_id) as $storeId => $storeLines) {
            $sellerOrder = SellerOrder::query()->create([
                'order_id' => $order->id,
                'store_id' => (int) $storeId,
                'status' => SellerOrderStatus::Pending->value,
                'subtotal_amount' => (int) $storeLines->sum($lineTotal),
                'commission_amount' => 0,
            ]);

            foreach ($storeLines as $line) {
                $variant = $variants->get($line->variant_id);
                if ($variant === null) {
                    continue;
                }

                $commission = (int) round($variant->price_amount * $line->quantity * $rate / 10000);

                OrderItem::query()->create([
                    'seller_order_id' => $sellerOrder->id,
                    'product_id' => $variant->product_id,
                    'variant_id' => $variant->id,
                    'product_slug' => $variant->product->slug,
                    'name' => $variant->product->name,
                    'sku' => $variant->sku,
                    'unit_price_amount' => $variant->price_amount,
                    'quantity' => $line->quantity,
                    'line_total_amount' => $variant->price_amount * $line->quantity,
                    'commission_rate_bps' => $rate,
                    'commission_amount' => $commission,
                ]);

                $sellerOrder->increment('commission_amount', $commission);

                $variant->decrement('stock_on_hand', $line->quantity);

                InventoryMovement::query()->create([
                    'variant_id' => $variant->id,
                    'type' => InventoryMovement::SALE,
                    'quantity' => -$line->quantity,
                    'reference_type' => $order->getMorphClass(),
                    'reference_id' => $order->id,
                    'actor_id' => $user->id,
                ]);
            }
        }

        Payment::query()->create([
            'order_id' => $order->id,
            'method' => $method->value,
            'status' => PaymentStatus::Pending->value,
            'amount' => $subtotal,
            'currency' => $currency,
        ]);

        $code = Delivery::newCode();
        $delivery = new Delivery([
            'order_id' => $order->id,
            'status' => DeliveryStatus::AwaitingCourier->value,
        ]);
        $delivery->setCode($code);
        $delivery->save();

        $lines->each(fn($line) => $line->delete());

        foreach ($variants->pluck('product')->unique('id') as $product) {
            $this->recalculate->handle($product);
        }

        return ['order' => $order, 'created' => true, 'delivery_code' => $code];
    }
}
