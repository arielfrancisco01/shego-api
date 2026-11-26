<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Models\Address;
use Illuminate\Support\Facades\DB;

final class DeleteAddress
{
    /** Apaga a morada; se era a preferida, a mais recente das restantes passa a sê-lo. */
    public function handle(Address $address): void
    {
        DB::transaction(function () use ($address): void {
            $wasDefault = $address->is_default;
            $userId = $address->user_id;
            $address->delete();

            if ($wasDefault) {
                $next = Address::query()->where('user_id', $userId)->orderByDesc('id')->first();
                $next?->forceFill(['is_default' => true])->save();
            }
        });
    }
}
