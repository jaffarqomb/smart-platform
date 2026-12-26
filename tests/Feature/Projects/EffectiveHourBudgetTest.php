<?php

use App\Actions\BudgetPeriods\BilledScopeHours;
use App\Actions\BudgetPeriods\EffectiveHourBudget;
use App\Actions\BudgetPeriods\UsedHours;
use App\Actions\InterimSettings\SaveInterimSettings;
use App\Enums\BudgetModel;
use App\Enums\InterimSettingKey;
use App\Enums\RetainerWarningBasis;
use App\Enums\UnusedHoursPolicy;
use App\Enums\UserRole;
use App\Models\BudgetPeriod;
use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->travelTo(Carbon::create(2027, 2, 10, 10, 0, 0, 'Asia/Bahrain'));
    $this->management = User::factory()->withTwoFactor()->create(['role' => UserRole::Management]);
    $this->retainer = Project::factory()->create([
        'client_id' => Client::factory()->create()->id,
        'account_manager_user_id' => User::factory()->create(['role' => UserRole::AccountManager])->id,
        'budget_model' => BudgetModel::Retainer,
    ]);

    // Used and billed hours come from later steps. These stubs supply the values for the calculation.
    $this->usedHours = new class extends UsedHours
    {
        /** @var array<int, string> */
        public array $values = [];

        public function forPeriod(BudgetPeriod $period): string
        {
            return $this->values[$period->id] ?? '0.00';
        }
    };
    $this->billedHours = new class extends BilledScopeHours
    {
        /** @var array<int, string> */
        public array $values = [];

        public function forPeriod(BudgetPeriod $period): string
        {
            return $this->values[$period->id] ?? '0.00';
        }
    };
    app()->instance(UsedHours::class, $this->usedHours);
    app()->instance(BilledScopeHours::class, $this->billedHours);

    $this->budget = fn (): EffectiveHourBudget => app(EffectiveHourBudget::class);
});

/**
 * @param  array<string, mixed>  $attributes
 */
function periodFor(Project $project, string $start, array $attributes = []): BudgetPeriod
{
    $month = Carbon::parse($start, 'Asia/Bahrain');

    return BudgetPeriod::factory()->create(array_merge([
        'project_id' => $project->id,
        'period_start' => $month->startOfMonth()->toDateString(),
        'period_end' => $month->endOfMonth()->toDateString(),
        'base_hours' => '40.00',
        'value_bhd' => null,
        'unused_hours_policy' => UnusedHoursPolicy::Expire,
        'rollover_cap_hours' => null,
        'rollover_expires_on' => null,
    ], $attributes));
}

it('computes the effective hour budget as base plus rolled-over plus billed scope change hours', function () {
    $january = periodFor($this->retainer, '2027-01-01', ['base_hours' => '10.00', 'unused_hours_policy' => UnusedHoursPolicy::RollOver]);
    $february = periodFor($this->retainer, '2027-02-01', ['base_hours' => '40.00']);
    $this->billedHours->values[$february->id] = '10.00';

    // 10h of January is unused and rolls into February: 40 + 10 + 10 = 60.
    expect(($this->budget)()->forPeriod($february))->toBe('60.00')
        ->and(($this->budget)()->forPeriod($january))->toBe('10.00');
});

it('leaves rolled-over hours out of the warning basis when it is month_only', function () {
    $january = periodFor($this->retainer, '2027-01-01', ['base_hours' => '10.00', 'unused_hours_policy' => UnusedHoursPolicy::RollOver]);
    $february = periodFor($this->retainer, '2027-02-01', ['base_hours' => '40.00']);
    $this->billedHours->values[$february->id] = '10.00';
    app(SaveInterimSettings::class)->save([
        InterimSettingKey::OvertimeEligibleRoles->value => ['creative'],
        InterimSettingKey::CountRejectedOvertimeTowardBudget->value => true,
        InterimSettingKey::RetainerWarningBasis->value => RetainerWarningBasis::MonthOnly->value,
    ], $this->management);

    expect(($this->budget)()->forPeriod($february))->toBe('60.00')
        ->and(($this->budget)()->warningBasisHours($february))->toBe('50.00');
});

it('uses the total with roll-over as the warning basis by default', function () {
    $january = periodFor($this->retainer, '2027-01-01', ['base_hours' => '10.00', 'unused_hours_policy' => UnusedHoursPolicy::RollOver]);
    $february = periodFor($this->retainer, '2027-02-01', ['base_hours' => '40.00']);

    expect(($this->budget)()->warningBasisHours($february))->toBe('50.00');
});

it('applies a roll-over cap to the hours passed on', function () {
    periodFor($this->retainer, '2027-01-01', [
        'base_hours' => '40.00',
        'unused_hours_policy' => UnusedHoursPolicy::RollOver,
        'rollover_cap_hours' => '6.00',
    ]);
    $february = periodFor($this->retainer, '2027-02-01', ['base_hours' => '40.00']);

    expect(($this->budget)()->forPeriod($february))->toBe('46.00');
});

it('passes nothing on when unused hours expire at month-end by default', function () {
    periodFor($this->retainer, '2027-01-01', ['base_hours' => '40.00']);
    $february = periodFor($this->retainer, '2027-02-01', ['base_hours' => '40.00']);

    expect(($this->budget)()->forPeriod($february))->toBe('40.00');
});

it('passes roll-over on when its expiry is the first day of the receiving month', function () {
    periodFor($this->retainer, '2027-01-01', [
        'base_hours' => '10.00',
        'unused_hours_policy' => UnusedHoursPolicy::RollOver,
        'rollover_expires_on' => '2027-02-01',
    ]);
    $february = periodFor($this->retainer, '2027-02-01', ['base_hours' => '40.00']);

    expect(($this->budget)()->forPeriod($february))->toBe('50.00');
});

it('drops roll-over when its expiry is before the receiving month', function () {
    periodFor($this->retainer, '2027-01-01', [
        'base_hours' => '10.00',
        'unused_hours_policy' => UnusedHoursPolicy::RollOver,
        'rollover_expires_on' => '2027-01-31',
    ]);
    $february = periodFor($this->retainer, '2027-02-01', ['base_hours' => '40.00']);

    expect(($this->budget)()->forPeriod($february))->toBe('40.00');
});

it('never passes on negative unused hours', function () {
    $january = periodFor($this->retainer, '2027-01-01', ['base_hours' => '10.00', 'unused_hours_policy' => UnusedHoursPolicy::RollOver]);
    $this->usedHours->values[$january->id] = '15.00';
    $february = periodFor($this->retainer, '2027-02-01', ['base_hours' => '40.00']);

    expect(($this->budget)()->forPeriod($february))->toBe('40.00');
});

it('carries no roll-over into a fixed-fee period', function () {
    $fixedFee = Project::factory()->create([
        'client_id' => Client::factory()->create()->id,
        'account_manager_user_id' => $this->retainer->account_manager_user_id,
        'budget_model' => BudgetModel::FixedFee,
    ]);
    periodFor($fixedFee, '2027-01-01', ['base_hours' => '10.00', 'unused_hours_policy' => null]);
    $period = periodFor($fixedFee, '2027-02-01', ['base_hours' => '40.00', 'unused_hours_policy' => null]);

    expect(($this->budget)()->forPeriod($period))->toBe('40.00');
});

it('passes nothing on when the roll-over cap is zero', function () {
    periodFor($this->retainer, '2027-01-01', [
        'base_hours' => '40.00',
        'unused_hours_policy' => UnusedHoursPolicy::RollOver,
        'rollover_cap_hours' => '0.00',
    ]);
    $february = periodFor($this->retainer, '2027-02-01', ['base_hours' => '40.00']);

    expect(($this->budget)()->forPeriod($february))->toBe('40.00');
});

it('chains unused hours through three months, each month using its own logged hours', function () {
    $january = periodFor($this->retainer, '2027-01-01', ['base_hours' => '40.00', 'unused_hours_policy' => UnusedHoursPolicy::RollOver]);
    $february = periodFor($this->retainer, '2027-02-01', ['base_hours' => '40.00', 'unused_hours_policy' => UnusedHoursPolicy::RollOver]);
    $march = periodFor($this->retainer, '2027-03-01', ['base_hours' => '40.00']);
    $this->usedHours->values[$february->id] = '20.00';

    // January's 40h unused pass on: February is 80h, 20h used leaves 60h, which pass on to March: 100h.
    expect(($this->budget)()->forPeriod($january))->toBe('40.00')
        ->and(($this->budget)()->forPeriod($february))->toBe('80.00')
        ->and(($this->budget)()->forPeriod($march))->toBe('100.00');
});

it('passes roll-over on when its expiry falls later in the receiving month', function () {
    periodFor($this->retainer, '2027-01-01', [
        'base_hours' => '10.00',
        'unused_hours_policy' => UnusedHoursPolicy::RollOver,
        'rollover_expires_on' => '2027-02-15',
    ]);
    $february = periodFor($this->retainer, '2027-02-01', ['base_hours' => '40.00']);

    expect(($this->budget)()->forPeriod($february))->toBe('50.00');
});

it('expires unused hours when the retainer missed a month in between', function () {
    periodFor($this->retainer, '2026-12-01', ['base_hours' => '40.00', 'unused_hours_policy' => UnusedHoursPolicy::RollOver]);
    $april = periodFor($this->retainer, '2027-04-01', ['base_hours' => '40.00', 'unused_hours_policy' => UnusedHoursPolicy::RollOver]);
    $may = periodFor($this->retainer, '2027-05-01', ['base_hours' => '40.00']);

    // December's hours do not reach April. April's own hours still roll into May.
    expect(($this->budget)()->forPeriod($april))->toBe('40.00')
        ->and(($this->budget)()->forPeriod($may))->toBe('80.00');
});

it('passes unused hours on from December to January', function () {
    periodFor($this->retainer, '2026-12-01', ['base_hours' => '10.00', 'unused_hours_policy' => UnusedHoursPolicy::RollOver]);
    $january = periodFor($this->retainer, '2027-01-01', ['base_hours' => '40.00']);

    expect(($this->budget)()->forPeriod($january))->toBe('50.00');
});
