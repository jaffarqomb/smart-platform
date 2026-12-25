<?php

use App\Actions\Departments\SaveDepartment;
use App\Actions\InterimSettings\SaveInterimSettings;
use App\Actions\Users\SaveUser;
use App\Enums\RetainerWarningBasis;
use App\Enums\UserRole;
use App\Models\AuditEvent;
use App\Models\Department;
use App\Models\InterimSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->management = User::factory()->withTwoFactor()->create(['role' => UserRole::Management]);
    $this->design = Department::factory()->create(['name' => 'Design']);
    $this->video = Department::factory()->create(['name' => 'Video']);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function personData(array $overrides = []): array
{
    return array_merge([
        'name' => 'Sara Ali',
        'email' => 'sara@example.com',
        'role' => UserRole::Creative->value,
        'department_id' => null,
        'is_full_time' => false,
    ], $overrides);
}

it('writes no audit record when a user is saved with unchanged values', function () {
    $creative = app(SaveUser::class)->create(personData(['department_id' => $this->design->id]), $this->management);
    DB::table('audit_events')->delete();

    app(SaveUser::class)->update($creative, personData([
        'department_id' => $this->design->id,
    ]), $this->management);

    expect(AuditEvent::query()->count())->toBe(0);
});

it('writes no audit record when a department is saved with unchanged values', function () {
    app(SaveDepartment::class)->update($this->design, ['name' => 'Design'], $this->management);

    expect(AuditEvent::query()->count())->toBe(0);
});

it('leaves neither the user change nor an audit record when the audit write fails', function () {
    $creative = app(SaveUser::class)->create(personData(['department_id' => $this->design->id]), $this->management);
    DB::table('audit_events')->delete();
    AuditEvent::creating(fn () => throw new RuntimeException('audit store unavailable'));

    expect(fn () => app(SaveUser::class)->update($creative, personData([
        'name' => 'Renamed Person',
        'department_id' => $this->video->id,
    ]), $this->management))->toThrow(RuntimeException::class);

    expect($creative->fresh())
        ->name->toBe('Sara Ali')
        ->department_id->toBe($this->design->id)
        ->and(AuditEvent::query()->count())->toBe(0);
});

it('leaves the department and its lead untouched when the lead-release audit fails', function () {
    $lead = app(SaveUser::class)->create(personData([
        'email' => 'lead@example.com',
        'role' => UserRole::TeamLead->value,
        'department_id' => $this->design->id,
    ]), $this->management);
    app(SaveDepartment::class)->update($this->design, ['name' => 'Design', 'team_lead_user_id' => $lead->id], $this->management);
    DB::table('audit_events')->delete();
    AuditEvent::creating(fn () => throw new RuntimeException('audit store unavailable'));

    expect(fn () => app(SaveUser::class)->update($lead, personData([
        'email' => 'lead@example.com',
        'role' => UserRole::Creative->value,
        'department_id' => $this->design->id,
    ]), $this->management))->toThrow(RuntimeException::class);

    expect($this->design->fresh()->team_lead_user_id)->toBe($lead->id)
        ->and($lead->fresh()->role)->toBe(UserRole::TeamLead);
});

it('stores no interim setting when its audit write fails', function () {
    AuditEvent::creating(fn () => throw new RuntimeException('audit store unavailable'));

    expect(fn () => app(SaveInterimSettings::class)->save([
        'overtime_eligible_roles' => [UserRole::Creative->value],
        'count_rejected_overtime_toward_budget' => true,
        'retainer_warning_basis' => RetainerWarningBasis::MonthOnly->value,
    ], $this->management))->toThrow(RuntimeException::class);

    expect(InterimSetting::query()->count())->toBe(0);
});

it('refuses a bulk query-builder update of audit records', function () {
    AuditEvent::record($this->management, 'user_created', User::class, 1, []);

    expect(fn () => AuditEvent::query()->update(['event_type' => 'changed']))->toThrow(Throwable::class);
    expect(AuditEvent::query()->value('event_type'))->toBe('user_created');
});

it('refuses base query-builder writes forwarded by the model', function (string $method, array $arguments) {
    AuditEvent::record($this->management, 'user_created', User::class, 1, []);

    expect(fn () => AuditEvent::query()->{$method}(...$arguments))->toThrow(LogicException::class);
    expect(AuditEvent::query()->value('event_type'))->toBe('user_created');
})->with([
    'updateOrInsert' => ['updateOrInsert', [['subject_id' => 1], ['event_type' => 'changed']]],
    'updateFrom' => ['updateFrom', [['event_type' => 'changed']]],
]);

it('refuses a bulk query-builder delete of audit records', function () {
    AuditEvent::record($this->management, 'user_created', User::class, 1, []);

    expect(fn () => AuditEvent::query()->delete())->toThrow(Throwable::class);
    expect(AuditEvent::query()->count())->toBe(1);
});
