<?php

use App\Actions\Users\SaveUser;
use App\Actions\Users\SendPasswordSetupLink;
use App\Enums\UserRole;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Models\AuditEvent;
use App\Models\Department;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

beforeEach(function () {
    $this->management = User::factory()->withTwoFactor()->create(['role' => UserRole::Management]);
    $this->design = Department::factory()->create(['name' => 'Design']);
    $this->newCreative = fn (): User => app(SaveUser::class)->create([
        'name' => 'Sara Ali',
        'email' => 'sara@example.com',
        'role' => UserRole::Creative->value,
        'department_id' => $this->design->id,
    ], $this->management);
});

it('creates an account without a password and emails a setup link', function () {
    Notification::fake();
    $user = ($this->newCreative)();

    $sent = app(SendPasswordSetupLink::class)->send($user, $this->management);

    expect($sent)->toBeTrue()
        ->and($user->fresh()->email_verified_at)->toBeNull();
    Notification::assertSentTo($user, ResetPassword::class);
});

it('marks the email as verified when the setup link is completed', function () {
    $user = ($this->newCreative)();
    $token = Password::broker(config('fortify.passwords'))->createToken($user);

    $this->post(route('password.update'), [
        'token' => $token,
        'email' => $user->email,
        'password' => 'setup-password-123',
        'password_confirmation' => 'setup-password-123',
    ])->assertRedirect();

    expect($user->fresh())
        ->email_verified_at->not->toBeNull()
        ->and(password_verify('setup-password-123', $user->fresh()->password))->toBeTrue();
});

it('keeps the account and tells the admin when the setup email fails', function () {
    Password::shouldReceive('broker')->andThrow(new RuntimeException('mail transport down'));
    $user = ($this->newCreative)();

    $sent = app(SendPasswordSetupLink::class)->send($user, $this->management);

    expect($sent)->toBeFalse()
        ->and(User::query()->whereKey($user->id)->exists())->toBeTrue()
        ->and(AuditEvent::query()->where('event_type', 'password_setup_link_failed')->exists())->toBeTrue();
});

it('throttles a second setup link sent straight after the first', function () {
    Notification::fake();
    $user = ($this->newCreative)();

    $first = app(SendPasswordSetupLink::class)->send($user, $this->management);
    $second = app(SendPasswordSetupLink::class)->send($user, $this->management);

    expect($first)->toBeTrue()
        ->and($second)->toBeFalse();
    Notification::assertSentToTimes($user, ResetPassword::class, 1);
});

it('audits each setup link sent without storing the token', function () {
    Notification::fake();
    $user = ($this->newCreative)();

    app(SendPasswordSetupLink::class)->send($user, $this->management);

    $event = AuditEvent::query()->where('event_type', 'password_setup_link_sent')->sole();
    expect($event->details)->not->toHaveKey('token')
        ->and($event->actor_user_id)->toBe($this->management->id);
});

it('does not let a Creative resend or create accounts', function () {
    $creative = User::factory()->create(['role' => UserRole::Creative, 'department_id' => $this->design->id]);

    expect(Gate::forUser($creative)->denies('create', User::class))->toBeTrue()
        ->and(Gate::forUser($creative)->denies('update', $this->management))->toBeTrue();
});

it('shows the create form and reports a failed setup email to Management', function () {
    Notification::fake();
    Password::shouldReceive('broker')->andThrow(new RuntimeException('mail transport down'));

    $this->actingAs($this->management)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get('/admin/users/create')
        ->assertOk();

    Livewire\Livewire::actingAs($this->management)
        ->test(CreateUser::class)
        ->set('data.name', 'Omar Hasan')
        ->set('data.email', 'omar@example.com')
        ->set('data.role', UserRole::Freelancer->value)
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertNotified('Account created, but the setup link was not sent');

    expect(User::query()->where('email', 'omar@example.com')->exists())->toBeTrue();
});
