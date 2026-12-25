<?php

use App\Enums\UserRole;
use App\Models\User;

it('renders each admin page for Management', function (string $path) {
    $management = User::factory()->withTwoFactor()->create(['role' => UserRole::Management]);

    $this->actingAs($management)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get($path)
        ->assertOk();
})->with([
    'users' => ['/admin/users'],
    'create user' => ['/admin/users/create'],
    'departments' => ['/admin/departments'],
    'create department' => ['/admin/departments/create'],
    'audit events' => ['/admin/audit-events'],
    'interim settings' => ['/admin/interim-settings'],
]);
