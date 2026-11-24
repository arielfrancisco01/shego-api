<?php

declare(strict_types=1);

namespace App\Modules\Cart\Actions;

use App\Models\User;
use App\Modules\Cart\Models\Cart;
use App\Modules\Cart\Models\CartItem;
use Illuminate\Database\Eloquent\Builder;

final class LoadCart
{
    /**
     * Carrinho do utilizador, só com linhas válidas: variante activa e produto ainda visível.
     * As linhas inválidas ficam de fora da resposta (e não bloqueiam o resto).
     */
    public function handle(User $user): Cart
    {
        $cart = Cart::query()->firstOrCreate(['user_id' => $user->id]);

        // Evita que a resposta de um carrinho acabado de criar saia com 201 em vez de 200.
        $cart->wasRecentlyCreated = false;

        $items = CartItem::query()
            ->where('cart_id', $cart->id)
            ->whereHas('variant', function (Builder $variant): void {
                $variant->where('is_active', true)
                    ->whereHas('product', fn (Builder $product) => $product->visible());
            })
            ->with('variant.product')
            ->orderBy('id')
            ->get();

        $cart->setRelation('items', $items);

        return $cart;
    }
}
