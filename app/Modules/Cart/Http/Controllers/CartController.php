<?php

declare(strict_types=1);

namespace App\Modules\Cart\Http\Controllers;

use App\Models\User;
use App\Modules\Cart\Actions\LoadCart;
use App\Modules\Cart\Actions\MergeCart;
use App\Modules\Cart\Actions\SetCartItem;
use App\Modules\Cart\Http\Requests\MergeCartRequest;
use App\Modules\Cart\Http\Requests\SetCartItemRequest;
use App\Modules\Cart\Http\Resources\CartResource;
use App\Modules\Cart\Models\CartItem;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

final class CartController extends Controller
{
    public function show(Request $request, LoadCart $loadCart): CartResource
    {
        return new CartResource($loadCart->handle($this->user($request)));
    }

    public function setItem(SetCartItemRequest $request, SetCartItem $setCartItem, LoadCart $loadCart): CartResource
    {
        $user = $this->user($request);

        $setCartItem->handle(
            $user,
            $request->string('product')->toString(),
            $request->filled('variant_id') ? $request->string('variant_id')->toString() : null,
            $request->integer('quantity'),
        );

        return new CartResource($loadCart->handle($user));
    }

    public function clear(Request $request, LoadCart $loadCart): CartResource
    {
        $user = $this->user($request);
        $cart = $loadCart->handle($user);

        CartItem::query()->where('cart_id', $cart->id)->delete();

        return new CartResource($loadCart->handle($user));
    }

    public function merge(MergeCartRequest $request, MergeCart $mergeCart, LoadCart $loadCart): CartResource
    {
        $user = $this->user($request);

        /** @var list<array{product: string, quantity: int}> $items */
        $items = array_values(array_map(
            fn (array $item): array => ['product' => (string) $item['product'], 'quantity' => (int) $item['quantity']],
            $request->validated('items'),
        ));

        $mergeCart->handle($user, $items);

        return new CartResource($loadCart->handle($user));
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
