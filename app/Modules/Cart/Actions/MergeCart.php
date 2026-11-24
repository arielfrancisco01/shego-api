<?php

declare(strict_types=1);

namespace App\Modules\Cart\Actions;

use App\Models\User;
use App\Modules\Cart\Models\Cart;
use App\Modules\Cart\Models\CartItem;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;

final class MergeCart
{
    /**
     * Junta a sacola de visitante (guardada no navegador) à do utilizador ao iniciar sessão.
     * Soma às linhas existentes, limita ao stock e ao máximo por linha, e ignora produtos
     * inexistentes, invisíveis ou esgotados (nunca falha por causa de uma linha).
     *
     * @param  list<array{product: string, quantity: int}>  $lines
     */
    public function handle(User $user, array $lines): void
    {
        $cart = Cart::query()->firstOrCreate(['user_id' => $user->id]);

        foreach ($lines as $line) {
            $product = Product::query()->visible()->where('products.slug', $line['product'])->first();

            if ($product === null) {
                continue;
            }

            $variant = $product->variants()->where('is_active', true)->get()
                ->first(fn (ProductVariant $candidate) => $candidate->available() > 0);

            if ($variant === null) {
                continue;
            }

            $existing = CartItem::query()
                ->where('cart_id', $cart->id)
                ->where('variant_id', $variant->id)
                ->value('quantity');

            $quantity = min(
                Cart::MAX_PER_LINE,
                $variant->available(),
                (is_numeric($existing) ? (int) $existing : 0) + $line['quantity'],
            );

            CartItem::query()->updateOrCreate(
                ['cart_id' => $cart->id, 'variant_id' => $variant->id],
                ['quantity' => $quantity],
            );
        }
    }
}
