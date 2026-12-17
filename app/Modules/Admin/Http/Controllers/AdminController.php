<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Identity\Models\User;
use App\Modules\Orders\Models\Order;
use App\Modules\Payments\Models\Payment;
use App\Modules\Stores\Models\Store;
use App\Shared\Http\Problem;
use Illuminate\Http\Request;

/**
 * Endpoints de administração. Todas as rotas exigem papel "admin".
 */
final class AdminController extends Controller
{
    private function ensureAdmin(Request $request): void
    {
        if ($request->user()->role !== 'admin') {
            abort(Problem::make('forbidden', 'Acesso restrito a administradores.', 403)->toResponse());
        }
    }

    public function dashboard(Request $request)
    {
        $this->ensureAdmin($request);

        return response()->json(['data' => [
            'users' => User::count(),
            'stores' => Store::count(),
            'stores_pending' => Store::where('status', 'pending')->count(),
            'orders' => Order::count(),
            'orders_placed' => Order::where('status', 'placed')->count(),
            'gross_volume' => Order::where('status', 'completed')->sum('total_amount'),
            'commission' => Order::where('status', 'completed')->sum('commission_amount'),
            'products' => Product::count(),
        ]]);
    }

    public function users(Request $request)
    {
        $this->ensureAdmin($request);

        $users = User::orderByDesc('created_at')
            ->paginate($request->integer('per_page', 20));

        return response()->json(['data' => $users->items(), 'meta' => [
            'current_page' => $users->currentPage(),
            'last_page' => $users->lastPage(),
            'total' => $users->total(),
        ]]);
    }

    public function updateUser(Request $request, string $publicId)
    {
        $this->ensureAdmin($request);
        $user = User::where('public_id', $publicId)->firstOrFail();

        $validated = $request->validate([
            'status' => 'in:active,suspended',
            'role' => 'in:customer,courier,support,admin,seller',
        ]);

        $user->update($validated);

        return response()->json(['data' => $user->only(['public_id', 'name', 'email', 'role', 'status'])]);
    }

    public function stores(Request $request)
    {
        $this->ensureAdmin($request);

        $stores = Store::orderByDesc('created_at')
            ->paginate($request->integer('per_page', 20));

        return response()->json(['data' => $stores->items(), 'meta' => [
            'current_page' => $stores->currentPage(),
            'last_page' => $stores->lastPage(),
            'total' => $stores->total(),
        ]]);
    }

    public function updateStore(Request $request, string $publicId)
    {
        $this->ensureAdmin($request);
        $store = Store::where('public_id', $publicId)->firstOrFail();

        $validated = $request->validate([
            'status' => 'in:pending,active,suspended',
        ]);

        $store->update($validated);

        return response()->json(['data' => $store->only(['public_id', 'slug', 'name', 'status'])]);
    }

    public function products(Request $request)
    {
        $this->ensureAdmin($request);

        $products = Product::with('store', 'category')
            ->orderByDesc('created_at')
            ->paginate($request->integer('per_page', 20));

        return response()->json(['data' => $products->items(), 'meta' => [
            'current_page' => $products->currentPage(),
            'last_page' => $products->lastPage(),
            'total' => $products->total(),
        ]]);
    }

    public function updateProduct(Request $request, string $publicId)
    {
        $this->ensureAdmin($request);
        $product = Product::where('public_id', $publicId)->firstOrFail();

        $validated = $request->validate([
            'status' => 'in:draft,active,archived',
            'is_featured' => 'sometimes|boolean',
        ]);

        $product->update($validated);

        return response()->json(['data' => $product->only(['public_id', 'name', 'status', 'is_featured'])]);
    }

    public function categories(Request $request)
    {
        $this->ensureAdmin($request);

        return response()->json(['data' => Category::orderBy('name')->get()]);
    }

    public function createCategory(Request $request)
    {
        $this->ensureAdmin($request);

        $validated = $request->validate([
            'name' => 'required|string|max:120|unique:categories,name',
        ]);

        $category = Category::create([...$validated, 'slug' => str()->slug($validated['name'])]);

        return response()->json(['data' => $category], 201);
    }

    public function updateCategory(Request $request, string $publicId)
    {
        $this->ensureAdmin($request);
        $category = Category::where('public_id', $publicId)->firstOrFail();

        $validated = $request->validate([
            'name' => 'sometimes|string|max:120',
        ]);

        $category->update($validated);

        return response()->json(['data' => $category]);
    }

    public function deleteCategory(Request $request, string $publicId)
    {
        $this->ensureAdmin($request);
        $category = Category::where('public_id', $publicId)->firstOrFail();

        if ($category->products()->exists()) {
            abort(Problem::make('category_in_use', 'A categoria tem produtos associados.', 409)->toResponse());
        }

        $category->delete();

        return response()->noContent();
    }

    public function orders(Request $request)
    {
        $this->ensureAdmin($request);

        $orders = Order::orderByDesc('placed_at')
            ->paginate($request->integer('per_page', 20));

        return response()->json(['data' => $orders->items(), 'meta' => [
            'current_page' => $orders->currentPage(),
            'last_page' => $orders->lastPage(),
            'total' => $orders->total(),
        ]]);
    }

    public function commissions(Request $request)
    {
        $this->ensureAdmin($request);

        return response()->json(['data' => [
            'default_rate_bps' => (int) config('kikis.commission_rate_bps', 500),
            'per_store' => Store::withSum('sellerOrders as commission_total', 'commission_amount')
                ->withSum('sellerOrders as volume_total', 'subtotal_amount')
                ->get()
                ->map(fn ($store) => [
                    'store' => $store->only(['public_id', 'slug', 'name']),
                    'volume' => $store->volume_total ?? 0,
                    'commission' => $store->commission_total ?? 0,
                ]),
        ]]);
    }

    public function updateCommissionRate(Request $request)
    {
        $this->ensureAdmin($request);

        $validated = $request->validate([
            'rate_bps' => 'required|integer|min:0|max:5000',
        ]);

        config(['kikis.commission_rate_bps' => $validated['rate_bps']]);

        return response()->json(['data' => ['default_rate_bps' => $validated['rate_bps']]]);
    }

    public function payments(Request $request)
    {
        $this->ensureAdmin($request);

        $payments = Payment::orderByDesc('created_at')
            ->paginate($request->integer('per_page', 20));

        return response()->json(['data' => $payments->items(), 'meta' => [
            'current_page' => $payments->currentPage(),
            'last_page' => $payments->lastPage(),
            'total' => $payments->total(),
        ]]);
    }
}
