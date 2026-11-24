<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Models\User;
use App\Modules\Catalog\Models\Favorite;
use App\Modules\Catalog\Models\Product;

final class AddFavorites
{
    /**
     * Guarda favoritos por slug. Ignora slugs que não existem ou não estão visíveis
     * e é idempotente (repetir não duplica).
     *
     * @param  list<string>  $slugs
     */
    public function handle(User $user, array $slugs): void
    {
        $productIds = Product::query()->visible()->whereIn('products.slug', $slugs)->pluck('products.id');

        foreach ($productIds as $productId) {
            Favorite::query()->firstOrCreate(['user_id' => $user->id, 'product_id' => $productId]);
        }
    }
}
