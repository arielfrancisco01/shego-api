<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Models\User;
use App\Modules\Catalog\Models\Product;
use Illuminate\Database\Eloquent\Collection;

final class ListFavorites
{
    /**
     * Favoritos visíveis do utilizador, do mais recente para o mais antigo.
     *
     * @return Collection<int, Product>
     */
    public function handle(User $user): Collection
    {
        return Product::query()
            ->visible()
            ->with(['store', 'category', 'images'])
            ->join('favorites', 'favorites.product_id', '=', 'products.id')
            ->where('favorites.user_id', $user->id)
            ->orderByDesc('favorites.id')
            ->select('products.*')
            ->get();
    }
}
