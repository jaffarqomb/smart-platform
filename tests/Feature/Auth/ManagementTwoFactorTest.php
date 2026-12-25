<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->management = User::factory()->create(['role' => UserRole::Management]);
});

it('sends a Management user without two-factor to set it up on the dashboard', function () {
    $this->actingAs($this->management)->get('/dashboard')->assertRedirect(route('security.edit'));
});

it('sends a Management user without two-factor to set it up on the admin panel', function () {
    $this->actingAs($this->management)->get('/admin')->assertRedirect(route('security.edit'));
});

it('sends a Management user without two-factor away from the profile page', function () {
    $this->actingAs($this->management)->get(route('profile.edit'))->assertRedirect(route('security.edit'));
});

it('lets a Management user without two-factor reach the security page to set it up', function () {
    $this->actingAs($this->management)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('security.edit'))
        ->assertOk();
});

it('does not send a Creative, Team Lead or Freelancer to the two-factor page', function (UserRole $role) {
    $user = User::factory()->create(['role' => $role]);

    $this->actingAs($user)->get('/dashboard')->assertOk();
})->with([
    'creative' => [UserRole::Creative],
    'team lead' => [UserRole::TeamLead],
    'freelancer' => [UserRole::Freelancer],
]);

it('lets a Management user with confirmed two-factor reach the dashboard', function () {
    $user = User::factory()->withTwoFactor()->create(['role' => UserRole::Management]);

    $this->actingAs($user)->get('/dashboard')->assertOk();
});

it('catches a Management user again once two-factor is disabled', function () {
    $user = User::factory()->withTwoFactor()->create(['role' => UserRole::Management]);
    $this->actingAs($user)->get('/dashboard')->assertOk();

    $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();

    $this->actingAs($user->fresh())->get('/dashboard')->assertRedirect(route('security.edit'));
});

/**
 * Loads the admin users page as a signed-in Management user and returns the first Livewire snapshot on it.
 */
function adminPageSnapshot(User $user): string
{
    test()->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
    $html = test()->get('/admin/users')->assertOk()->getContent();

    return html_entity_decode((string) preg_replace('/.*wire:snapshot="([^"]+)".*/s', '$1', $html), ENT_QUOTES);
}

/**
 * Sends a Livewire update for a snapshot. A fresh application is used per call, as production does per request.
 */
function sendLivewireUpdate(TestCase $test, User $user, string $snapshot): TestResponse
{
    (fn () => $this->refreshApplication())->call($test);
    $test->actingAs($user);

    return $test->withHeader('X-Livewire', 'true')
        ->postJson(route('default-livewire.update'), [
            'components' => [['snapshot' => $snapshot, 'updates' => [], 'calls' => []]],
        ]);
}

it('lets a Livewire update on the admin panel through while two-factor is on', function () {
    $user = User::factory()->withTwoFactor()->create(['role' => UserRole::Management]);
    $snapshot = adminPageSnapshot($user);

    sendLivewireUpdate($this, $user, $snapshot)->assertOk();
});

it('refuses a Livewire update on the admin panel once two-factor is disabled', function () {
    $user = User::factory()->withTwoFactor()->create(['role' => UserRole::Management]);
    $snapshot = adminPageSnapshot($user);

    $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();

    sendLivewireUpdate($this, $user, $snapshot)->assertForbidden();
});
