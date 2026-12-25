<?php

use App\Actions\Projects\SaveProject;
use App\Enums\BudgetModel;
use App\Enums\ProjectStatus;
use App\Enums\UnusedHoursPolicy;
use App\Enums\UserRole;
use App\Models\AuditEvent;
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
    $this->accountManager = User::factory()->create(['role' => UserRole::AccountManager]);
    $this->client = Client::factory()->create();

    $this->fixedFeeInput = fn (array $overrides = []): array => array_merge([
        'client_id' => $this->client->id,
        'name' => 'Spring campaign',
        'budget_model' => BudgetModel::FixedFee->value,
        'deadline' => '2027-03-31',
        'base_hours' => '137.25',
        'value_bhd' => '7391.625',
    ], $overrides);

    $this->retainerInput = fn (array $overrides = []): array => array_merge([
        'client_id' => $this->client->id,
        'name' => 'Monthly social',
        'budget_model' => BudgetModel::Retainer->value,
        'deadline' => '2027-06-30',
        'base_hours' => '40.00',
    ], $overrides);
});

it('creates a fixed-fee project with a BHD value and planned hours as separate fields', function () {
    $project = app(SaveProject::class)->create(($this->fixedFeeInput)(['account_manager_user_id' => $this->accountManager->id]), $this->management);

    $period = $project->budgetPeriods()->sole();

    expect($project->status)->toBe(ProjectStatus::Active)
        ->and($period->base_hours)->toBe('137.25')
        ->and($period->value_bhd)->toBe('7391.625')
        ->and($period->period_start->toDateString())->toBe('2026-12-26')
        ->and($period->period_end->toDateString())->toBe('2027-03-31')
        ->and($period->unused_hours_policy)->toBeNull();
});

it('never derives planned hours from the BHD value', function () {
    $project = app(SaveProject::class)->create(($this->fixedFeeInput)([
        'base_hours' => '5.00',
        'value_bhd' => '9999.000',
        'account_manager_user_id' => $this->accountManager->id,
    ]), $this->management);

    expect($project->budgetPeriods()->sole()->base_hours)->toBe('5.00');
});

it('makes an Account Manager who creates a project its account manager', function () {
    $project = app(SaveProject::class)->create(($this->fixedFeeInput)(), $this->accountManager);

    expect($project->account_manager_user_id)->toBe($this->accountManager->id);
});

it('refuses a tampered account manager on an Account Manager create instead of using it', function () {
    $other = User::factory()->create(['role' => UserRole::AccountManager]);

    expect(fn () => app(SaveProject::class)->create(($this->fixedFeeInput)([
        'account_manager_user_id' => $other->id,
    ]), $this->accountManager))->toThrow(ValidationException::class)
        ->and(Project::query()->count())->toBe(0);
});

it('lets Management choose an account manager who holds the management role', function () {
    $founder = User::factory()->create(['role' => UserRole::Management]);

    $project = app(SaveProject::class)->create(($this->fixedFeeInput)(['account_manager_user_id' => $founder->id]), $this->management);

    expect($project->account_manager_user_id)->toBe($founder->id);
});

it('refuses an account manager whose role is neither Account Manager nor Management', function () {
    $creative = User::factory()->create(['role' => UserRole::Creative]);
    $creative->forceFill(['department_id' => Department::factory()->create()->id])->save();

    expect(fn () => app(SaveProject::class)->create(($this->fixedFeeInput)([
        'account_manager_user_id' => $creative->id,
    ]), $this->management))->toThrow(ValidationException::class);
});

it('refuses a Management create without an account manager', function () {
    expect(fn () => app(SaveProject::class)->create(($this->fixedFeeInput)(), $this->management))
        ->toThrow(ValidationException::class);
});

it('refuses a fixed-fee project without a BHD value', function () {
    expect(fn () => app(SaveProject::class)->create(($this->fixedFeeInput)([
        'value_bhd' => null,
        'account_manager_user_id' => $this->accountManager->id,
    ]), $this->management))->toThrow(ValidationException::class);
});

it('refuses an unknown budget model, an unknown client and a deadline before today', function (array $overrides) {
    expect(fn () => app(SaveProject::class)->create(($this->fixedFeeInput)(array_merge(
        ['account_manager_user_id' => $this->accountManager->id],
        $overrides,
    )), $this->management))->toThrow(ValidationException::class);
})->with([
    'unknown budget model' => [['budget_model' => 'hourly']],
    'unknown client' => [['client_id' => 999999]],
    'deadline before today' => [['deadline' => '2026-12-25']],
]);

it('refuses hours with more than two decimal places and BHD with more than three', function (array $overrides) {
    expect(fn () => app(SaveProject::class)->create(($this->fixedFeeInput)(array_merge(
        ['account_manager_user_id' => $this->accountManager->id],
        $overrides,
    )), $this->management))->toThrow(ValidationException::class);
})->with([
    'hours' => [['base_hours' => '10.001']],
    'BHD' => [['value_bhd' => '10.0001']],
]);

it('writes an audit record for project creation with its account manager', function () {
    $project = app(SaveProject::class)->create(($this->fixedFeeInput)(), $this->accountManager);

    $event = AuditEvent::query()->where('event_type', 'project_created')->sole();

    expect($event->subject_id)->toBe($project->id)
        ->and($event->details)->toMatchArray(['account_manager_user_id' => $this->accountManager->id, 'status' => 'active']);
});

it('creates a retainer with its first period for the current month and expiring unused hours by default', function () {
    $project = app(SaveProject::class)->create(($this->retainerInput)(['account_manager_user_id' => $this->accountManager->id]), $this->accountManager);

    $period = $project->budgetPeriods()->sole();

    expect($period->period_start->toDateString())->toBe('2026-12-01')
        ->and($period->period_end->toDateString())->toBe('2026-12-31')
        ->and($period->unused_hours_policy)->toBe(UnusedHoursPolicy::Expire)
        ->and($period->value_bhd)->toBeNull()
        ->and($period->rollover_cap_hours)->toBeNull()
        ->and($period->rollover_expires_on)->toBeNull();
});

it('stores a retainer first period in January when it is created at 21:30 UTC on 31 December', function () {
    $this->travelTo(Carbon::parse('2026-12-31 21:30:00', 'UTC'));

    $project = app(SaveProject::class)->create(($this->retainerInput)(), $this->accountManager);

    expect($project->budgetPeriods()->sole()->period_start->toDateString())->toBe('2027-01-01');
});

it('keeps roll-over cap and expiry for a retainer that rolls hours over', function () {
    $project = app(SaveProject::class)->create(($this->retainerInput)([
        'unused_hours_policy' => UnusedHoursPolicy::RollOver->value,
        'rollover_cap_hours' => '10.00',
        'rollover_expires_on' => '2027-02-28',
    ]), $this->accountManager);

    expect($project->budgetPeriods()->sole())
        ->unused_hours_policy->toBe(UnusedHoursPolicy::RollOver)
        ->rollover_cap_hours->toBe('10.00')
        ->rollover_expires_on->toDateString()->toBe('2027-02-28');
});

it('refuses a roll-over cap or expiry on a retainer that expires its unused hours', function () {
    expect(fn () => app(SaveProject::class)->create(($this->retainerInput)([
        'rollover_cap_hours' => '10.00',
    ]), $this->accountManager))->toThrow(ValidationException::class);
});

it('refuses a project create by a Creative', function () {
    $creative = User::factory()->create(['role' => UserRole::Creative]);

    expect(fn () => app(SaveProject::class)->create(($this->fixedFeeInput)(['account_manager_user_id' => $creative->id]), $creative))
        ->toThrow(AuthorizationException::class);
    expect(Project::query()->count())->toBe(0);
});
