<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Models\Product;
use Illuminate\Database\Eloquent\Collection;

final class GetRelatedProducts
{
    /** @return Collection<int, Product> */
    public function handle(Product $product, int $limit = 4): Collection
    {
        return Product::query()
            ->visible()
            ->with(['store', 'category', 'images'])
            ->where('products.id', '!=', $product->id)
            ->where('products.category_id', $product->category_id)
            ->orderByDesc('products.sold_count')
            ->orderByDesc('products.id')
            ->limit(max(1, min(12, $limit)))
            ->get();
    }
}
