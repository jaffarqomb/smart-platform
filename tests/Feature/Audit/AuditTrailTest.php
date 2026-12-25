<?php

use App\Actions\Departments\SaveDepartment;
use App\Actions\Users\SaveUser;
use App\Enums\UserRole;
use App\Models\AuditEvent;
use App\Models\Department;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Gate;

beforeEach(function () {
    $this->management = User::factory()->withTwoFactor()->create(['role' => UserRole::Management]);
    $this->design = Department::factory()->create(['name' => 'Design']);
});

it('writes an audit record when an account is created', function () {
    $user = app(SaveUser::class)->create([
        'name' => 'Sara Ali',
        'email' => 'sara@example.com',
        'role' => UserRole::Creative->value,
        'department_id' => $this->design->id,
        'is_full_time' => true,
    ], $this->management);

    $event = AuditEvent::query()->where('event_type', 'user_created')->sole();

    expect($event)
        ->actor_user_id->toBe($this->management->id)
        ->subject_type->toBe(User::class)
        ->subject_id->toBe($user->id)
        ->and($event->details)->toMatchArray([
            'actor_name' => $this->management->name,
            'role' => 'creative',
            'department_id' => $this->design->id,
            'is_full_time' => true,
        ]);
});

it('writes an audit record when a department changes', function () {
    app(SaveDepartment::class)->update($this->design, ['name' => 'Design Team'], $this->management);

    expect(AuditEvent::query()->where('event_type', 'department_updated')->sole()->details['changes'])
        ->toHaveKey('name');
});

it('never stores a password, two-factor secret or token', function () {
    $user = app(SaveUser::class)->create([
        'name' => 'Sara Ali',
        'email' => 'sara@example.com',
        'role' => UserRole::Freelancer->value,
    ], $this->management);
    $user->forceFill(['two_factor_secret' => 'SECRETVALUE', 'two_factor_recovery_codes' => 'RECOVERYVALUE'])->save();

    $stored = AuditEvent::query()->get()->toJson();

    expect($stored)
        ->not->toContain('password')
        ->not->toContain('two_factor')
        ->not->toContain('SECRETVALUE')
        ->not->toContain('RECOVERYVALUE');
});

it('does not let any role create, change or delete an audit record', function (UserRole $role) {
    $actor = User::factory()->create(['role' => $role]);
    $event = AuditEvent::record(null, 'user_created', User::class, 1, []);

    expect(Gate::forUser($actor)->denies('create', AuditEvent::class))->toBeTrue()
        ->and(Gate::forUser($actor)->denies('update', $event))->toBeTrue()
        ->and(Gate::forUser($actor)->denies('delete', $event))->toBeTrue()
        ->and(Gate::forUser($actor)->denies('deleteAny', AuditEvent::class))->toBeTrue();
})->with(array_map(fn (UserRole $role): array => [$role], UserRole::cases()));

it('refuses to update or delete an audit record on the model', function () {
    $event = AuditEvent::record(null, 'user_created', User::class, 1, ['note' => 'x']);

    expect(fn () => $event->update(['event_type' => 'changed']))->toThrow(LogicException::class)
        ->and(fn () => $event->delete())->toThrow(LogicException::class)
        ->and(AuditEvent::query()->whereKey($event->id)->value('event_type'))->toBe('user_created');
});

it('refuses to delete a user who has audit records, and keeps the actor link', function () {
    $actor = User::factory()->create(['name' => 'Layla Kareem', 'role' => UserRole::Management]);
    AuditEvent::record($actor, 'user_created', User::class, 1, []);

    expect(fn () => $actor->delete())->toThrow(QueryException::class);

    expect(AuditEvent::query()->sole()->actor_user_id)->toBe($actor->id);
});
