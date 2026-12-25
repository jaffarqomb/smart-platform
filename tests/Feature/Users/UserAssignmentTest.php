<?php

use App\Actions\Users\SaveUser;
use App\Enums\UserRole;
use App\Models\AuditEvent;
use App\Models\Department;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->management = User::factory()->withTwoFactor()->create(['role' => UserRole::Management]);
    $this->design = Department::factory()->create(['name' => 'Design']);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function assignmentInput(array $overrides = []): array
{
    return array_merge([
        'name' => 'Sara Ali',
        'email' => 'sara@example.com',
        'role' => UserRole::Creative->value,
        'department_id' => null,
        'is_full_time' => false,
    ], $overrides);
}

it('refuses a Creative or Team Lead without a department', function (string $role) {
    $save = fn () => app(SaveUser::class)->create(assignmentInput(['role' => $role]), $this->management);

    expect($save)->toThrow(ValidationException::class)
        ->and(User::query()->where('email', 'sara@example.com')->exists())->toBeFalse();
})->with([
    'creative' => [UserRole::Creative->value],
    'team lead' => [UserRole::TeamLead->value],
]);

it('clears the department and full-time flag for a role that has none', function (string $role) {
    $user = app(SaveUser::class)->create(assignmentInput([
        'role' => $role,
        'department_id' => $this->design->id,
        'is_full_time' => true,
    ]), $this->management);

    expect($user->fresh())
        ->department_id->toBeNull()
        ->is_full_time->toBeFalse();
})->with([
    'management' => [UserRole::Management->value],
    'account manager' => [UserRole::AccountManager->value],
    'finance hr' => [UserRole::FinanceHr->value],
    'freelancer' => [UserRole::Freelancer->value],
]);

it('keeps full-time status only for a Creative', function () {
    $creative = app(SaveUser::class)->create(assignmentInput([
        'department_id' => $this->design->id,
        'is_full_time' => true,
    ]), $this->management);
    $teamLead = app(SaveUser::class)->create(assignmentInput([
        'email' => 'lead@example.com',
        'role' => UserRole::TeamLead->value,
        'department_id' => $this->design->id,
        'is_full_time' => true,
    ]), $this->management);

    expect($creative->is_full_time)->toBeTrue()
        ->and($teamLead->is_full_time)->toBeFalse();
});

it('allows only one Team Lead per department', function () {
    app(SaveUser::class)->create(assignmentInput([
        'role' => UserRole::TeamLead->value,
        'department_id' => $this->design->id,
    ]), $this->management);

    $second = fn () => app(SaveUser::class)->create(assignmentInput([
        'email' => 'second@example.com',
        'role' => UserRole::TeamLead->value,
        'department_id' => $this->design->id,
    ]), $this->management);

    expect($second)->toThrow(ValidationException::class);
});

it('refuses to change the last Management user to another role', function () {
    $change = fn () => app(SaveUser::class)->update($this->management, assignmentInput([
        'name' => $this->management->name,
        'email' => $this->management->email,
        'role' => UserRole::Creative->value,
        'department_id' => $this->design->id,
    ]), $this->management);

    expect($change)->toThrow(ValidationException::class)
        ->and($this->management->fresh()->role)->toBe(UserRole::Management);
});

it('allows a Management user to change role while another Management user remains', function () {
    $other = User::factory()->withTwoFactor()->create(['role' => UserRole::Management]);

    app(SaveUser::class)->update($other, assignmentInput([
        'name' => $other->name,
        'email' => $other->email,
        'role' => UserRole::FinanceHr->value,
    ]), $this->management);

    expect($other->fresh()->role)->toBe(UserRole::FinanceHr);
});

it('records the before and after values when a role and department change', function () {
    $freelancer = User::factory()->create(['role' => UserRole::Freelancer, 'email' => 'fl@example.com']);

    app(SaveUser::class)->update($freelancer, assignmentInput([
        'name' => $freelancer->name,
        'email' => 'fl@example.com',
        'role' => UserRole::Creative->value,
        'department_id' => $this->design->id,
    ]), $this->management);

    $event = AuditEvent::query()->where('event_type', 'user_updated')->sole();

    expect($event->actor_user_id)->toBe($this->management->id)
        ->and($event->subject_id)->toBe($freelancer->id)
        ->and($event->details['changes'])->toMatchArray([
            'role' => ['from' => 'freelancer', 'to' => 'creative'],
            'department_id' => ['from' => null, 'to' => $this->design->id],
        ]);
});

it('records a full-time change on a Creative', function () {
    $creative = app(SaveUser::class)->create(assignmentInput(['department_id' => $this->design->id]), $this->management);

    app(SaveUser::class)->update($creative, assignmentInput([
        'name' => $creative->name,
        'email' => $creative->email,
        'department_id' => $this->design->id,
        'is_full_time' => true,
    ]), $this->management);

    expect(AuditEvent::query()->where('event_type', 'user_updated')->sole()->details['changes'])
        ->toMatchArray(['is_full_time' => ['from' => false, 'to' => true]]);
});

it('unverifies a changed email as the profile page does', function () {
    $creative = app(SaveUser::class)->create(assignmentInput(['department_id' => $this->design->id]), $this->management);
    $creative->forceFill(['email_verified_at' => now()])->save();

    app(SaveUser::class)->update($creative, assignmentInput([
        'name' => $creative->name,
        'email' => 'new@example.com',
        'department_id' => $this->design->id,
    ]), $this->management);

    expect($creative->fresh())
        ->email->toBe('new@example.com')
        ->email_verified_at->toBeNull();
});

it('lowercases the email before saving it', function () {
    $user = app(SaveUser::class)->create(assignmentInput([
        'email' => 'Mixed.Case@Example.COM',
        'department_id' => $this->design->id,
    ]), $this->management);

    expect($user->email)->toBe('mixed.case@example.com');
});

it('does not mass-assign role, department or full-time status', function () {
    $user = new User;

    $user->fill([
        'name' => 'Attempt',
        'role' => UserRole::Management->value,
        'department_id' => $this->design->id,
        'is_full_time' => true,
    ]);

    expect($user->getAttributes())->not->toHaveKeys(['role', 'department_id', 'is_full_time']);
});

it('refuses the user actions to a non-Management actor', function () {
    $creative = User::factory()->create(['role' => UserRole::Creative, 'department_id' => $this->design->id]);

    $create = fn () => app(SaveUser::class)->create(assignmentInput(['department_id' => $this->design->id]), $creative);
    $update = fn () => app(SaveUser::class)->update($creative, assignmentInput([
        'name' => $creative->name,
        'email' => $creative->email,
        'role' => UserRole::Freelancer->value,
    ]), $creative);

    expect($create)->toThrow(AuthorizationException::class)
        ->and($update)->toThrow(AuthorizationException::class)
        ->and($creative->fresh()->role)->toBe(UserRole::Creative);
});
