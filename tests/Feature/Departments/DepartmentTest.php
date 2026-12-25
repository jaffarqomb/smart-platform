<?php

use App\Actions\Departments\SaveDepartment;
use App\Actions\Users\SaveUser;
use App\Enums\UserRole;
use App\Models\AuditEvent;
use App\Models\Department;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->management = User::factory()->withTwoFactor()->create(['role' => UserRole::Management]);
    $this->design = Department::factory()->create(['name' => 'Design']);
    $this->video = Department::factory()->create(['name' => 'Video']);
});

/**
 * @param  array<string, mixed>  $overrides
 */
function personInput(string $email, UserRole $role, ?Department $department, array $overrides = []): array
{
    return array_merge([
        'name' => ucfirst(strtok($email, '@')),
        'email' => $email,
        'role' => $role->value,
        'department_id' => $department?->id,
    ], $overrides);
}

function makeTeamLead(string $email, Department $department): User
{
    return app(SaveUser::class)->create(
        personInput($email, UserRole::TeamLead, $department),
        test()->management,
    );
}

it('assigns one Team Lead per department', function () {
    $lead = makeTeamLead('lead@example.com', $this->design);

    app(SaveDepartment::class)->update($this->design, ['name' => 'Design', 'team_lead_user_id' => $lead->id], $this->management);

    expect($this->design->fresh()->teamLead->is($lead))->toBeTrue();
});

it('refuses a lead who is not a Team Lead of that department', function (string $case) {
    $creative = app(SaveUser::class)->create(personInput('cr@example.com', UserRole::Creative, $this->design), $this->management);
    $otherLead = makeTeamLead('other@example.com', $this->video);
    $leadId = $case === 'a Creative' ? $creative->id : $otherLead->id;

    $assign = fn () => app(SaveDepartment::class)->update(
        $this->design,
        ['name' => 'Design', 'team_lead_user_id' => $leadId],
        $this->management,
    );

    expect($assign)->toThrow(ValidationException::class)
        ->and($this->design->fresh()->team_lead_user_id)->toBeNull();
})->with(['a Creative', 'a Team Lead of another department']);

it('refuses one person leading a second department', function () {
    $lead = makeTeamLead('lead@example.com', $this->design);
    app(SaveDepartment::class)->update($this->design, ['name' => 'Design', 'team_lead_user_id' => $lead->id], $this->management);

    $assign = fn () => app(SaveDepartment::class)->update(
        $this->video,
        ['name' => 'Video', 'team_lead_user_id' => $lead->id],
        $this->management,
    );

    expect($assign)->toThrow(ValidationException::class);
});

it('does not count the Team Lead as a creative in the department roster', function () {
    makeTeamLead('lead@example.com', $this->design);
    app(SaveUser::class)->create(personInput('one@example.com', UserRole::Creative, $this->design), $this->management);
    app(SaveUser::class)->create(personInput('two@example.com', UserRole::Creative, $this->design), $this->management);

    expect($this->design->creatives()->count())->toBe(2);
});

it('lets a Team Lead see only people in their own department', function () {
    $lead = makeTeamLead('lead@example.com', $this->design);
    $own = app(SaveUser::class)->create(personInput('own@example.com', UserRole::Creative, $this->design), $this->management);
    $elsewhere = app(SaveUser::class)->create(personInput('video@example.com', UserRole::Creative, $this->video), $this->management);

    $visible = User::query()->inDepartmentOf($lead)->pluck('id');

    expect($visible)->toContain($own->id, $lead->id)
        ->and($visible)->not->toContain($elsewhere->id, $this->management->id);
});

it('shows nobody to a viewer who is not a Team Lead with a department', function () {
    $creative = app(SaveUser::class)->create(personInput('cr@example.com', UserRole::Creative, $this->design), $this->management);
    $freelancer = User::factory()->create(['role' => UserRole::Freelancer]);

    expect(User::query()->inDepartmentOf($creative)->count())->toBe(0)
        ->and(User::query()->inDepartmentOf($freelancer)->count())->toBe(0);
});

it('clears the lead when the lead changes role', function () {
    $lead = makeTeamLead('lead@example.com', $this->design);
    app(SaveDepartment::class)->update($this->design, ['name' => 'Design', 'team_lead_user_id' => $lead->id], $this->management);

    app(SaveUser::class)->update($lead, personInput('lead@example.com', UserRole::Creative, $this->design), $this->management);

    expect($this->design->fresh()->team_lead_user_id)->toBeNull()
        ->and(AuditEvent::query()->where('event_type', 'department_updated')->latest('id')->first()->details['changes'])
        ->toMatchArray(['team_lead_user_id' => ['from' => $lead->id, 'to' => null]]);
});

it('clears the lead when the lead moves to another department', function () {
    $lead = makeTeamLead('lead@example.com', $this->design);
    app(SaveDepartment::class)->update($this->design, ['name' => 'Design', 'team_lead_user_id' => $lead->id], $this->management);

    app(SaveUser::class)->update($lead, personInput('lead@example.com', UserRole::TeamLead, $this->video), $this->management);

    expect($this->design->fresh()->team_lead_user_id)->toBeNull();
});

it('audits a department rename and lead change', function () {
    $lead = makeTeamLead('lead@example.com', $this->design);

    app(SaveDepartment::class)->update($this->design, ['name' => 'Design Team', 'team_lead_user_id' => $lead->id], $this->management);

    expect(AuditEvent::query()->where('event_type', 'department_updated')->latest('id')->first()->details['changes'])
        ->toMatchArray([
            'name' => ['from' => 'Design', 'to' => 'Design Team'],
            'team_lead_user_id' => ['from' => null, 'to' => $lead->id],
        ]);
});

it('offers no deletion of users or departments to anyone', function () {
    expect(Gate::forUser($this->management)->denies('delete', $this->design))->toBeTrue()
        ->and(Gate::forUser($this->management)->denies('deleteAny', User::class))->toBeTrue();
});

it('lets only Management manage departments', function (UserRole $role, bool $allowed) {
    $actor = User::factory()->create(['role' => $role]);

    expect(Gate::forUser($actor)->allows('update', $this->design))->toBe($allowed)
        ->and(Gate::forUser($actor)->allows('create', Department::class))->toBe($allowed);
})->with([
    'management' => [UserRole::Management, true],
    'account manager' => [UserRole::AccountManager, false],
    'team lead' => [UserRole::TeamLead, false],
    'creative' => [UserRole::Creative, false],
    'finance hr' => [UserRole::FinanceHr, false],
    'freelancer' => [UserRole::Freelancer, false],
]);
