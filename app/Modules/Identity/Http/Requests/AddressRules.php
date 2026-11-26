<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

use App\Shared\Support\Phone;

/** Regras de validação de moradas, partilhadas pelas moradas e pelo checkout. */
final class AddressRules
{
    /**
     * @param  string|null  $requiredWith  quando definido, "required" passa a "required_with:<campo>"
     * @return array<string, array<int, string>>
     */
    public static function rules(string $prefix = '', ?string $requiredWith = null): array
    {
        $required = $requiredWith === null ? 'required' : 'required_with:'.$requiredWith;

        return [
            $prefix.'label' => ['nullable', 'string', 'max:40'],
            $prefix.'recipient_name' => [$required, 'string', 'min:2', 'max:120'],
            $prefix.'phone' => [$required, 'string', 'regex:'.Phone::E164_REGEX],
            $prefix.'province' => [$required, 'string', 'exists:provinces,slug'],
            $prefix.'municipality' => [$required, 'string', 'max:120'],
            $prefix.'neighbourhood' => ['nullable', 'string', 'max:120'],
            $prefix.'street' => [$required, 'string', 'max:200'],
            $prefix.'reference' => ['nullable', 'string', 'max:200'],
            $prefix.'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:'.$prefix.'longitude'],
            $prefix.'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:'.$prefix.'latitude'],
            $prefix.'is_default' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @param  array<string, mixed>  $address
     * @return array<string, mixed>
     */
    public static function normalise(array $address): array
    {
        $phone = $address['phone'] ?? null;
        $address['phone'] = Phone::normalize(is_scalar($phone) ? (string) $phone : null);

        return $address;
    }
}
