<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Geo\Models\Province;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Províncias de Angola. ATENÇÃO: lista a confirmar contra a divisão administrativa oficial
 * em vigor (reorganização de 2024) antes de ir para produção.
 *
 *   php artisan db:seed --class=ProvinceSeeder
 */
class ProvinceSeeder extends Seeder
{
    public function run(): void
    {
        $names = [
            'Bengo', 'Benguela', 'Bié', 'Cabinda', 'Cuando', 'Cubango', 'Cuanza Norte', 'Cuanza Sul',
            'Cunene', 'Huambo', 'Huíla', 'Icolo e Bengo', 'Luanda', 'Lunda Norte', 'Lunda Sul',
            'Malanje', 'Moxico', 'Moxico Leste', 'Namibe', 'Uíge', 'Zaire',
        ];

        foreach ($names as $name) {
            Province::query()->updateOrCreate(['slug' => Str::slug($name)], ['country_code' => 'AO', 'name' => $name]);
        }
    }
}
