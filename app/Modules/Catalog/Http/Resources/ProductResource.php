<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Resources;

use App\Modules\Catalog\Models\Media;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Shared\Money\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Produto na montra. As variantes só aparecem quando carregadas (detalhe).
 *
 * @mixin Product
 */
final class ProductResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $compareAt = $this->compare_at_amount;
        $oldPrice = $compareAt !== null && $compareAt > $this->price_amount
            ? Money::of($compareAt, $this->currency)->toArray()
            : null;
        $images = $this->images;

        return [
            'id' => $this->public_id,
            'slug' => $this->slug,
            'name' => $this->name,
            'description' => $this->description,
            'brand' => $this->brand,
            'condition' => $this->condition->value,
            'category' => [
                'slug' => $this->category->slug,
                'name' => $this->category->name,
            ],
            'store' => [
                'id' => $this->store->public_id,
                'slug' => $this->store->slug,
                'name' => $this->store->name,
            ],
            'price' => Money::of($this->price_amount, $this->currency)->toArray(),
            'old_price' => $oldPrice,
            'rating' => $this->rating_avg,
            'reviews' => $this->rating_count,
            'sold' => $this->sold_count,
            'stock' => $this->stock_total,
            'featured' => $this->is_featured,
            'image' => $images->first()?->url(),
            'images' => $images->map(fn (Media $image): array => [
                'url' => $image->url(),
                'alt' => $image->alt ?? $this->name,
            ])->values()->all(),
            'variants' => $this->whenLoaded('variants', fn () => $this->variants
                ->where('is_active', true)
                ->map(fn (ProductVariant $variant): array => [
                    'id' => $variant->public_id,
                    'sku' => $variant->sku,
                    'attributes' => $variant->attributes ?? [],
                    'price' => Money::of($variant->price_amount, $variant->currency)->toArray(),
                    'old_price' => $variant->compare_at_amount !== null && $variant->compare_at_amount > $variant->price_amount
                        ? Money::of($variant->compare_at_amount, $variant->currency)->toArray()
                        : null,
                    'stock' => $variant->available(),
                ])->values()->all()),
        ];
    }
}
