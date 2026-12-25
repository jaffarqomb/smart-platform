<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * Returns the Livewire snapshot of the named component rendered on the page, decoded from its wire:snapshot attribute.
 */
function snapshotOfComponent(string $html, string $componentName): string
{
    preg_match_all('/wire:snapshot="([^"]+)"/', $html, $matches);

    foreach ($matches[1] as $escaped) {
        $snapshot = html_entity_decode($escaped, ENT_QUOTES);

        if (str_contains($snapshot, '"name":"'.$componentName.'"')) {
            return $snapshot;
        }
    }

    throw new RuntimeException("No snapshot for {$componentName}.");
}

/**
 * Sends one Livewire call over HTTP, as the browser does.
 *
 * @param  array<string, mixed>  $updates
 */
function livewireCallOverHttp(TestCase $test, User $user, string $snapshot, string $method, array $updates = []): TestResponse
{
    $test->actingAs($user->fresh());

    return $test->withHeader('X-Livewire', 'true')
        ->postJson(route('default-livewire.update'), [
            'components' => [[
                'snapshot' => $snapshot,
                'updates' => $updates,
                'calls' => [['path' => '', 'method' => $method, 'params' => []]],
            ]],
        ]);
}

it('does not count a started but unconfirmed two-factor on any gated page', function (string $path) {
    $user = User::factory()->create(['role' => UserRole::Management]);
    $user->forceFill(['two_factor_secret' => encrypt('started-secret'), 'two_factor_confirmed_at' => null])->save();

    $this->actingAs($user)->get($path)->assertRedirect(route('security.edit'));
})->with([
    'dashboard' => ['/dashboard'],
    'admin panel' => ['/admin'],
    'profile' => ['/settings/profile'],
    'appearance' => ['/settings/appearance'],
]);

it('completes two-factor setup for Management and then reaches the dashboard', function () {
    $user = User::factory()->create(['role' => UserRole::Management]);

    $this->actingAs($user)->get('/dashboard')->assertRedirect(route('security.edit'));
    $this->actingAs($user)->get(route('security.edit'))->assertRedirect(route('password.confirm'));

    $page = $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('security.edit'))
        ->assertOk()
        ->getContent();

    $modal = snapshotOfComponent($page, 'pages::settings.two-factor-setup-modal');
    livewireCallOverHttp($this, $user, $modal, 'startTwoFactorSetup')->assertOk();

    $secret = decrypt($user->fresh()->two_factor_secret);
    $code = (new Google2FA)->getCurrentOtp($secret);

    livewireCallOverHttp($this, $user, $modal, 'confirmTwoFactor', ['code' => $code])->assertOk();

    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
    $this->actingAs($user->fresh())->get('/dashboard')->assertOk();

    $this->actingAs($user->fresh())->post(route('logout'))->assertRedirect();
    $this->get('/dashboard')->assertRedirect('/login');
});
