<?php

namespace Database\Seeders;

use App\Enums\UserRole;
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
        // The test account has a publicly known password, so it must never exist on a server.
        if (! app()->isLocal()) {
            return;
        }

        User::factory()->create([
            'name' => 'Test User',
            'role' => UserRole::Management->value,
            'email' => 'test@example.com',
        ]);
    }
}
