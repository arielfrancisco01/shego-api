<?php

declare(strict_types=1);

namespace App\Modules\Geo\Actions;

use App\Modules\Geo\Models\Province;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

final class ReverseGeocode
{
    /**
     * Converte coordenadas numa morada aproximada (província, município, bairro e rua).
     * Devolve `null` se o serviço externo falhar. Campos que não consegue identificar vêm a `null`:
     * o utilizador completa-os à mão. Os resultados são guardados em cache (~11 m de precisão).
     *
     * @return array{province: array{slug: string, name: string}|null, municipality: string|null, neighbourhood: string|null, street: string|null}|null
     */
    public function handle(float $latitude, float $longitude): ?array
    {
        $lat = round($latitude, 4);
        $lng = round($longitude, 4);

        return Cache::remember("geo:reverse:{$lat}:{$lng}", now()->addDay(), function () use ($lat, $lng): ?array {
            try {
                $response = Http::withHeaders([
                    'User-Agent' => (string) config('shego.geocoding.user_agent'),
                    'Accept-Language' => 'pt',
                ])
                    ->timeout((int) config('shego.geocoding.timeout', 6))
                    ->get((string) config('shego.geocoding.url'), [
                        'format' => 'jsonv2',
                        'lat' => $lat,
                        'lon' => $lng,
                        'zoom' => 18,
                        'addressdetails' => 1,
                    ]);
            } catch (Throwable $exception) {
                Log::warning('Geocodificação inversa falhou: '.$exception->getMessage());

                return null;
            }

            if (! $response->successful()) {
                Log::warning('Geocodificação inversa devolveu '.$response->status());

                return null;
            }

            $address = $response->json('address');

            return self::map(is_array($address) ? $address : []);
        });
    }

    /**
     * Traduz o endereço devolvido pelo serviço (formato Nominatim) para os campos da morada Shego.
     *
     * @param  array<string, mixed>  $address
     * @return array{province: array{slug: string, name: string}|null, municipality: string|null, neighbourhood: string|null, street: string|null}
     */
    public static function map(array $address): array
    {
        $province = self::matchProvince($address);

        $municipality = self::first($address, ['municipality', 'county', 'city', 'town']);
        $municipality = $municipality !== null
            ? trim((string) preg_replace('/^munic[ií]pio\s+(de|do|da|dos|das)\s+/iu', '', $municipality))
            : null;

        // Se o "município" for só o nome da província, não ajuda: fica por preencher.
        if ($municipality !== null && $province !== null && Str::slug($municipality) === $province['slug']) {
            $municipality = null;
        }

        $road = self::first($address, ['road', 'pedestrian', 'residential', 'footway', 'path']);
        $number = self::first($address, ['house_number']);

        return [
            'province' => $province,
            'municipality' => $municipality === '' ? null : $municipality,
            'neighbourhood' => self::first($address, ['suburb', 'neighbourhood', 'quarter', 'city_district', 'village', 'hamlet']),
            'street' => $road !== null ? ($number !== null ? "{$road}, {$number}" : $road) : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $address
     * @return array{slug: string, name: string}|null
     */
    private static function matchProvince(array $address): ?array
    {
        foreach (self::candidates($address, ['state', 'region', 'province', 'county']) as $candidate) {
            // "Província de Luanda" / "Luanda Province" -> "luanda"
            $slug = (string) preg_replace(
                ['/^(provincia|province)-(de|do|da|dos|das)-/', '/-(provincia|province)$/'],
                '',
                Str::slug($candidate),
            );

            $province = Province::query()->where('slug', $slug)->first();

            if ($province !== null) {
                return ['slug' => $province->slug, 'name' => $province->name];
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $address
     * @param  list<string>  $keys
     * @return list<string>
     */
    private static function candidates(array $address, array $keys): array
    {
        $values = [];

        foreach ($keys as $key) {
            $value = $address[$key] ?? null;

            if (is_string($value) && trim($value) !== '') {
                $values[] = trim($value);
            }
        }

        return $values;
    }

    /**
     * @param  array<string, mixed>  $address
     * @param  list<string>  $keys
     */
    private static function first(array $address, array $keys): ?string
    {
        return self::candidates($address, $keys)[0] ?? null;
    }
}
