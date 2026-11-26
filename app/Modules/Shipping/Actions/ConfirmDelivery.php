<?php

declare(strict_types=1);

namespace App\Modules\Shipping\Actions;

use App\Models\User;
use App\Modules\Orders\Actions\RecordOrderEvent;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Enums\SellerOrderStatus;
use App\Modules\Payments\Enums\PaymentMethod;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Shipping\Enums\DeliveryStatus;
use App\Modules\Shipping\Models\Delivery;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class ConfirmDelivery
{
    public function __construct(private readonly RecordOrderEvent $recordEvent) {}

    /**
     * O entregador digita o código de entrega ("assinatura") que o cliente recebeu.
     * Cinco tentativas erradas bloqueiam a entrega. Em pagamento na entrega, o pagamento
     * passa a pago (PROPOSTA: o entregador recebeu o dinheiro).
     */
    public function handle(User $courier, Delivery $delivery, string $code): Delivery
    {
        // A contagem de tentativas tem de sobreviver à excepção, por isso não usa a transacção do erro.
        $failure = null;

        $result = DB::transaction(function () use ($courier, $delivery, $code, &$failure): ?Delivery {
            $delivery = Delivery::query()->whereKey($delivery->id)->lockForUpdate()->firstOrFail();

            if ($delivery->courier_id !== $courier->id || $delivery->status !== DeliveryStatus::InTransit) {
                $failure = ValidationException::withMessages(['code' => ['A entrega ainda não pode ser confirmada.']]);

                return null;
            }

            if ($delivery->isLocked()) {
                $failure = new HttpException(429, 'Entrega bloqueada por demasiadas tentativas. Contacte o suporte.');

                return null;
            }

            if (! hash_equals($delivery->code(), $code)) {
                $attempts = $delivery->code_attempts + 1;
                $delivery->forceFill([
                    'code_attempts' => $attempts,
                    'code_locked_at' => $attempts >= Delivery::MAX_CODE_ATTEMPTS ? now() : null,
                ])->save();

                $left = max(0, Delivery::MAX_CODE_ATTEMPTS - $attempts);
                $failure = ValidationException::withMessages([
                    'code' => [$left > 0 ? "Código inválido. Restam {$left} tentativas." : 'Código inválido. A entrega foi bloqueada.'],
                ]);

                return null;
            }

            $order = $delivery->order;
            $this->recordEvent->handle($order, 'delivery_delivered', $delivery->status->value, DeliveryStatus::Delivered->value, $courier);

            $delivery->forceFill(['status' => DeliveryStatus::Delivered->value, 'delivered_at' => now()])->save();
            $order->sellerOrders()->update(['status' => SellerOrderStatus::Delivered->value]);
            $order->forceFill(['status' => OrderStatus::Completed->value])->save();

            $payment = $order->payment;
            if ($payment !== null && $payment->method === PaymentMethod::CashOnDelivery && $payment->status === PaymentStatus::Pending) {
                $payment->forceFill(['status' => PaymentStatus::Paid->value, 'paid_at' => now()])->save();
            }

            return $delivery;
        });

        if ($failure !== null) {
            throw $failure;
        }

        return $result ?? $delivery;
    }
}
