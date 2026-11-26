<?php

declare(strict_types=1);

namespace App\Modules\Orders\Http\Controllers;

use App\Models\User;
use App\Modules\Orders\Actions\CancelOrder;
use App\Modules\Orders\Http\Resources\OrderResource;
use App\Modules\Orders\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Routing\Controller;

final class OrderController extends Controller
{
    private const WITH = ['sellerOrders.store', 'sellerOrders.items', 'payment', 'delivery'];

    public function index(Request $request): AnonymousResourceCollection
    {
        return OrderResource::collection(
            Order::query()
                ->where('user_id', $this->user($request)->id)
                ->with(self::WITH)
                ->orderByDesc('id')
                ->paginate(10)
        );
    }

    public function show(Request $request, string $number): OrderResource
    {
        return new OrderResource($this->own($request, $number));
    }

    public function cancel(Request $request, string $number, CancelOrder $cancelOrder): OrderResource
    {
        $user = $this->user($request);
        $cancelOrder->handle($user, $this->own($request, $number));

        return new OrderResource($this->own($request, $number));
    }

    private function own(Request $request, string $number): Order
    {
        return Order::query()
            ->where('user_id', $this->user($request)->id)
            ->where('number', $number)
            ->with(self::WITH)
            ->firstOrFail();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
