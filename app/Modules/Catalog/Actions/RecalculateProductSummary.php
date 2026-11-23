<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;

/**
 * Actualiza os campos desnormalizados do produto (preço, preço antigo, stock)
 * a partir das variantes activas. Chamar sempre que variantes ou stock mudarem.
 */
final class RecalculateProductSummary
{
    public function handle(Product $product): Product
    {
        $variants = $product->variants()->where('is_active', true)->get();

        /** @var ProductVariant|null $cheapest */
        $cheapest = $variants->sortBy('price_amount')->first();

        $product->forceFill([
            'price_amount' => $cheapest?->price_amount ?? 0,
            'compare_at_amount' => $cheapest?->compare_at_amount,
            'currency' => $cheapest?->currency ?? $product->currency,
            'stock_total' => (int) $variants->sum(fn ($variant) => $variant->available()),
        ])->save();

        return $product;
    }
}
