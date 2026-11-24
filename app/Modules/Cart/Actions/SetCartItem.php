<?php

declare(strict_types=1);

namespace App\Modules\Cart\Actions;

use App\Models\User;
use App\Modules\Cart\Models\Cart;
use App\Modules\Cart\Models\CartItem;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use Illuminate\Validation\ValidationException;

final class SetCartItem
{
    /**
     * Define (não soma) a quantidade de um produto na sacola. Quantidade 0 remove a linha.
     * Sem `$variantPublicId` usa a primeira variante activa com stock.
     */
    public function handle(User $user, string $productSlug, ?string $variantPublicId, int $quantity): void
    {
        $cart = Cart::query()->firstOrCreate(['user_id' => $user->id]);

        if ($quantity === 0) {
            $this->remove($cart, $productSlug, $variantPublicId);

            return;
        }

        $product = Product::query()->visible()->where('products.slug', $productSlug)->firstOrFail();
        $variant = $this->resolveVariant($product, $variantPublicId);

        $available = $variant->available();

        if ($quantity > $available) {
            throw ValidationException::withMessages([
                'quantity' => [$available === 0
                    ? 'Este produto está esgotado.'
                    : "Só existem {$available} unidades disponíveis."],
            ]);
        }

        CartItem::query()->updateOrCreate(
            ['cart_id' => $cart->id, 'variant_id' => $variant->id],
            ['quantity' => $quantity],
        );
    }

    private function remove(Cart $cart, string $productSlug, ?string $variantPublicId): void
    {
        $productId = Product::query()->withTrashed()->where('slug', $productSlug)->value('id');

        if ($productId === null) {
            return;
        }

        $variants = ProductVariant::query()->withTrashed()->where('product_id', $productId);

        if ($variantPublicId !== null) {
            $variants->where('public_id', $variantPublicId);
        }

        CartItem::query()
            ->where('cart_id', $cart->id)
            ->whereIn('variant_id', $variants->select('id'))
            ->delete();
    }

    private function resolveVariant(Product $product, ?string $variantPublicId): ProductVariant
    {
        $variants = $product->variants()->where('is_active', true)->get();

        $variant = $variantPublicId !== null
            ? $variants->firstWhere('public_id', $variantPublicId)
            : ($variants->first(fn (ProductVariant $candidate) => $candidate->available() > 0) ?? $variants->first());

        if (! $variant instanceof ProductVariant) {
            throw ValidationException::withMessages(['variant_id' => ['Variante inválida para este produto.']]);
        }

        return $variant;
    }
}
