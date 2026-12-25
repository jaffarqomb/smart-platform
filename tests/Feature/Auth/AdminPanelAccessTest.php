<?php

use App\Models\User;

it('lets only management into the admin panel', function (string $role, int $status) {
    $user = User::factory()->create(['role' => $role]);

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
