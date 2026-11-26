<?php

declare(strict_types=1);

namespace App\Modules\Orders\Http\Controllers;

use App\Models\User;
use App\Modules\Geo\Models\Province;
use App\Modules\Identity\Actions\SaveAddress;
use App\Modules\Identity\Models\Address;
use App\Modules\Orders\Actions\PlaceOrder;
use App\Modules\Orders\Http\Requests\CheckoutRequest;
use App\Modules\Orders\Http\Resources\OrderResource;
use App\Modules\Orders\Notifications\OrderPlacedNotification;
use App\Modules\Payments\Enums\PaymentMethod;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;

final class CheckoutController extends Controller
{
    public function store(CheckoutRequest $request, PlaceOrder $placeOrder, SaveAddress $saveAddress): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $snapshot = $this->addressSnapshot($request, $user, $saveAddress);

        $result = $placeOrder->handle(
            $user,
            $snapshot,
            PaymentMethod::from($request->string('payment_method')->toString()),
            $request->string('idempotency_key')->toString(),
        );

        $order = $result['order']->load(['sellerOrders.store', 'sellerOrders.items', 'payment', 'delivery']);

        if ($result['created'] && $result['delivery_code'] !== null) {
            try {
                $user->notify(new OrderPlacedNotification($order, $result['delivery_code']));
            } catch (\Throwable $exception) {
                // Um e-mail que falha não pode desfazer uma compra já feita.
                report($exception);
            }
        }

        return (new OrderResource($order))->response()->setStatusCode($result['created'] ? 201 : 200);
    }

    /**
     * Morada de entrega: uma guardada (address_id) ou uma nova, que pode ser guardada ou não.
     *
     * @return array<string, mixed>
     */
    private function addressSnapshot(CheckoutRequest $request, User $user, SaveAddress $saveAddress): array
    {
        if ($request->filled('address_id')) {
            return Address::query()
                ->where('user_id', $user->id)
                ->where('public_id', $request->string('address_id')->toString())
                ->with('province')
                ->firstOrFail()
                ->snapshot();
        }

        /** @var array<string, mixed> $data */
        $data = $request->validated('address');

        if ($request->boolean('save_address')) {
            return $saveAddress->handle($user, $data)->snapshot();
        }

        $address = new Address([
            'recipient_name' => $data['recipient_name'],
            'phone' => $data['phone'],
            'municipality' => $data['municipality'],
            'neighbourhood' => $data['neighbourhood'] ?? null,
            'street' => $data['street'],
            'reference' => $data['reference'] ?? null,
            'latitude' => $data['latitude'] ?? null,
            'longitude' => $data['longitude'] ?? null,
        ]);
        $address->setRelation('province', Province::query()->where('slug', (string) $data['province'])->firstOrFail());

        return $address->snapshot();
    }
}
