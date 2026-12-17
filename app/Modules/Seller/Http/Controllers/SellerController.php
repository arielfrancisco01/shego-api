<?php

namespace App\Modules\Seller\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Orders\Models\SellerOrder;
use App\Modules\Stores\Models\Store;
use App\Shared\Http\Problem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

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
            abort(Problem::make('forbidden', 'Não és gestor desta loja.', 403)->toResponse());
        }

        return $store;
    }

    public function stores(Request $request)
    {
        $stores = $request->user()->stores()->get();

        return response()->json(['data' => $stores->map(fn (Store $store) => [
            'id' => $store->public_id,
            'slug' => $store->slug,
            'name' => $store->name,
            'status' => $store->status->value,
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
            ->with('category')
            ->orderByDesc('created_at')
            ->paginate($request->integer('per_page', 20));

        return response()->json(['data' => $products->items(), 'meta' => [
            'current_page' => $products->currentPage(),
            'last_page' => $products->lastPage(),
            'total' => $products->total(),
        ]]);
    }

    public function createProduct(Request $request, string $storePublicId)
    {
        $store = $this->authorizeStore($request, $storePublicId);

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
            'image_url' => 'nullable|url',
        ]);

        $product = Product::create([
            ...collect($validated)->except('category')->all(),
            'category_id' => Category::where('slug', $validated['category'])->value('id'),
            'store_id' => $store->id,
            'slug' => str()->slug($validated['name']) . '-' . str()->random(6),
            'status' => 'draft',
            'currency' => $store->currency,
        ]);

        return response()->json(['data' => $product], 201);
    }

    public function updateProduct(Request $request, string $storePublicId, string $productPublicId)
    {
        $store = $this->authorizeStore($request, $storePublicId);
        $product = Product::where('public_id', $productPublicId)->where('store_id', $store->id)->firstOrFail();

        $validated = $request->validate([
            'name' => 'sometimes|string|max:200',
            'description' => 'sometimes|string',
            'brand' => 'nullable|string|max:100',
            'price_amount' => 'sometimes|integer|min:1',
            'compare_at_amount' => 'nullable|integer|min:1',
            'stock_total' => 'sometimes|integer|min:0',
            'is_featured' => 'sometimes|boolean',
            'image_url' => 'nullable|url',
            'status' => 'in:draft,active,archived',
        ]);

        $product->update($validated);

        return response()->json(['data' => $product]);
    }

    public function deleteProduct(Request $request, string $storePublicId, string $productPublicId)
    {
        $store = $this->authorizeStore($request, $storePublicId);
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

    public function updateOrderStatus(Request $request, string $storePublicId, string $sellerOrderPublicId)
    {
        $store = $this->authorizeStore($request, $storePublicId);
        $sellerOrder = SellerOrder::where('public_id', $sellerOrderPublicId)->where('store_id', $store->id)->firstOrFail();

        $validated = $request->validate([
            'status' => 'required|in:pending,picked_up,delivered,cancelled',
        ]);

        $sellerOrder->update($validated);

        return response()->json(['data' => $sellerOrder]);
    }

    public function inventory(Request $request, string $storePublicId)
    {
        $store = $this->authorizeStore($request, $storePublicId);

        $movements = \App\Modules\Inventory\Models\InventoryMovement::whereHas('product', function ($query) use ($store) {
            $query->where('store_id', $store->id);
        })->orderByDesc('created_at')->paginate($request->integer('per_page', 30));

        return response()->json(['data' => $movements->items(), 'meta' => [
            'current_page' => $movements->currentPage(),
            'last_page' => $movements->lastPage(),
            'total' => $movements->total(),
        ]]);
    }

    public function adjustStock(Request $request, string $storePublicId, string $productPublicId)
    {
        $store = $this->authorizeStore($request, $storePublicId);
        $product = Product::where('public_id', $productPublicId)->where('store_id', $store->id)->firstOrFail();

        $validated = $request->validate([
            'delta' => 'required|integer|not_in:0',
            'reason' => 'required|in:restock,correction,manual',
        ]);

        $product->increment('stock_total', $validated['delta']);
        \App\Modules\Inventory\Models\InventoryMovement::create([
            'product_id' => $product->id,
            'variant_id' => $product->variants()->first()?->id,
            'delta' => $validated['delta'],
            'reason' => $validated['reason'],
        ]);

        return response()->json(['data' => $product->only(['public_id', 'stock_total'])]);
    }
}
