<?php

use App\Enums\BudgetModel;
use App\Enums\ProjectStatus;
use App\Enums\UnusedHoursPolicy;
use App\Enums\UserRole;
use App\Models\AuditEvent;
use App\Models\BudgetPeriod;
use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->travelTo(Carbon::create(2026, 12, 15, 10, 0, 0, 'Asia/Bahrain'));
    $this->management = User::factory()->withTwoFactor()->create(['role' => UserRole::Management]);
    $this->owner = User::factory()->create(['role' => UserRole::AccountManager]);
    $this->client = Client::factory()->create();
});

/**
 * An active retainer with its December period, as project creation makes it.
 */
function activeRetainer(User $owner, Client $client, string $name = 'Retainer'): Project
{
    $project = Project::factory()->create([
        'client_id' => $client->id,
        'account_manager_user_id' => $owner->id,
        'budget_model' => BudgetModel::Retainer,
        'name' => $name,
    ]);
    BudgetPeriod::factory()->create([
        'project_id' => $project->id,
        'period_start' => '2026-12-01',
        'period_end' => '2026-12-31',
        'base_hours' => '40.00',
        'value_bhd' => '880.000',
        'unused_hours_policy' => UnusedHoursPolicy::Expire,
    ]);

    return $project;
}

it('creates one budget period per calendar month for a retainer', function () {
    $retainer = activeRetainer($this->owner, $this->client);

    foreach (['2027-01-01', '2027-02-01', '2027-03-01'] as $day) {
        $this->travelTo(Carbon::parse($day, 'Asia/Bahrain')->setTime(0, 5));
        $this->artisan('retainers:create-monthly-periods')->assertSuccessful();
    }

    expect($retainer->budgetPeriods()->orderBy('period_start')->pluck('period_start')->map->toDateString()->all())
        ->toBe(['2026-12-01', '2027-01-01', '2027-02-01', '2027-03-01']);
});

it('creates the next retainer month once, copying hours but not the BHD value', function () {
    $retainer = activeRetainer($this->owner, $this->client);
    $this->travelTo(Carbon::create(2027, 1, 1, 0, 5, 0, 'Asia/Bahrain'));

    $this->artisan('retainers:create-monthly-periods')->assertSuccessful();
    $this->artisan('retainers:create-monthly-periods')->assertSuccessful();

    $january = $retainer->budgetPeriods()->whereDate('period_start', '2027-01-01')->get();

    expect($january)->toHaveCount(1)
        ->and($january->first()->base_hours)->toBe('40.00')
        ->and($january->first()->value_bhd)->toBeNull()
        ->and($january->first()->unused_hours_policy)->toBe(UnusedHoursPolicy::Expire)
        ->and(AuditEvent::query()->where('event_type', 'budget_period_created')->count())->toBe(1);
});

it('copies the roll-over settings from the latest earlier period', function () {
    $retainer = activeRetainer($this->owner, $this->client);
    $retainer->budgetPeriods()->sole()->forceFill([
        'unused_hours_policy' => UnusedHoursPolicy::RollOver,
        'rollover_cap_hours' => '8.00',
        'rollover_expires_on' => '2027-06-30',
    ])->save();
    $this->travelTo(Carbon::create(2027, 1, 1, 0, 5, 0, 'Asia/Bahrain'));

    $this->artisan('retainers:create-monthly-periods')->assertSuccessful();

    expect($retainer->budgetPeriods()->whereDate('period_start', '2027-01-01')->sole())
        ->unused_hours_policy->toBe(UnusedHoursPolicy::RollOver)
        ->rollover_cap_hours->toBe('8.00')
        ->rollover_expires_on->toDateString()->toBe('2027-06-30');
});

it('creates periods only for active retainers', function () {
    $completed = activeRetainer($this->owner, $this->client, 'Completed');
    $completed->forceFill(['status' => ProjectStatus::Complete, 'completed_at' => now()])->save();
    $fixedFee = Project::factory()->create([
        'client_id' => $this->client->id,
        'account_manager_user_id' => $this->owner->id,
        'budget_model' => BudgetModel::FixedFee,
    ]);
    BudgetPeriod::factory()->create(['project_id' => $fixedFee->id, 'period_start' => '2026-12-01', 'period_end' => '2027-03-31', 'value_bhd' => '10.000', 'unused_hours_policy' => null]);
    $this->travelTo(Carbon::create(2027, 1, 1, 0, 5, 0, 'Asia/Bahrain'));

    $this->artisan('retainers:create-monthly-periods')->assertSuccessful();

    expect($completed->budgetPeriods()->count())->toBe(1)
        ->and($fixedFee->budgetPeriods()->count())->toBe(1);
});

it('starts the month on 1 January in Bahrain time when UTC is still 31 December', function () {
    $retainer = activeRetainer($this->owner, $this->client);
    $this->travelTo(Carbon::parse('2026-12-31 21:30:00', 'UTC'));

    $this->artisan('retainers:create-monthly-periods')->assertSuccessful();

    expect($retainer->budgetPeriods()->whereDate('period_start', '2027-01-01')->count())->toBe(1);
});

it('creates nothing on 31 December in Bahrain time', function () {
    $retainer = activeRetainer($this->owner, $this->client);
    $this->travelTo(Carbon::create(2026, 12, 31, 23, 30, 0, 'Asia/Bahrain'));

    $this->artisan('retainers:create-monthly-periods')->assertSuccessful();

    expect($retainer->budgetPeriods()->count())->toBe(1);
});

it('creates the period once when another run inserts it between its check and its insert', function () {
    $retainer = activeRetainer($this->owner, $this->client);
    $this->travelTo(Carbon::create(2027, 1, 1, 0, 5, 0, 'Asia/Bahrain'));

    $raced = false;
    BudgetPeriod::creating(function (BudgetPeriod $period) use (&$raced): void {
        if ($raced) {
            return;
        }
        $raced = true;
        DB::table('budget_periods')->insert([
            'project_id' => $period->project_id,
            'period_start' => '2027-01-01',
            'period_end' => '2027-01-31',
            'base_hours' => '40.00',
            'unused_hours_policy' => 'expire',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    });

    $this->artisan('retainers:create-monthly-periods')->assertSuccessful();
    BudgetPeriod::flushEventListeners();

    expect($retainer->budgetPeriods()->whereDate('period_start', '2027-01-01')->count())->toBe(1);
});

it('keeps working on the other projects when one fails and exits with failure', function () {
    // A retainer with no earlier period cannot copy hours from one: its month fails.
    $broken = Project::factory()->create([
        'client_id' => $this->client->id,
        'account_manager_user_id' => $this->owner->id,
        'budget_model' => BudgetModel::Retainer,
        'name' => 'Broken',
    ]);
    $healthy = activeRetainer($this->owner, $this->client, 'Healthy');
    $this->travelTo(Carbon::create(2027, 1, 1, 0, 5, 0, 'Asia/Bahrain'));

    $this->artisan('retainers:create-monthly-periods')->assertFailed();

    expect($broken->budgetPeriods()->count())->toBe(0)
        ->and($healthy->budgetPeriods()->whereDate('period_start', '2027-01-01')->count())->toBe(1);
});

it('writes the audit record of a scheduled period with no actor', function () {
    activeRetainer($this->owner, $this->client);
    $this->travelTo(Carbon::create(2027, 1, 1, 0, 5, 0, 'Asia/Bahrain'));

    $this->artisan('retainers:create-monthly-periods')->assertSuccessful();

    $event = AuditEvent::query()->where('event_type', 'budget_period_created')->sole();

    expect($event->actor_user_id)->toBeNull()
        ->and($event->details)->toMatchArray(['period_start' => '2027-01-01']);
});

it('is scheduled once a day', function () {
    $events = collect(app(Schedule::class)->events())
        ->filter(fn ($event): bool => str_contains($event->command ?? '', 'retainers:create-monthly-periods'));

    expect($events)->toHaveCount(1)
        ->and($events->first()->expression)->toBe('5 0 * * *');
});
