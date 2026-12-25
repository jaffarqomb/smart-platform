<?php

use App\Actions\Departments\SaveDepartment;
use App\Actions\Users\SaveUser;
use App\Enums\UserRole;
use App\Models\AuditEvent;
use App\Models\Department;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

/**
 * Two admins can have the same record open. Each save must act on the stored row, not on the copy its page loaded.
 * SQLite ignores row locks, so these tests prove the re-read, not the locking.
 */
beforeEach(function () {
    $this->management = User::factory()->withTwoFactor()->create(['role' => UserRole::Management]);
    $this->design = Department::factory()->create(['name' => 'Design']);
    $this->video = Department::factory()->create(['name' => 'Video']);
    $this->lead = User::factory()->create(['role' => UserRole::TeamLead]);
    $this->lead->forceFill(['department_id' => $this->design->id])->save();
});

it('clears a lead that another admin set after the department was opened', function () {
    $openedEarlier = Department::query()->findOrFail($this->design->id);
    app(SaveDepartment::class)->update($this->design, ['name' => 'Design', 'team_lead_user_id' => $this->lead->id], $this->management);

    app(SaveDepartment::class)->update($openedEarlier, ['name' => 'Design', 'team_lead_user_id' => null], $this->management);

    expect($this->design->fresh()->team_lead_user_id)->toBeNull()
        ->and(AuditEvent::query()->latest('id')->first()->details['changes']['team_lead_user_id'])
        ->toBe(['from' => $this->lead->id, 'to' => null]);
});

it('audits the stored values when the user was changed after being opened', function () {
    $openedEarlier = User::query()->findOrFail($this->lead->id);
    $data = ['name' => 'First Rename', 'email' => $this->lead->email, 'role' => 'team_lead', 'department_id' => $this->design->id];
    app(SaveUser::class)->update($this->lead, $data, $this->management);

    app(SaveUser::class)->update($openedEarlier, [...$data, 'name' => 'Second Rename'], $this->management);

    expect(AuditEvent::query()->latest('id')->first()->details['changes']['name'])
        ->toBe(['from' => 'First Rename', 'to' => 'Second Rename']);
});

it('protects the last Management user when the page loaded before their promotion', function () {
    $openedEarlier = User::query()->findOrFail($this->lead->id);
    $this->lead->forceFill(['role' => UserRole::Management, 'department_id' => null])->save();
    $this->management->forceFill(['role' => UserRole::FinanceHr])->save();
    $actor = $this->lead->fresh();

    expect(fn () => app(SaveUser::class)->update($openedEarlier, [
        'name' => $actor->name,
        'email' => $actor->email,
        'role' => 'finance_hr',
    ], $actor))->toThrow(ValidationException::class);

    expect($actor->fresh()->role)->toBe(UserRole::Management);
});

it('refuses to delete a user who leads a department', function () {
    app(SaveDepartment::class)->update($this->design, ['name' => 'Design', 'team_lead_user_id' => $this->lead->id], $this->management);

    expect(fn () => $this->lead->delete())->toThrow(QueryException::class);
    expect($this->design->fresh()->team_lead_user_id)->toBe($this->lead->id);
});
