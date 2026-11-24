<?php

declare(strict_types=1);

namespace App\Modules\Cart\Http\Resources;

use App\Modules\Cart\Models\Cart;
use App\Modules\Cart\Models\CartItem;
use App\Shared\Money\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A sacola vem com os preços actuais calculados no servidor. O cliente nunca envia preços.
 *
 * @mixin Cart
 */
final class CartResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $currency = $this->items->first()?->variant->currency ?? 'AOA';
        $subtotal = Money::zero($currency);

        $lines = $this->items->map(function (CartItem $item) use (&$subtotal): array {
            $variant = $item->variant;
            $unit = Money::of($variant->price_amount, $variant->currency);
            $total = $unit->times($item->quantity);
            $subtotal = $subtotal->add($total);

            return [
                'product' => $variant->product->slug,
                'variant_id' => $variant->public_id,
                'quantity' => $item->quantity,
                'available' => $variant->available(),
                'unit_price' => $unit->toArray(),
                'line_total' => $total->toArray(),
            ];
        })->values()->all();

        return [
            'items' => $lines,
            'item_count' => (int) $this->items->sum('quantity'),
            'subtotal' => $subtotal->toArray(),
        ];
    }
}
