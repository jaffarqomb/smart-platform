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
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->travelTo(Carbon::create(2026, 12, 26, 10, 0, 0, 'Asia/Bahrain'));
    $this->management = User::factory()->withTwoFactor()->create(['role' => UserRole::Management]);
    $this->owner = User::factory()->create(['role' => UserRole::AccountManager]);
    $this->otherAccountManager = User::factory()->create(['role' => UserRole::AccountManager]);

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
        'value_bhd' => null,
        'unused_hours_policy' => UnusedHoursPolicy::Expire,
    ]);

    $this->input = fn (array $overrides = []): array => array_merge([
        'base_hours' => '40.00',
        'value_bhd' => null,
        'unused_hours_policy' => UnusedHoursPolicy::Expire->value,
        'rollover_cap_hours' => null,
        'rollover_expires_on' => null,
    ], $overrides);
});

it('stores period dates as calendar dates', function () {
    expect(DB::table('budget_periods')->where('id', $this->december->id)->value('period_start'))->toBe('2026-12-01');
});

it('saves a retainer month BHD value next to its hours without deriving one from the other', function () {
    app(SaveBudgetPeriod::class)->update($this->december, ($this->input)([
        'base_hours' => '12.50',
        'value_bhd' => '1500.250',
    ]), $this->owner);

    expect($this->december->fresh())
        ->base_hours->toBe('12.50')
        ->value_bhd->toBe('1500.250');
});

it('lets the owning Account Manager and Management update a period, and no other user', function (string $who, bool $allowed) {
    $actor = match ($who) {
        'owner' => $this->owner,
        'management' => $this->management,
        'other account manager' => $this->otherAccountManager,
    };
    $action = fn () => app(SaveBudgetPeriod::class)->update($this->december, ($this->input)(['base_hours' => '44.00']), $actor);

    if ($allowed) {
        $action();
        expect($this->december->fresh()->base_hours)->toBe('44.00');
    } else {
        expect($action)->toThrow(AuthorizationException::class)
            ->and($this->december->fresh()->base_hours)->toBe('40.00');
    }
})->with([
    'owner' => ['owner', true],
    'management' => ['management', true],
    'other account manager' => ['other account manager', false],
]);

it('refuses a second period for the same project and start date', function () {
    expect(fn () => BudgetPeriod::factory()->create([
        'project_id' => $this->retainer->id,
        'period_start' => '2026-12-01',
        'period_end' => '2026-12-31',
    ]))->toThrow(QueryException::class);
});

it('refuses hours with more than two decimal places and BHD with more than three', function (array $overrides) {
    expect(fn () => app(SaveBudgetPeriod::class)->update($this->december, ($this->input)($overrides), $this->owner))
        ->toThrow(ValidationException::class);
})->with([
    'hours' => [['base_hours' => '40.001']],
    'BHD' => [['value_bhd' => '1.0001']],
    'negative hours' => [['base_hours' => '-1.00']],
    'unknown policy' => [['unused_hours_policy' => 'bank']],
]);

it('refuses a cap or expiry while the unused hours expire', function () {
    expect(fn () => app(SaveBudgetPeriod::class)->update($this->december, ($this->input)([
        'rollover_cap_hours' => '5.00',
    ]), $this->owner))->toThrow(ValidationException::class);
});

it('refuses a fixed-fee period without a BHD value', function () {
    $fixedFee = Project::factory()->create([
        'client_id' => Client::factory()->create()->id,
        'account_manager_user_id' => $this->owner->id,
        'budget_model' => BudgetModel::FixedFee,
    ]);
    $period = BudgetPeriod::factory()->create([
        'project_id' => $fixedFee->id,
        'period_start' => '2026-12-26',
        'period_end' => '2027-03-31',
        'unused_hours_policy' => null,
        'value_bhd' => '100.000',
    ]);

    expect(fn () => app(SaveBudgetPeriod::class)->update($period, ($this->input)([
        'value_bhd' => null,
        'unused_hours_policy' => null,
    ]), $this->owner))->toThrow(ValidationException::class);
});

it('writes one audit record per changed period and none when the period is saved unchanged', function () {
    app(SaveBudgetPeriod::class)->update($this->december, ($this->input)(), $this->owner);
    expect(AuditEvent::query()->count())->toBe(0);

    app(SaveBudgetPeriod::class)->update($this->december, ($this->input)(['value_bhd' => '900.000']), $this->owner);

    $event = AuditEvent::query()->where('event_type', 'budget_period_updated')->sole();

    expect($event->subject_id)->toBe($this->december->id)
        ->and($event->details['changes'])->toBe(['value_bhd' => ['from' => null, 'to' => '900.000']]);
});

it('keeps the stored values when the period was opened before another save', function () {
    $openedEarlier = BudgetPeriod::query()->findOrFail($this->december->id);
    app(SaveBudgetPeriod::class)->update($this->december, ($this->input)(['base_hours' => '60.00']), $this->management);

    app(SaveBudgetPeriod::class)->update($openedEarlier, ($this->input)(['base_hours' => '60.00', 'value_bhd' => '50.000']), $this->owner);

    expect(AuditEvent::query()->where('event_type', 'budget_period_updated')->latest('id')->first()->details['changes'])
        ->toBe(['value_bhd' => ['from' => null, 'to' => '50.000']]);
});
