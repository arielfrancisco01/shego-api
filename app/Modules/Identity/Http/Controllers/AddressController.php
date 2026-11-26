<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Models\User;
use App\Modules\Identity\Actions\DeleteAddress;
use App\Modules\Identity\Actions\SaveAddress;
use App\Modules\Identity\Http\Requests\SaveAddressRequest;
use App\Modules\Identity\Http\Resources\AddressResource;
use App\Modules\Identity\Models\Address;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;

final class AddressController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return AddressResource::collection(
            Address::query()
                ->where('user_id', $this->user($request)->id)
                ->with('province')
                ->orderByDesc('is_default')
                ->orderByDesc('id')
                ->get()
        );
    }

    public function store(SaveAddressRequest $request, SaveAddress $saveAddress): JsonResponse
    {
        $address = $saveAddress->handle($this->user($request), $request->validated());

        return (new AddressResource($address))->response()->setStatusCode(201);
    }

    public function update(SaveAddressRequest $request, string $id, SaveAddress $saveAddress): AddressResource
    {
        $user = $this->user($request);

        return new AddressResource($saveAddress->handle($user, $request->validated(), $this->own($user, $id)));
    }

    public function setDefault(Request $request, string $id, SaveAddress $saveAddress): AddressResource
    {
        $user = $this->user($request);
        $address = $this->own($user, $id)->load('province');

        return new AddressResource($saveAddress->handle($user, [
            'label' => $address->label,
            'recipient_name' => $address->recipient_name,
            'phone' => $address->phone,
            'province' => $address->province->slug,
            'municipality' => $address->municipality,
            'neighbourhood' => $address->neighbourhood,
            'street' => $address->street,
            'reference' => $address->reference,
            'latitude' => $address->latitude,
            'longitude' => $address->longitude,
            'is_default' => true,
        ], $address));
    }

    public function destroy(Request $request, string $id, DeleteAddress $deleteAddress): Response
    {
        $deleteAddress->handle($this->own($this->user($request), $id));

        return response()->noContent();
    }

    private function own(User $user, string $publicId): Address
    {
        return Address::query()->where('user_id', $user->id)->where('public_id', $publicId)->firstOrFail();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
