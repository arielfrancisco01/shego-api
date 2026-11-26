<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Models\User;
use App\Modules\Geo\Models\Province;
use App\Modules\Identity\Models\Address;
use Illuminate\Support\Facades\DB;

final class SaveAddress
{
    /**
     * Cria ou actualiza uma morada. A primeira morada do utilizador fica como preferida;
     * marcar outra como preferida desmarca as restantes.
     *
     * @param  array<string, mixed>  $data  recipient_name, phone, province (slug), municipality, street, ...
     */
    public function handle(User $user, array $data, ?Address $address = null): Address
    {
        return DB::transaction(function () use ($user, $data, $address): Address {
            $province = Province::query()->where('slug', (string) $data['province'])->firstOrFail();

            $attributes = [
                'label' => $data['label'] ?? null,
                'recipient_name' => $data['recipient_name'],
                'phone' => $data['phone'],
                'province_id' => $province->id,
                'municipality' => $data['municipality'],
                'neighbourhood' => $data['neighbourhood'] ?? null,
                'street' => $data['street'],
                'reference' => $data['reference'] ?? null,
                'latitude' => $data['latitude'] ?? null,
                'longitude' => $data['longitude'] ?? null,
            ];

            if ($address === null) {
                $address = Address::query()->create($attributes + ['user_id' => $user->id]);
            } else {
                $address->fill($attributes)->save();
            }

            $hasOthers = Address::query()->where('user_id', $user->id)->where('id', '!=', $address->id)->exists();

            if (! empty($data['is_default']) || ! $hasOthers) {
                Address::query()->where('user_id', $user->id)->where('id', '!=', $address->id)->update(['is_default' => false]);
                $address->forceFill(['is_default' => true])->save();
            }

            return $address->load('province');
        });
    }
}
