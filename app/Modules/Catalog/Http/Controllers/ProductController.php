<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Controllers;

use App\Modules\Catalog\Actions\GetRelatedProducts;
use App\Modules\Catalog\Actions\ListProducts;
use App\Modules\Catalog\Http\Requests\ListProductsRequest;
use App\Modules\Catalog\Http\Resources\ProductResource;
use App\Modules\Catalog\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Routing\Controller;

final class ProductController extends Controller
{
    public function index(ListProductsRequest $request, ListProducts $listProducts): AnonymousResourceCollection
    {
        return ProductResource::collection($listProducts->handle($request->validated()));
    }

    public function show(string $slug): ProductResource
    {
        $product = Product::query()
            ->visible()
            ->with(['store', 'category', 'images', 'variants'])
            ->where('products.slug', $slug)
            ->firstOrFail();

        return new ProductResource($product);
    }

    public function related(Request $request, string $slug, GetRelatedProducts $getRelated): AnonymousResourceCollection
    {
        $product = Product::query()->visible()->where('products.slug', $slug)->firstOrFail();

        return ProductResource::collection($getRelated->handle($product, $request->integer('limit', 4)));
    }
}
