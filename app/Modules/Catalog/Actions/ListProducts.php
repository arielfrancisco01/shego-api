<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Models\Product;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

final class ListProducts
{
    public const SORTS = ['featured', 'newest', 'popular', 'rating', 'price_asc', 'price_desc'];

    public const MAX_SLUGS = 48;

    /**
     * @param  array<string, mixed>  $filters  q, category, slugs (CSV), price_min, price_max (unidades menores),
     *                                         on_sale, rating_min, featured, sort, per_page
     * @return LengthAwarePaginator<int, Product>
     */
    public function handle(array $filters): LengthAwarePaginator
    {
        $query = Product::query()->visible()->with(['store', 'category', 'images']);

        $this->applyFilters($query, $filters);
        $this->applySort($query, is_string($filters['sort'] ?? null) ? $filters['sort'] : 'featured');

        $perPage = is_numeric($filters['per_page'] ?? null) ? (int) $filters['per_page'] : 12;

        return $query->paginate(max(1, min(48, $perPage)))->withQueryString();
    }

    /**
     * @param  Builder<Product>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyFilters(Builder $query, array $filters): void
    {
        // Lista de slugs separados por vírgula (usada pela sacola e pelos favoritos).
        if (is_string($filters['slugs'] ?? null)) {
            $slugs = array_values(array_filter(array_map('trim', explode(',', $filters['slugs']))));

            if ($slugs !== []) {
                $query->whereIn('products.slug', array_slice($slugs, 0, self::MAX_SLUGS));
            }
        }

        $text = is_string($filters['q'] ?? null) ? trim(str_replace(['%', '_', '\\'], ' ', $filters['q'])) : '';

        if ($text !== '') {
            $like = '%'.$text.'%';
            $query->where(function (Builder $where) use ($like): void {
                $where->where('products.name', 'like', $like)
                    ->orWhereHas('category', fn (Builder $category) => $category->where('name', 'like', $like))
                    ->orWhereHas('store', fn (Builder $store) => $store->where('name', 'like', $like));
            });
        }

        // Aceita o nome ("Acessórios") ou o slug ("acessorios") da categoria.
        if (is_string($filters['category'] ?? null) && trim($filters['category']) !== '') {
            $slug = Str::slug($filters['category']);
            $query->whereHas('category', fn (Builder $category) => $category->where('slug', $slug));
        }

        if (isset($filters['price_min']) && is_numeric($filters['price_min'])) {
            $query->where('products.price_amount', '>=', (int) $filters['price_min']);
        }

        if (isset($filters['price_max']) && is_numeric($filters['price_max'])) {
            $query->where('products.price_amount', '<=', (int) $filters['price_max']);
        }

        if (! empty($filters['on_sale'])) {
            $query->whereNotNull('products.compare_at_amount')
                ->whereColumn('products.compare_at_amount', '>', 'products.price_amount');
        }

        if (isset($filters['rating_min']) && is_numeric($filters['rating_min'])) {
            $query->where('products.rating_avg', '>=', (float) $filters['rating_min']);
        }

        if (! empty($filters['featured'])) {
            $query->where('products.is_featured', true);
        }
    }

    /** @param  Builder<Product>  $query */
    private function applySort(Builder $query, string $sort): void
    {
        match ($sort) {
            'newest' => $query->orderByDesc('products.published_at')->orderByDesc('products.id'),
            'popular' => $query->orderByDesc('products.sold_count')->orderByDesc('products.id'),
            'rating' => $query->orderByDesc('products.rating_avg')->orderByDesc('products.rating_count')->orderByDesc('products.id'),
            'price_asc' => $query->orderBy('products.price_amount')->orderBy('products.id'),
            'price_desc' => $query->orderByDesc('products.price_amount')->orderByDesc('products.id'),
            default => $query->orderByDesc('products.is_featured')->orderByDesc('products.sold_count')->orderByDesc('products.id'),
        };
    }
}
