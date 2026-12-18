<?php

namespace App\Modules\Seller\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Actions\RecalculateProductSummary;
use App\Modules\Catalog\Enums\ProductStatus;
use App\Modules\Catalog\Models\Media;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Inventory\Models\InventoryMovement;
use App\Modules\Orders\Models\SellerOrder;
use App\Modules\Stores\Models\Store;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Endpoints do vendedor. Todas as rotas exigem sessão Sanctum e que o
 * utilizador esteja ligado à loja através de store_user.
 */
final class SellerController extends Controller
{
    private function authorizeStore(Request $request, string $storePublicId): Store
    {
        $store = Store::where('public_id', $storePublicId)->firstOrFail();

        if (! $store->users()->where('users.id', $request->user()->id)->exists()) {
            abort(403, 'Não és gestor desta loja.');
        }

        return $store;
    }

    /** Só lojas ativas de polos comerciais ativos podem criar ou alterar produtos e stock. */
    private function authorizeSelling(Request $request, string $storePublicId): Store
    {
        $store = $this->authorizeStore($request, $storePublicId);
        abort_unless($store->canSell(), 403, 'A tua loja ainda não está autorizada a vender: precisa de estar ativa num polo comercial ativo.');

        return $store;
    }

    public function stores(Request $request)
    {
        $stores = $request->user()->stores()->with('hub')->get();

        return response()->json(['data' => $stores->map(fn (Store $store) => [
            'id' => $store->public_id,
            'slug' => $store->slug,
            'name' => $store->name,
            'status' => $store->status->value,
            'can_sell' => $store->canSell(),
            'hub' => $store->hub?->name,
        ])]);
    }

    public function dashboard(Request $request)
    {
        $store = $this->authorizeStore($request, $request->query('store'));

        return response()->json([
            'data' => [
                'store' => [
                    'id' => $store->public_id,
                    'slug' => $store->slug,
                    'name' => $store->name,
                    'status' => $store->status->value,
                ],
                'today' => [
                    'orders' => SellerOrder::where('store_id', $store->id)->whereDate('created_at', today())->count(),
                    'revenue' => SellerOrder::where('store_id', $store->id)->whereDate('created_at', today())->sum('subtotal_amount'),
                ],
                'pending' => SellerOrder::where('store_id', $store->id)->where('status', 'pending')->count(),
                'active_products' => Product::where('store_id', $store->id)->where('status', 'active')->count(),
            ],
        ]);
    }

    public function updateStore(Request $request, string $storePublicId)
    {
        $store = $this->authorizeStore($request, $storePublicId);

        $validated = $request->validate([
            'name' => 'sometimes|string|max:160',
            'description' => 'sometimes|nullable|string',
            'phone' => 'sometimes|nullable|string|max:20',
            'pickup_address' => 'sometimes|nullable|string|max:255',
            'pickup_reference' => 'sometimes|nullable|string|max:200',
        ]);

        $store->update($validated);

        return response()->json(['data' => $store->only([
            'public_id', 'slug', 'name', 'description', 'phone', 'pickup_address', 'pickup_reference', 'status',
        ])]);
    }

    public function products(Request $request, string $storePublicId)
    {
        $store = $this->authorizeStore($request, $storePublicId);

        $products = Product::where('store_id', $store->id)
            ->with(['category:id,slug,name', 'images'])
            ->orderByDesc('created_at')
            ->paginate($request->integer('per_page', 20));

        return response()->json(['data' => collect($products->items())->map(fn (Product $product): array => [
            ...$product->toArray(),
            'images' => $product->images->map(fn (Media $image): array => ['id' => $image->id, 'url' => $image->url(), 'alt' => $image->alt])->all(),
        ])->all(), 'meta' => [
            'current_page' => $products->currentPage(),
            'last_page' => $products->lastPage(),
            'total' => $products->total(),
        ]]);
    }

    public function createProduct(Request $request, string $storePublicId)
    {
        $store = $this->authorizeSelling($request, $storePublicId);

        $validated = $request->validate([
            'category' => 'required|string|exists:categories,slug',
            'name' => 'required|string|max:200',
            'description' => 'required|string',
            'brand' => 'nullable|string|max:100',
            'condition' => 'in:new,used,refurbished',
            'price_amount' => 'required|integer|min:1',
            'compare_at_amount' => 'nullable|integer|min:1|gt:price_amount',
            'stock_total' => 'required|integer|min:0',
            'is_featured' => 'boolean',
        ]);

        $product = DB::transaction(function () use ($validated, $store): Product {
            $product = Product::create([
                ...collect($validated)->except(['category', 'image_url', 'stock_total'])->all(),
                'category_id' => Category::where('slug', $validated['category'])->value('id'),
                'store_id' => $store->id,
                'slug' => str()->slug($validated['name']).'-'.str()->lower(str()->random(6)),
                'status' => 'draft',
                'currency' => $store->currency,
            ]);
            $product->variants()->create([
                'sku' => 'KK-'.str()->upper(str()->random(10)),
                'attributes' => [],
                'price_amount' => $validated['price_amount'],
                'compare_at_amount' => $validated['compare_at_amount'] ?? null,
                'currency' => $store->currency,
                'stock_on_hand' => $validated['stock_total'],
            ]);

            return app(RecalculateProductSummary::class)->handle($product);
        });

        return response()->json(['data' => $product], 201);
    }

    public function updateProduct(Request $request, string $storePublicId, string $productPublicId)
    {
        $store = $this->authorizeSelling($request, $storePublicId);
        $product = Product::where('public_id', $productPublicId)->where('store_id', $store->id)->firstOrFail();

        $validated = $request->validate([
            'name' => 'sometimes|string|max:200',
            'description' => 'sometimes|string',
            'brand' => 'nullable|string|max:100',
            'price_amount' => 'sometimes|integer|min:1',
            'compare_at_amount' => 'nullable|integer|min:1',
            'stock_total' => 'sometimes|integer|min:0',
            'is_featured' => 'sometimes|boolean',
            'status' => 'in:draft,active,archived',
        ]);

        DB::transaction(function () use ($product, $validated): void {
            $product->update(collect($validated)->except(['image_url', 'stock_total', 'price_amount', 'compare_at_amount'])->all());

            $price = collect($validated)->only(['price_amount', 'compare_at_amount'])->all();
            if ($price !== []) {
                $product->variants()->get()->each->update($price);
            }
            if ($product->status === ProductStatus::Active && $product->published_at === null) {
                $product->forceFill(['published_at' => now()])->save();
            }
            app(RecalculateProductSummary::class)->handle($product);
        });

        return response()->json(['data' => $product]);
    }

    public function deleteProduct(Request $request, string $storePublicId, string $productPublicId)
    {
        $store = $this->authorizeSelling($request, $storePublicId);
        $product = Product::where('public_id', $productPublicId)->where('store_id', $store->id)->firstOrFail();

        // Soft delete: preserva o histórico de encomendas.
        $product->delete();

        return response()->noContent();
    }

    public function orders(Request $request, string $storePublicId)
    {
        $store = $this->authorizeStore($request, $storePublicId);

        $orders = SellerOrder::where('store_id', $store->id)
            ->with('items')
            ->orderByDesc('created_at')
            ->paginate($request->integer('per_page', 20));

        return response()->json(['data' => $orders->items(), 'meta' => [
            'current_page' => $orders->currentPage(),
            'last_page' => $orders->lastPage(),
            'total' => $orders->total(),
        ]]);
    }

    public function inventory(Request $request, string $storePublicId)
    {
        $store = $this->authorizeStore($request, $storePublicId);

        $movements = InventoryMovement::whereIn('variant_id', ProductVariant::whereIn(
            'product_id', Product::where('store_id', $store->id)->select('id'),
        )->select('id'))->orderByDesc('created_at')->paginate($request->integer('per_page', 30));

        return response()->json(['data' => $movements->items(), 'meta' => [
            'current_page' => $movements->currentPage(),
            'last_page' => $movements->lastPage(),
            'total' => $movements->total(),
        ]]);
    }

    public function adjustStock(Request $request, string $storePublicId, string $productPublicId)
    {
        $store = $this->authorizeSelling($request, $storePublicId);
        $product = Product::where('public_id', $productPublicId)->where('store_id', $store->id)->firstOrFail();

        $validated = $request->validate([
            'delta' => 'required|integer|not_in:0',
            'reason' => 'required|in:restock,correction,manual',
        ]);

        DB::transaction(function () use ($request, $product, $validated): void {
            // O stock real está na variante; stock_total é calculado a partir dela.
            $variant = $product->variants()->where('is_active', true)->lockForUpdate()->firstOrFail();
            $stock = $variant->stock_on_hand + $validated['delta'];
            abort_if($stock < $variant->stock_reserved, 422, 'Stock insuficiente para este ajuste.');

            $variant->update(['stock_on_hand' => $stock]);
            InventoryMovement::create([
                'variant_id' => $variant->id,
                'type' => $validated['reason'],
                'quantity' => $validated['delta'],
                'actor_id' => $request->user()->id,
            ]);
            app(RecalculateProductSummary::class)->handle($product);
        });

        return response()->json(['data' => $product->only(['public_id', 'stock_total'])]);
    }

    public function uploadImage(Request $request, string $storePublicId, string $productPublicId)
    {
        $store = $this->authorizeSelling($request, $storePublicId);
        $product = Product::where('public_id', $productPublicId)->where('store_id', $store->id)->firstOrFail();

        // Sem SVG: pode transportar scripts.
        $request->validate(['image' => 'required|file|image|mimes:jpg,jpeg,png,webp|max:3072|dimensions:min_width=200,min_height=200']);
        abort_if($product->images()->count() >= 6, 422, 'Cada produto pode ter no máximo 6 imagens.');

        $file = $request->file('image');
        [$width, $height] = getimagesize($file->getRealPath()) ?: [null, null];
        $path = $file->storePublicly("products/{$product->public_id}", 'public');

        $image = Media::create([
            'model_type' => $product->getMorphClass(),
            'model_id' => $product->id,
            'collection' => 'images',
            'disk' => 'public',
            'path' => $path,
            'mime' => (string) $file->getMimeType(),
            'size' => (int) $file->getSize(),
            'width' => $width,
            'height' => $height,
            'alt' => $product->name,
            'position' => (int) $product->images()->max('position') + 1,
        ]);

        return response()->json(['data' => ['id' => $image->id, 'url' => $image->url(), 'alt' => $image->alt]], 201);
    }

    /** A imagem escolhida passa a ser a capa (primeira); as outras mantêm a ordem. */
    public function setCover(Request $request, string $storePublicId, string $productPublicId, int $imageId)
    {
        $store = $this->authorizeSelling($request, $storePublicId);
        $product = Product::where('public_id', $productPublicId)->where('store_id', $store->id)->firstOrFail();
        $product->images()->whereKey($imageId)->firstOrFail();

        DB::transaction(function () use ($product, $imageId): void {
            $ordered = $product->images()->get()->sortBy(fn (Media $image): int => $image->id === $imageId ? 0 : 1)->values();
            $ordered->each(fn (Media $image, int $position) => $image->update(['position' => $position]));
        });

        return response()->json(['data' => $product->images()->get()->map(fn (Media $image): array => ['id' => $image->id, 'url' => $image->url(), 'alt' => $image->alt])->all()]);
    }

    public function deleteImage(Request $request, string $storePublicId, string $productPublicId, int $imageId)
    {
        $store = $this->authorizeSelling($request, $storePublicId);
        $product = Product::where('public_id', $productPublicId)->where('store_id', $store->id)->firstOrFail();
        $image = $product->images()->whereKey($imageId)->firstOrFail();

        Storage::disk($image->disk)->delete($image->path);
        $image->delete();

        return response()->noContent();
    }
}
