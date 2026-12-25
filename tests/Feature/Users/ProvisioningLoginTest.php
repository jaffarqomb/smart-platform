<?php

use App\Actions\Users\SaveUser;
use App\Actions\Users\SendPasswordSetupLink;
use App\Enums\UserRole;
use App\Models\AuditEvent;
use App\Models\Department;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->management = User::factory()->withTwoFactor()->create(['role' => UserRole::Management]);
    $this->design = Department::factory()->create(['name' => 'Design']);
    $this->password = 'setup-password-123';
});

/**
 * Creates a Creative through the action, sends the setup link, and returns the user with the token from the email.
 *
 * @return array{0: User, 1: string}
 */
function provisionedCreative(): array
{
    $user = app(SaveUser::class)->create([
        'name' => 'Sara Ali',
        'email' => 'sara@example.com',
        'role' => UserRole::Creative->value,
        'department_id' => test()->design->id,
    ], test()->management);

    app(SendPasswordSetupLink::class)->send($user, test()->management);

    $token = '';
    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use (&$token): bool {
        $token = $notification->token;

        return true;
    });

    return [$user, $token];
}

it('lets a person log in with the password they set through the setup link', function () {
    Notification::fake();
    [$user, $token] = provisionedCreative();

    $this->post(route('password.update'), [
        'token' => $token,
        'email' => $user->email,
        'password' => $this->password,
        'password_confirmation' => $this->password,
    ])->assertRedirect();

    $this->post(route('login.store'), [
        'email' => 'sara@example.com',
        'password' => $this->password,
    ])->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user->fresh());
    $this->get(route('dashboard'))->assertOk();
});

it('keeps the password, setup token and hash out of every audit record', function () {
    Notification::fake();
    [$user, $token] = provisionedCreative();

    $this->post(route('password.update'), [
        'token' => $token,
        'email' => $user->email,
        'password' => $this->password,
        'password_confirmation' => $this->password,
    ])->assertRedirect();

    $stored = AuditEvent::query()->get()->toJson();

    expect(AuditEvent::query()->where('event_type', 'password_setup_link_sent')->exists())->toBeTrue()
        ->and($stored)
        ->not->toContain($this->password)
        ->not->toContain($token)
        ->not->toContain($user->fresh()->password);
});

it('does not let a completed setup link be used a second time', function () {
    Notification::fake();
    [$user, $token] = provisionedCreative();
    $payload = [
        'token' => $token,
        'email' => $user->email,
        'password' => $this->password,
        'password_confirmation' => $this->password,
    ];

    $this->post(route('password.update'), $payload)->assertRedirect();
    $this->post(route('password.update'), [...$payload, 'password' => 'another-password-456', 'password_confirmation' => 'another-password-456']);

    expect(password_verify($this->password, $user->fresh()->password))->toBeTrue();
});
