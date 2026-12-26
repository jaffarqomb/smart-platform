<?php

use App\Models\User;

it('lets only management into the admin panel', function (string $role, int $status) {
    // Management needs confirmed two-factor before the panel (R1.5); the others are refused by role alone.
    $user = $role === 'management'
        ? User::factory()->withTwoFactor()->create(['role' => $role])
        : User::factory()->create(['role' => $role]);

    $this->actingAs($user)->get('/admin')->assertStatus($status);
})->with([
    'management' => ['management', 200],
    'account_manager' => ['account_manager', 403],
    'team_lead' => ['team_lead', 403],
    'creative' => ['creative', 403],
    'finance_hr' => ['finance_hr', 403],
    'freelancer' => ['freelancer', 403],
]);

it('redirects a guest from the admin panel to the login page', function () {
    $this->get('/admin')->assertRedirect('/login');
});

it('links Management from the main site to the admin panel and back to projects', function () {
    $management = User::factory()->withTwoFactor()->create(['role' => 'management']);

    $this->actingAs($management)->get(route('dashboard'))
        ->assertOk()
        ->assertSee('href="'.route('filament.admin.pages.dashboard').'"', false);

    $this->actingAs($management)->get(route('filament.admin.pages.dashboard'))
        ->assertOk()
        ->assertSee('href="'.route('projects.index').'"', false);
});

it('does not show the admin panel link to anyone else', function (string $role) {
    $this->actingAs(User::factory()->create(['role' => $role]))->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee(route('filament.admin.pages.dashboard'));
})->with(['account_manager', 'team_lead', 'creative', 'finance_hr', 'freelancer']);
