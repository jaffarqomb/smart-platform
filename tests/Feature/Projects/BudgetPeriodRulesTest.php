<?php

use App\Actions\BudgetPeriods\SaveBudgetPeriod;
use App\Enums\BudgetModel;
use App\Enums\UnusedHoursPolicy;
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
    $this->owner = User::factory()->create(['role' => UserRole::AccountManager]);
    $this->retainer = Project::factory()->create([
        'client_id' => Client::factory()->create()->id,
        'account_manager_user_id' => $this->owner->id,
        'budget_model' => BudgetModel::Retainer,
    ]);
    $this->december = BudgetPeriod::factory()->create([
        'project_id' => $this->retainer->id,
        'period_start' => '2026-12-01',
        'period_end' => '2026-12-31',
        'base_hours' => '40.00',
        'value_bhd' => '880.000',
        'unused_hours_policy' => UnusedHoursPolicy::Expire,
    ]);
});

/*
 * Each refused input leaves the stored period and the audit log exactly as they were.
 */
it('refuses an out-of-range period input, saves nothing and writes no audit record', function (array $overrides) {
    $input = array_merge([
        'base_hours' => '40.00',
        'value_bhd' => '880.000',
        'unused_hours_policy' => UnusedHoursPolicy::RollOver->value,
        'rollover_cap_hours' => null,
        'rollover_expires_on' => null,
    ], $overrides);

    expect(fn () => app(SaveBudgetPeriod::class)->update($this->december, $input, $this->owner))
        ->toThrow(ValidationException::class);

    expect($this->december->fresh())
        ->base_hours->toBe('40.00')
        ->value_bhd->toBe('880.000')
        ->unused_hours_policy->toBe(UnusedHoursPolicy::Expire)
        ->and(AuditEvent::query()->count())->toBe(0);
})->with([
    'negative roll-over cap' => [['rollover_cap_hours' => '-1.00']],
    'roll-over cap with three decimals' => [['rollover_cap_hours' => '5.001']],
    'roll-over cap above the maximum' => [['rollover_cap_hours' => '1000.00']],
    'roll-over expiry that is not a date' => [['rollover_expires_on' => 'not-a-date']],
    'base hours above the maximum' => [['base_hours' => '1000.00']],
    'negative BHD value' => [['value_bhd' => '-1.000']],
    'BHD value above the maximum' => [['value_bhd' => '1000000000.000']],
]);
