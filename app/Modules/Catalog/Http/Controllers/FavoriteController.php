<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Controllers;

use App\Models\User;
use App\Modules\Catalog\Actions\AddFavorites;
use App\Modules\Catalog\Actions\ListFavorites;
use App\Modules\Catalog\Http\Resources\ProductResource;
use App\Modules\Catalog\Models\Favorite;
use App\Modules\Catalog\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;

final class FavoriteController extends Controller
{
    public function index(Request $request, ListFavorites $listFavorites): AnonymousResourceCollection
    {
        return ProductResource::collection($listFavorites->handle($this->user($request)));
    }

    public function store(Request $request, string $slug, AddFavorites $addFavorites): Response
    {
        Product::query()->visible()->where('products.slug', $slug)->firstOrFail();

        $addFavorites->handle($this->user($request), [$slug]);

        return response()->noContent();
    }

    public function destroy(Request $request, string $slug): Response
    {
        $productId = Product::query()->withTrashed()->where('slug', $slug)->value('id');

        if ($productId !== null) {
            Favorite::query()
                ->where('user_id', $this->user($request)->id)
                ->where('product_id', $productId)
                ->delete();
        }

        return response()->noContent();
    }

    public function merge(Request $request, AddFavorites $addFavorites, ListFavorites $listFavorites): AnonymousResourceCollection
    {
        $data = $request->validate([
            'slugs' => ['required', 'array', 'max:100'],
            'slugs.*' => ['required', 'string', 'max:160'],
        ]);

        $user = $this->user($request);
        $addFavorites->handle($user, array_values(array_map('strval', $data['slugs'])));

        return ProductResource::collection($listFavorites->handle($user));
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
