<?php

use App\Enums\BudgetModel;
use App\Enums\ProjectStatus;
use App\Enums\UnusedHoursPolicy;
use App\Enums\UserRole;
use App\Models\BudgetPeriod;
use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->travelTo(Carbon::create(2026, 12, 15, 10, 0, 0, 'Asia/Bahrain'));
    $this->owner = User::factory()->create(['role' => UserRole::AccountManager]);

    // An active retainer with its December period, as project creation makes it.
    $this->retainer = Project::factory()->create([
        'client_id' => Client::factory()->create()->id,
        'account_manager_user_id' => $this->owner->id,
        'budget_model' => BudgetModel::Retainer,
    ]);
    BudgetPeriod::factory()->create([
        'project_id' => $this->retainer->id,
        'period_start' => '2026-12-01',
        'period_end' => '2026-12-31',
        'base_hours' => '40.00',
        'value_bhd' => '880.000',
        'unused_hours_policy' => UnusedHoursPolicy::Expire,
    ]);
});

it('ends each created month on its last calendar day, December to February', function () {
    foreach (['2027-01-01', '2027-02-01'] as $day) {
        $this->travelTo(Carbon::parse($day, 'Asia/Bahrain')->setTime(0, 5));
        $this->artisan('retainers:create-monthly-periods')->assertSuccessful();
    }

    expect($this->retainer->budgetPeriods()->whereDate('period_start', '2027-01-01')->sole()->period_end->toDateString())->toBe('2027-01-31')
        ->and($this->retainer->budgetPeriods()->whereDate('period_start', '2027-02-01')->sole()->period_end->toDateString())->toBe('2027-02-28');
});

it('skips an archived retainer', function () {
    $this->retainer->forceFill(['status' => ProjectStatus::Archived])->save();
    $this->travelTo(Carbon::create(2027, 1, 1, 0, 5, 0, 'Asia/Bahrain'));

    $this->artisan('retainers:create-monthly-periods')->assertSuccessful();

    expect($this->retainer->budgetPeriods()->count())->toBe(1);
});

it('creates only the current month after a gap, copying hours from the latest earlier period', function () {
    BudgetPeriod::factory()->create([
        'project_id' => $this->retainer->id,
        'period_start' => '2026-11-01',
        'period_end' => '2026-11-30',
        'base_hours' => '55.00',
        'value_bhd' => null,
        'unused_hours_policy' => UnusedHoursPolicy::Expire,
    ]);
    $this->travelTo(Carbon::create(2027, 4, 1, 0, 5, 0, 'Asia/Bahrain'));

    $this->artisan('retainers:create-monthly-periods')->assertSuccessful();

    // No backfill for January to March (open question against R5.1), and April copies December's 40h, not November's 55h.
    expect($this->retainer->budgetPeriods()->orderBy('period_start')->pluck('period_start')->map->toDateString()->all())
        ->toBe(['2026-11-01', '2026-12-01', '2027-04-01'])
        ->and($this->retainer->budgetPeriods()->whereDate('period_start', '2027-04-01')->sole())
        ->base_hours->toBe('40.00')
        ->value_bhd->toBeNull();
});
