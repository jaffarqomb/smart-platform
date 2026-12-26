<?php

use App\Actions\Projects\SaveProject;
use App\Enums\BudgetModel;
use App\Enums\ProjectStatus;
use App\Enums\UserRole;
use App\Models\AuditEvent;
use App\Models\BudgetPeriod;
use App\Models\Client;
use App\Models\Department;
use App\Models\Project;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->travelTo(Carbon::create(2026, 12, 26, 10, 0, 0, 'Asia/Bahrain'));
    $this->management = User::factory()->withTwoFactor()->create(['role' => UserRole::Management]);
    $this->owner = User::factory()->create(['role' => UserRole::AccountManager]);
    $this->otherAccountManager = User::factory()->create(['role' => UserRole::AccountManager]);
    $this->client = Client::factory()->create();

    $this->project = Project::factory()->create([
        'client_id' => $this->client->id,
        'account_manager_user_id' => $this->owner->id,
        'budget_model' => BudgetModel::FixedFee,
        'name' => 'Spring campaign',
        'deadline' => '2027-03-31',
    ]);
    BudgetPeriod::factory()->create([
        'project_id' => $this->project->id,
        'period_start' => '2026-12-01',
        'period_end' => '2027-03-31',
        'base_hours' => '137.25',
        'value_bhd' => '7391.625',
    ]);

    // The full form as the page submits it. Change one key per test.
    $this->input = fn (array $overrides = []): array => array_merge([
        'name' => 'Spring campaign',
        'client_id' => $this->client->id,
        'budget_model' => BudgetModel::FixedFee->value,
        'deadline' => '2027-03-31',
        'status' => ProjectStatus::Active->value,
        'account_manager_user_id' => $this->owner->id,
    ], $overrides);
});

it('lets the owning Account Manager edit a project', function () {
    app(SaveProject::class)->update($this->project, ($this->input)(['name' => 'Spring launch']), $this->owner);

    expect($this->project->fresh()->name)->toBe('Spring launch');
});

it('lets only the owning Account Manager or Management edit a project', function (string $who, bool $allowed) {
    $actor = match ($who) {
        'management' => $this->management,
        'owner' => $this->owner,
        'other account manager' => $this->otherAccountManager,
        'creative' => User::factory()->create(['role' => UserRole::Creative]),
        'finance' => User::factory()->create(['role' => UserRole::FinanceHr]),
    };
    $action = fn () => app(SaveProject::class)->update($this->project, ($this->input)(['name' => 'Renamed']), $actor);

    if ($allowed) {
        $action();
        expect($this->project->fresh()->name)->toBe('Renamed');
    } else {
        expect($action)->toThrow(AuthorizationException::class)
            ->and($this->project->fresh()->name)->toBe('Spring campaign');
    }
})->with([
    'management' => ['management', true],
    'owner' => ['owner', true],
    'other account manager' => ['other account manager', false],
    'creative' => ['creative', false],
    'finance' => ['finance', false],
]);

it('refuses a second Account Manager taking over the project', function () {
    $takeover = fn () => app(SaveProject::class)->update(
        $this->project,
        ($this->input)(['account_manager_user_id' => $this->otherAccountManager->id]),
        $this->otherAccountManager,
    );

    expect($takeover)->toThrow(AuthorizationException::class)
        ->and($this->project->fresh()->account_manager_user_id)->toBe($this->owner->id);
});

it('refuses an Account Manager who sends a different account manager on their own project', function () {
    expect(fn () => app(SaveProject::class)->update(
        $this->project,
        ($this->input)(['account_manager_user_id' => $this->otherAccountManager->id]),
        $this->owner,
    ))->toThrow(ValidationException::class)
        ->and($this->project->fresh()->account_manager_user_id)->toBe($this->owner->id);
});

it('lets Management change the account manager and audits the change', function () {
    app(SaveProject::class)->update(
        $this->project,
        ($this->input)(['account_manager_user_id' => $this->otherAccountManager->id]),
        $this->management,
    );

    $event = AuditEvent::query()->where('event_type', 'project_updated')->sole();

    expect($this->project->fresh()->account_manager_user_id)->toBe($this->otherAccountManager->id)
        ->and($event->details['changes']['account_manager_user_id'])
        ->toBe(['from' => $this->owner->id, 'to' => $this->otherAccountManager->id]);
});

it('records a completion time when a project is completed and clears it when reopened', function () {
    app(SaveProject::class)->update($this->project, ($this->input)(['status' => 'complete']), $this->owner);
    $completedAt = $this->project->fresh()->completed_at;

    app(SaveProject::class)->update($this->project, ($this->input)(['status' => 'active']), $this->owner);

    expect($completedAt)->not->toBeNull()
        ->and($this->project->fresh()->status)->toBe(ProjectStatus::Active)
        ->and($this->project->fresh()->completed_at)->toBeNull();
});

it('audits a status change with its from and to values', function () {
    app(SaveProject::class)->update($this->project, ($this->input)(['status' => 'archived']), $this->owner);

    expect(AuditEvent::query()->where('event_type', 'project_updated')->sole()->details['changes']['status'])
        ->toBe(['from' => 'active', 'to' => 'archived']);
});

it('moves the end of a fixed-fee period when its deadline changes', function () {
    app(SaveProject::class)->update($this->project, ($this->input)(['deadline' => '2027-05-15']), $this->owner);

    expect($this->project->budgetPeriods()->sole()->period_end->toDateString())->toBe('2027-05-15');
});

it('refuses a deadline before the start of a fixed-fee period', function () {
    $this->travelTo(Carbon::create(2027, 6, 1, 10, 0, 0, 'Asia/Bahrain'));

    expect(fn () => app(SaveProject::class)->update($this->project, ($this->input)(['deadline' => '2026-11-30']), $this->owner))
        ->toThrow(ValidationException::class);
});

it('allows editing an overdue project when the deadline is still after its period start', function () {
    $this->travelTo(Carbon::create(2027, 6, 1, 10, 0, 0, 'Asia/Bahrain'));

    app(SaveProject::class)->update($this->project, ($this->input)(['deadline' => '2027-06-10']), $this->owner);

    expect($this->project->fresh()->deadline->toDateString())->toBe('2027-06-10');
});

it('refuses a change of budget model after creation', function () {
    expect(fn () => app(SaveProject::class)->update(
        $this->project,
        ($this->input)(['budget_model' => BudgetModel::Retainer->value]),
        $this->owner,
    ))->toThrow(ValidationException::class);
});

it('uses the stored account manager when the page loaded before Management changed it', function () {
    $openedEarlier = Project::query()->findOrFail($this->project->id);
    app(SaveProject::class)->update(
        $this->project,
        ($this->input)(['account_manager_user_id' => $this->otherAccountManager->id]),
        $this->management,
    );

    // The owner still has the page open, but is no longer the account manager: the stored row decides.
    expect(fn () => app(SaveProject::class)->update($openedEarlier, ($this->input)(['name' => 'Stale edit']), $this->owner))
        ->toThrow(AuthorizationException::class)
        ->and($this->project->fresh()->name)->toBe('Spring campaign');
});

it('refuses an edit by an Account Manager who was a Creative by the time of the save', function () {
    $this->owner->forceFill(['role' => UserRole::Creative, 'department_id' => Department::factory()->create()->id])->save();

    expect(fn () => app(SaveProject::class)->update($this->project, ($this->input)(['name' => 'Stale']), $this->owner->fresh()))
        ->toThrow(AuthorizationException::class);
});

it('writes no audit record when nothing changed', function () {
    app(SaveProject::class)->update($this->project, ($this->input)(), $this->owner);

    expect(AuditEvent::query()->count())->toBe(0);
});
