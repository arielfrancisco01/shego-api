<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Models\User;
use App\Modules\Identity\Enums\UserRole;
use App\Modules\Orders\Models\SellerOrder;
use App\Modules\Orders\Models\Order;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Support\CommissionRate;
use App\Modules\Geo\Models\Province;
use App\Modules\Stores\Enums\HubStatus;
use App\Modules\Stores\Enums\StoreStatus;
use App\Modules\Stores\Models\CommercialHub;
use Illuminate\Support\Facades\DB;
use App\Modules\Stores\Models\Store;
use Illuminate\Http\Request;

/**
 * Endpoints de administração. Todas as rotas exigem papel "admin".
 */
final class AdminController extends Controller
{
    private function ensureAdmin(Request $request): void
    {
        if ($request->user()->role !== UserRole::Admin) {
            abort(403, 'Acesso restrito a administradores.');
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
            'commission' => SellerOrder::whereHas('order', fn ($q) => $q->where('status', 'completed'))->sum('commission_amount'),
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
            'status' => 'in:active,blocked',
            'role' => 'in:customer,courier,support,admin,seller',
        ]);

        abort_if($user->is($request->user()), 422, 'Não podes alterar o teu próprio papel ou estado.');

        // role e status não são atribuíveis em massa.
        $user->forceFill($validated)->save();

        return response()->json(['data' => $user->only(['public_id', 'name', 'email', 'role', 'status'])]);
    }

    public function stores(Request $request)
    {
        $this->ensureAdmin($request);

        $stores = Store::with('hub:id,public_id,name')->orderByDesc('created_at')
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
            'hub' => 'nullable|string|exists:commercial_hubs,public_id',
        ]);

        if (array_key_exists('hub', $validated)) {
            $store->commercial_hub_id = $validated['hub'] ? CommercialHub::where('public_id', $validated['hub'])->value('id') : null;
        }
        if (isset($validated['status'])) {
            $store->status = $validated['status'];
        }
        abort_if($store->status === StoreStatus::Active && ! $store->hub()->where('status', 'active')->exists(), 422, 'Só é possível ativar uma loja num polo comercial ativo.');
        $store->save();

        return response()->json(['data' => $store->only(['public_id', 'slug', 'name', 'status'])]);
    }

    public function hubs(Request $request)
    {
        $this->ensureAdmin($request);

        return response()->json(['data' => CommercialHub::withCount('stores')->with('province:id,name')->orderBy('name')->get()]);
    }

    public function createHub(Request $request)
    {
        $this->ensureAdmin($request);
        $validated = $request->validate([
            'name' => 'required|string|min:2|max:160',
            'province' => 'nullable|string|exists:provinces,slug',
            'address' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:2000',
        ]);

        $hub = CommercialHub::create([
            'name' => $validated['name'],
            'slug' => str()->slug($validated['name']).'-'.str()->lower(str()->random(4)),
            'province_id' => isset($validated['province']) ? Province::where('slug', $validated['province'])->value('id') : null,
            'address' => $validated['address'] ?? null,
            'description' => $validated['description'] ?? null,
            'status' => 'active',
        ]);

        return response()->json(['data' => $hub], 201);
    }

    public function updateHub(Request $request, string $publicId)
    {
        $this->ensureAdmin($request);
        $hub = CommercialHub::where('public_id', $publicId)->firstOrFail();
        $hub->update($request->validate([
            'name' => 'sometimes|string|min:2|max:160',
            'address' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:2000',
            'status' => 'sometimes|in:active,inactive',
        ]));

        return response()->json(['data' => $hub->fresh()]);
    }

    /** Cadastra uma loja num polo comercial; só o administrador o pode fazer. */
    public function createStore(Request $request)
    {
        $this->ensureAdmin($request);
        $validated = $request->validate([
            'name' => 'required|string|min:2|max:160',
            'hub' => 'required|string|exists:commercial_hubs,public_id',
            'owner_email' => 'nullable|email|exists:users,email',
        ]);

        $store = DB::transaction(function () use ($validated): Store {
            $hub = CommercialHub::where('public_id', $validated['hub'])->firstOrFail();
            $store = Store::create([
                'name' => $validated['name'],
                'slug' => str()->slug($validated['name']).'-'.str()->lower(str()->random(4)),
                'commercial_hub_id' => $hub->id,
                'status' => $hub->status === HubStatus::Active ? 'active' : 'pending',
            ]);
            if (isset($validated['owner_email'])) {
                $this->attachOwner($store, User::where('email', $validated['owner_email'])->firstOrFail());
            }

            return $store;
        });

        return response()->json(['data' => $store->only(['public_id', 'slug', 'name', 'status'])], 201);
    }

    private function attachOwner(Store $store, User $user): void
    {
        $store->users()->syncWithoutDetaching([$user->id => ['role' => 'owner']]);
        if ($user->role === UserRole::Customer) {
            $user->forceFill(['role' => UserRole::Seller])->save();
        }
    }

    public function addStoreMember(Request $request, string $publicId)
    {
        $this->ensureAdmin($request);
        $store = Store::where('public_id', $publicId)->firstOrFail();
        $validated = $request->validate(['email' => 'required|email|exists:users,email']);
        $user = User::where('email', $validated['email'])->firstOrFail();

        $this->attachOwner($store, $user);

        return response()->json(['data' => $user->only(['public_id', 'name', 'email'])]);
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
        if (($validated['status'] ?? null) === 'active' && $product->published_at === null) {
            $product->forceFill(['published_at' => now()])->save();
        }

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

    public function updateCategory(Request $request, string $slug)
    {
        $this->ensureAdmin($request);
        $category = Category::where('slug', $slug)->firstOrFail();

        $validated = $request->validate([
            'name' => 'sometimes|string|max:120',
        ]);

        $category->update($validated);

        return response()->json(['data' => $category]);
    }

    public function deleteCategory(Request $request, string $slug)
    {
        $this->ensureAdmin($request);
        $category = Category::where('slug', $slug)->firstOrFail();

        if ($category->products()->exists()) {
            abort(409, 'A categoria tem produtos associados.');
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
            'default_rate_bps' => CommissionRate::get(),
            'per_store' => Store::withSum(['sellerOrders as commission_total' => fn ($q) => $q->where('status', '!=', 'cancelled')], 'commission_amount')
                ->withSum(['sellerOrders as volume_total' => fn ($q) => $q->where('status', '!=', 'cancelled')], 'subtotal_amount')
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

        CommissionRate::set((int) $validated['rate_bps']);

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
