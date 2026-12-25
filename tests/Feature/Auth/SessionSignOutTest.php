<?php

use App\Actions\Fortify\ResetUserPassword;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

/**
 * A second device is a session opened before the password changed. The guard is reset before each later request, so the
 * user is read from the session again, as on a real request.
 */
function resetPasswordElsewhere(User $user): void
{
    app(ResetUserPassword::class)->reset(User::query()->findOrFail($user->id), [
        'password' => 'A-new-password-9!',
        'password_confirmation' => 'A-new-password-9!',
    ]);
    auth()->forgetGuards();
}

function snapshotOf(string $html, string $component): string
{
    preg_match_all('/wire:snapshot="([^"]+)"/', $html, $matches);

    return collect($matches[1])
        ->map(fn (string $snapshot): string => html_entity_decode($snapshot, ENT_QUOTES))
        ->sole(fn (string $snapshot): bool => str_ends_with(json_decode($snapshot, true)['memo']['name'], $component));
}

it('signs out an open session after the password is reset', function (string $path) {
    $user = User::factory()->withTwoFactor()->create(['role' => UserRole::Management]);
    $this->withSession([auth()->guard('web')->getName() => $user->id])->get($path)->assertOk();

    resetPasswordElsewhere($user);

    $this->get($path)->assertRedirect(route('login'));
    $this->assertGuest();
})->with(['dashboard' => ['/dashboard'], 'admin panel' => ['/admin']]);

it('refuses a Livewire update from a session opened before the reset', function () {
    $user = User::factory()->create();
    $page = $this->withSession([auth()->guard('web')->getName() => $user->id])->get('/settings/profile')->assertOk();
    $snapshot = snapshotOf($page->getContent(), 'settings.profile');

    resetPasswordElsewhere($user);

    $this->withHeaders(['X-Livewire' => '1'])->postJson(Livewire::getUpdateUri(), [
        'components' => [['snapshot' => $snapshot, 'updates' => ['name' => 'Changed By Thief'], 'calls' => [
            ['method' => 'updateProfileInformation', 'params' => [], 'path' => '', 'metadata' => []],
        ]]],
    ])->assertUnauthorized();

    expect($user->fresh()->name)->toBe($user->name);
});

it('keeps a session signed in while the password is unchanged', function () {
    $user = User::factory()->create();
    $this->withSession([auth()->guard('web')->getName() => $user->id])->get('/dashboard')->assertOk();
    auth()->forgetGuards();

    $this->get('/dashboard')->assertOk();
});

it('keeps the person who changes their own password signed in', function () {
    $user = User::factory()->create();
    $page = $this->withSession([
        auth()->guard('web')->getName() => $user->id,
        'auth.password_confirmed_at' => time(),
    ])->get('/settings/security')->assertOk();
    auth()->forgetGuards();

    $this->withHeaders(['X-Livewire' => '1'])->postJson(Livewire::getUpdateUri(), [
        'components' => [['snapshot' => snapshotOf($page->getContent(), 'settings.security'), 'updates' => [
            'current_password' => 'password',
            'password' => 'A-new-password-9!',
            'password_confirmation' => 'A-new-password-9!',
        ], 'calls' => [['method' => 'updatePassword', 'params' => [], 'path' => '', 'metadata' => []]]]],
    ])->assertOk();
    auth()->forgetGuards();

    expect(Hash::check('A-new-password-9!', $user->fresh()->password))->toBeTrue();
    $this->flushHeaders()->get('/dashboard')->assertOk();
});
