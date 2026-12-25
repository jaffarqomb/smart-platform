<?php

use App\Actions\Departments\SaveDepartment;
use App\Actions\Users\SaveUser;
use App\Enums\UserRole;
use App\Models\Department;
use App\Models\User;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->management = User::factory()->withTwoFactor()->create(['role' => UserRole::Management]);
    $this->design = Department::factory()->create(['name' => 'Design']);
    $this->video = Department::factory()->create(['name' => 'Video']);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function tamperedInput(array $overrides = []): array
{
    return array_merge([
        'name' => 'Sara Ali',
        'email' => 'sara@example.com',
        'role' => UserRole::Creative->value,
        'department_id' => null,
        'is_full_time' => false,
    ], $overrides);
}

it('refuses a department that does not exist', function () {
    $save = fn () => app(SaveUser::class)->create(tamperedInput([
        'department_id' => 999999,
    ]), $this->management);

    expect($save)->toThrow(ValidationException::class)
        ->and(User::query()->where('email', 'sara@example.com')->exists())->toBeFalse();
});

it('refuses a role outside the six roles', function () {
    $save = fn () => app(SaveUser::class)->create(tamperedInput([
        'role' => 'superuser',
        'department_id' => $this->design->id,
    ]), $this->management);

    expect($save)->toThrow(ValidationException::class)
        ->and(User::query()->where('email', 'sara@example.com')->exists())->toBeFalse();
});

it('refuses a non-boolean full-time value', function () {
    $save = fn () => app(SaveUser::class)->create(tamperedInput([
        'department_id' => $this->design->id,
        'is_full_time' => 'yes please',
    ]), $this->management);

    expect($save)->toThrow(ValidationException::class);
});

it('refuses a Team Lead in a department that already has one, when moving an existing user', function () {
    app(SaveUser::class)->create(tamperedInput([
        'email' => 'lead@example.com',
        'role' => UserRole::TeamLead->value,
        'department_id' => $this->design->id,
    ]), $this->management);
    $creative = app(SaveUser::class)->create(tamperedInput(['department_id' => $this->video->id]), $this->management);

    $promote = fn () => app(SaveUser::class)->update($creative, tamperedInput([
        'name' => $creative->name,
        'email' => $creative->email,
        'role' => UserRole::TeamLead->value,
        'department_id' => $this->design->id,
    ]), $this->management);

    expect($promote)->toThrow(ValidationException::class)
        ->and($creative->fresh()->role)->toBe(UserRole::Creative);
});

it('refuses a Freelancer as the Team Lead of a department', function () {
    $freelancer = User::factory()->create(['role' => UserRole::Freelancer]);

    $assign = fn () => app(SaveDepartment::class)->update(
        $this->design,
        ['name' => 'Design', 'team_lead_user_id' => $freelancer->id],
        $this->management,
    );

    expect($assign)->toThrow(ValidationException::class)
        ->and($this->design->fresh()->team_lead_user_id)->toBeNull();
});

it('refuses to change the last Management user to any other role', function (UserRole $role) {
    $change = fn () => app(SaveUser::class)->update($this->management, tamperedInput([
        'name' => $this->management->name,
        'email' => $this->management->email,
        'role' => $role->value,
        'department_id' => $role->requiresDepartment() ? $this->design->id : null,
    ]), $this->management);

    expect($change)->toThrow(ValidationException::class)
        ->and($this->management->fresh()->role)->toBe(UserRole::Management);
})->with(array_map(
    fn (UserRole $role): array => [$role],
    array_values(array_filter(UserRole::cases(), fn (UserRole $role): bool => $role !== UserRole::Management)),
));
