<?php

declare(strict_types=1);

namespace App\Modules\Geo\Http\Controllers;

use App\Modules\Geo\Models\Province;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;

final class ProvinceController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => Province::query()->where('country_code', 'AO')->orderBy('name')->get()
                ->map(fn (Province $province): array => ['slug' => $province->slug, 'name' => $province->name])
                ->values(),
        ]);
    }
}
