<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        User::factory()->create([
            'name' => 'Ariel Francisco',
            'email' => 'arielfrancisco690@gmail.com',
            'password' => '!Qwerty02',
            'phone' => '931115180',
            'role' => 'admin'
        ]);
    }
}
