<?php

declare(strict_types=1);

namespace App\Shared\Support;

/**
 * Normaliza números de telefone para E.164. Assume Angola (+244) quando
 * o número tem 9 dígitos e começa por 2 ou 9. Se não conseguir normalizar,
 * devolve o valor original para a validação o rejeitar.
 */
final class Phone
{
    public const E164_REGEX = '/^\+[1-9][0-9]{7,14}$/';

    public static function normalize(?string $input): ?string
    {
        if ($input === null) {
            return null;
        }

        $input = trim($input);

        if ($input === '') {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $input) ?? '';

        if ($digits === '') {
            return $input;
        }

        if (str_starts_with($input, '+')) {
            return '+'.$digits;
        }

        if (str_starts_with($digits, '00')) {
            return '+'.substr($digits, 2);
        }

        if (preg_match('/^[29][0-9]{8}$/', $digits) === 1) {
            return '+244'.$digits;
        }

        if (str_starts_with($digits, '244')) {
            return '+'.$digits;
        }

        return $input;
    }
}
