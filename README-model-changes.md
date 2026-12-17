<?php

namespace App\Modules\Stores\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;

// A acrescentar ao modelo Store existente (app/Modules/Stores/Models/Store.php):
//
// public function users(): BelongsToMany
// {
//     return $this->belongsToMany(User::class, 'store_user')->withPivot('role')->withTimestamps();
// }
//
// public function isOwnedBy(int $userId): bool
// {
//     return $this->users()
//         ->wherePivot('role', 'owner')
//         ->where('users.id', $userId)
//         ->exists();
// }

// A acrescentar ao modelo User existente (app/Modules/Identity/Models/User.php):
//
// public function stores(): BelongsToMany
// {
//     return $this->belongsToMany(Store::class, 'store_user')->withPivot('role')->withTimestamps();
// }

// A acrescentar ao enum UserRole existente:
//
// case Seller = 'seller';
