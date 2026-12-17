<?php

declare(strict_types=1);

namespace App\Modules\Payments\Support;

use Illuminate\Support\Facades\DB;

/** Taxa de comissão da plataforma, em pontos base (500 = 5%). */
final class CommissionRate
{
    private const KEY = 'commission_rate_bps';

    private const DEFAULT = 500;

    public static function get(): int
    {
        $value = DB::table('platform_settings')->where('key', self::KEY)->value('value');

        return is_numeric($value) ? (int) $value : self::DEFAULT;
    }

    public static function set(int $rate): void
    {
        DB::table('platform_settings')->updateOrInsert(
            ['key' => self::KEY],
            ['value' => (string) $rate, 'created_at' => now(), 'updated_at' => now()],
        );
    }
}
