<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Login account: set ADMIN_EMAIL / ADMIN_PASSWORD in .env.
        // Without ADMIN_PASSWORD a random password is generated and printed once.
        $password = env('ADMIN_PASSWORD') ?: Str::password(16, symbols: false);

        User::updateOrCreate(
            ['email' => env('ADMIN_EMAIL', 'admin@example.com')],
            ['name' => 'Admin', 'password' => $password]
        );

        if (! env('ADMIN_PASSWORD')) {
            $this->command?->warn("ADMIN_PASSWORD is not set. Generated password: {$password}");
        }
    }
}
