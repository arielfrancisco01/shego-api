<?php

declare(strict_types=1);

namespace App\Modules\Geo\Http\Controllers;

use App\Modules\Geo\Actions\ReverseGeocode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

final class ReverseGeocodeController extends Controller
{
    public function show(Request $request, ReverseGeocode $reverseGeocode): JsonResponse
    {
        $data = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $result = $reverseGeocode->handle((float) $data['lat'], (float) $data['lng']);

        abort_if($result === null, 503, 'Não foi possível identificar a morada a partir da localização.');

        return response()->json(['data' => $result]);
    }
}
