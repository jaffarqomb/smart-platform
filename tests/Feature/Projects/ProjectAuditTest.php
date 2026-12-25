<?php

use App\Actions\Projects\SaveProject;
use App\Enums\BudgetModel;
use App\Enums\UserRole;
use App\Models\AuditEvent;
use App\Models\BudgetPeriod;
use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->travelTo(Carbon::create(2026, 12, 26, 10, 0, 0, 'Asia/Bahrain'));
    $this->management = User::factory()->withTwoFactor()->create(['role' => UserRole::Management]);
    $this->owner = User::factory()->create(['role' => UserRole::AccountManager]);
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
        'period_start' => '2026-12-26',
        'period_end' => '2027-03-31',
        'base_hours' => '137.25',
        'value_bhd' => '7391.625',
        'unused_hours_policy' => null,
    ]);

    $this->input = fn (array $overrides = []): array => array_merge([
        'name' => 'Spring campaign',
        'client_id' => $this->client->id,
        'budget_model' => BudgetModel::FixedFee->value,
        'deadline' => '2027-03-31',
        'status' => 'active',
        'account_manager_user_id' => $this->owner->id,
    ], $overrides);
});

it('audits a deadline change with the project deadline and the moved period end, from and to', function () {
    app(SaveProject::class)->update($this->project, ($this->input)(['deadline' => '2027-05-15']), $this->owner);

    expect(AuditEvent::query()->where('event_type', 'project_updated')->sole()->details['changes']['deadline'])
        ->toBe(['from' => '2027-03-31', 'to' => '2027-05-15'])
        ->and(AuditEvent::query()->where('event_type', 'budget_period_updated')->sole()->details['changes']['period_end'])
        ->toBe(['from' => '2027-03-31', 'to' => '2027-05-15']);
});

it('leaves the stored deadline and writes no audit record when the deadline is refused', function () {
    $this->travelTo(Carbon::create(2027, 6, 1, 10, 0, 0, 'Asia/Bahrain'));

    expect(fn () => app(SaveProject::class)->update($this->project, ($this->input)(['deadline' => '2026-11-30']), $this->owner))
        ->toThrow(ValidationException::class);

    expect($this->project->fresh()->deadline->toDateString())->toBe('2027-03-31')
        ->and(AuditEvent::query()->count())->toBe(0)
        ->and($this->project->budgetPeriods()->sole()->period_end->toDateString())->toBe('2027-03-31');
});

it('creates no project, period or audit record when a create is refused', function () {
    expect(fn () => app(SaveProject::class)->create([
        'client_id' => $this->client->id,
        'name' => 'Too early',
        'budget_model' => BudgetModel::FixedFee->value,
        'deadline' => '2026-12-25',
        'base_hours' => '10.00',
        'value_bhd' => '5.000',
        'account_manager_user_id' => $this->owner->id,
    ], $this->owner))->toThrow(ValidationException::class);

    expect(Project::query()->where('name', 'Too early')->count())->toBe(0)
        ->and(BudgetPeriod::query()->where('base_hours', '10.00')->count())->toBe(0)
        ->and(AuditEvent::query()->count())->toBe(0);
});
