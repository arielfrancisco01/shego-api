<?php

declare(strict_types=1);

namespace App\Modules\Shipping\Http\Controllers;

use App\Models\User;
use App\Modules\Identity\Enums\UserRole;
use App\Modules\Orders\Models\SellerOrder;
use App\Modules\Shipping\Actions\ClaimDelivery;
use App\Modules\Shipping\Actions\ConfirmDelivery;
use App\Modules\Shipping\Actions\RecordPickup;
use App\Modules\Shipping\Enums\DeliveryStatus;
use App\Modules\Shipping\Http\Resources\CourierDeliveryResource;
use App\Modules\Shipping\Models\Delivery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Routing\Controller;

final class CourierDeliveryController extends Controller
{
    private const WITH = ['order.sellerOrders.store', 'order.sellerOrders.items', 'order.payment'];

    public function index(Request $request): AnonymousResourceCollection
    {
        $courier = $this->courier($request);

        $query = Delivery::query()->with(self::WITH)->orderBy('id');

        if ($request->query('scope') === 'mine') {
            $query->where('courier_id', $courier->id)
                ->whereIn('status', [DeliveryStatus::Assigned->value, DeliveryStatus::InTransit->value]);
        } else {
            $query->where('status', DeliveryStatus::AwaitingCourier->value)->whereNull('courier_id');
        }

        return CourierDeliveryResource::collection($query->limit(50)->get());
    }

    public function show(Request $request, string $number): CourierDeliveryResource
    {
        $courier = $this->courier($request);
        $delivery = $this->find($number);

        $visible = $delivery->courier_id === $courier->id || $delivery->status === DeliveryStatus::AwaitingCourier;
        abort_unless($visible, 404);

        return new CourierDeliveryResource($delivery);
    }

    public function claim(Request $request, string $number, ClaimDelivery $claimDelivery): CourierDeliveryResource
    {
        $courier = $this->courier($request);
        $claimDelivery->handle($courier, $this->find($number));

        return new CourierDeliveryResource($this->find($number));
    }

    public function pickup(Request $request, string $number, string $sellerOrderId, RecordPickup $recordPickup): CourierDeliveryResource
    {
        $courier = $this->courier($request);
        $delivery = $this->find($number);
        $sellerOrder = SellerOrder::query()
            ->where('order_id', $delivery->order_id)
            ->where('public_id', $sellerOrderId)
            ->firstOrFail();

        $recordPickup->handle($courier, $delivery, $sellerOrder);

        return new CourierDeliveryResource($this->find($number));
    }

    public function confirm(Request $request, string $number, ConfirmDelivery $confirmDelivery): CourierDeliveryResource
    {
        $courier = $this->courier($request);
        $data = $request->validate(['code' => ['required', 'string', 'regex:/^\d{6}$/']]);

        $confirmDelivery->handle($courier, $this->find($number), $data['code']);

        return new CourierDeliveryResource($this->find($number));
    }

    private function find(string $number): Delivery
    {
        return Delivery::query()
            ->whereHas('order', fn ($order) => $order->where('number', $number))
            ->with(self::WITH)
            ->firstOrFail();
    }

    private function courier(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->role === UserRole::Courier, 403, 'Apenas entregadores.');

        return $user;
    }
}
