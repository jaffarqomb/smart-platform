<?php

use App\Actions\Projects\SaveProject;
use App\Enums\BudgetModel;
use App\Enums\UnusedHoursPolicy;
use App\Enums\UserRole;
use App\Models\BudgetPeriod;
use App\Models\Client;
use App\Models\Department;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
 * Each page is driven with the values its own form holds by default, not with values the test chose.
 */
beforeEach(function () {
    $this->travelTo(Carbon::create(2026, 12, 26, 10, 0, 0, 'Asia/Bahrain'));
    $this->management = User::factory()->withTwoFactor()->create(['role' => UserRole::Management]);
    $this->owner = User::factory()->create(['role' => UserRole::AccountManager]);
    $this->client = Client::factory()->create();
});

it('creates a fixed-fee project from the create page with its default form values', function () {
    Livewire::actingAs($this->owner)->test('pages::projects.create')
        ->set('form.client_id', (string) $this->client->id)
        ->set('form.name', 'Spring campaign')
        ->set('form.deadline', '2027-03-31')
        ->set('form.base_hours', '137.25')
        ->set('form.value_bhd', '7391.625')
        ->call('save')
        ->assertHasNoErrors();

    expect(Project::query()->sole()->budget_model)->toBe(BudgetModel::FixedFee);
});

it('creates a retainer from the create page with its default expire policy and blank cap and expiry', function () {
    Livewire::actingAs($this->owner)->test('pages::projects.create')
        ->set('form.client_id', (string) $this->client->id)
        ->set('form.name', 'Monthly social')
        ->set('form.budget_model', BudgetModel::Retainer->value)
        ->set('form.deadline', '2027-06-30')
        ->set('form.base_hours', '40.00')
        ->call('save')
        ->assertHasNoErrors();

    expect(Project::query()->sole()->budgetPeriods()->sole()->unused_hours_policy)->toBe(UnusedHoursPolicy::Expire);
});

it('creates a retainer rolling hours over with its cap and expiry from the create page', function () {
    Livewire::actingAs($this->owner)->test('pages::projects.create')
        ->set('form.client_id', (string) $this->client->id)
        ->set('form.name', 'Monthly social')
        ->set('form.budget_model', BudgetModel::Retainer->value)
        ->set('form.deadline', '2027-06-30')
        ->set('form.base_hours', '40.00')
        ->set('form.unused_hours_policy', UnusedHoursPolicy::RollOver->value)
        ->set('form.rollover_cap_hours', '6.00')
        ->set('form.rollover_expires_on', '2027-06-30')
        ->call('save')
        ->assertHasNoErrors();

    expect(Project::query()->sole()->budgetPeriods()->sole())
        ->unused_hours_policy->toBe(UnusedHoursPolicy::RollOver)
        ->rollover_cap_hours->toBe('6.00');
});

it('still refuses a contradictory policy sent directly to the action', function () {
    expect(fn () => app(SaveProject::class)->create([
        'client_id' => $this->client->id,
        'name' => 'Spring campaign',
        'budget_model' => BudgetModel::FixedFee->value,
        'deadline' => '2027-03-31',
        'base_hours' => '137.25',
        'value_bhd' => '7391.625',
        'unused_hours_policy' => 'expire',
    ], $this->owner))->toThrow(ValidationException::class);
});

it('saves the project details form with the values it loads, as an Account Manager and as Management', function (string $who) {
    $project = Project::factory()->create([
        'client_id' => $this->client->id,
        'account_manager_user_id' => $this->owner->id,
        'budget_model' => BudgetModel::FixedFee,
        'deadline' => '2027-03-31',
    ]);
    BudgetPeriod::factory()->create([
        'project_id' => $project->id,
        'period_start' => '2026-12-26',
        'period_end' => '2027-03-31',
        'base_hours' => '137.25',
        'value_bhd' => '7391.625',
        'unused_hours_policy' => null,
    ]);

    Livewire::actingAs($this->{$who})->test('pages::projects.show', ['project' => $project->id])
        ->call('saveProject')
        ->assertHasNoErrors();
})->with(['owner', 'management']);

it('saves a retainer period form with the values it loads, including a roll-over cap and expiry', function () {
    $project = Project::factory()->retainer()->create([
        'client_id' => $this->client->id,
        'account_manager_user_id' => $this->owner->id,
        'deadline' => '2027-06-30',
    ]);
    $period = BudgetPeriod::factory()->create([
        'project_id' => $project->id,
        'period_start' => '2026-12-01',
        'period_end' => '2026-12-31',
        'base_hours' => '40.00',
        'unused_hours_policy' => UnusedHoursPolicy::RollOver,
        'rollover_cap_hours' => '6.00',
        'rollover_expires_on' => '2027-06-30',
    ]);

    Livewire::actingAs($this->owner)->test('pages::projects.show', ['project' => $project->id])
        ->call('saveBudgetPeriod', $period->id)
        ->assertHasNoErrors();

    expect($period->fresh()->rollover_cap_hours)->toBe('6.00');
});

it('saves a fixed-fee period form with the values it loads', function () {
    $project = Project::factory()->create([
        'client_id' => $this->client->id,
        'account_manager_user_id' => $this->owner->id,
        'budget_model' => BudgetModel::FixedFee,
        'deadline' => '2027-03-31',
    ]);
    $period = BudgetPeriod::factory()->create([
        'project_id' => $project->id,
        'period_start' => '2026-12-26',
        'period_end' => '2027-03-31',
        'base_hours' => '137.25',
        'value_bhd' => '7391.625',
        'unused_hours_policy' => null,
    ]);

    Livewire::actingAs($this->owner)->test('pages::projects.show', ['project' => $project->id])
        ->call('saveBudgetPeriod', $period->id)
        ->assertHasNoErrors();
});

it('shows a message for a field the page does not render on the page itself', function () {
    $component = Livewire::actingAs($this->owner)->test('pages::projects.create')
        ->set('form.client_id', (string) $this->client->id)
        ->set('form.name', 'Spring campaign')
        ->set('form.deadline', '2027-03-31')
        ->set('form.base_hours', '137.25')
        ->set('form.value_bhd', '7391.625')
        ->set('form.account_manager_user_id', (string) User::factory()->create(['role' => UserRole::Creative, 'department_id' => Department::factory()->create()->id])->id)
        ->call('save');

    expect($component->html())->toContain('Only Management can choose or change the account manager.')
        ->and(Project::query()->count())->toBe(0);
});

it('keeps a period message on that period form only', function () {
    $project = Project::factory()->retainer()->create([
        'client_id' => $this->client->id,
        'account_manager_user_id' => $this->owner->id,
        'deadline' => '2027-06-30',
    ]);
    $november = BudgetPeriod::factory()->create(['project_id' => $project->id, 'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'base_hours' => '40.00']);
    $december = BudgetPeriod::factory()->create(['project_id' => $project->id, 'period_start' => '2026-12-01', 'period_end' => '2026-12-31', 'base_hours' => '40.00']);

    $component = Livewire::actingAs($this->owner)->test('pages::projects.show', ['project' => $project->id])
        ->set("periodForms.{$december->id}.base_hours", '1000')
        ->call('saveBudgetPeriod', $december->id);

    expect($component->errors()->has("periodForms.{$december->id}.base_hours"))->toBeTrue()
        ->and($component->errors()->has("periodForms.{$november->id}.base_hours"))->toBeFalse()
        ->and($component->html())->toContain('The base hours field must not be greater than 999.99.');
});

it('shows a budget model refusal on the project page, where the form does not render the field', function () {
    $project = Project::factory()->create([
        'client_id' => $this->client->id,
        'account_manager_user_id' => $this->owner->id,
        'budget_model' => BudgetModel::FixedFee,
        'deadline' => '2027-03-31',
    ]);

    $component = Livewire::actingAs($this->owner)->test('pages::projects.show', ['project' => $project->id])
        ->set('projectForm.budget_model', BudgetModel::Retainer->value)
        ->call('saveProject');

    expect($component->html())->toContain('The budget model cannot change after a project is created.');
});

it('says on the project page that rolled-over hours are not final while used hours are not tracked', function (UnusedHoursPolicy $policy, bool $shown) {
    $project = Project::factory()->retainer()->create(['client_id' => $this->client->id, 'account_manager_user_id' => $this->owner->id]);
    BudgetPeriod::factory()->create(['project_id' => $project->id, 'period_start' => '2026-12-01', 'period_end' => '2026-12-31', 'unused_hours_policy' => $policy]);

    $html = Livewire::actingAs($this->owner)->test('pages::projects.show', ['project' => $project->id])->html();

    expect(str_contains($html, 'Used hours are not tracked yet'))->toBe($shown);
})->with([
    'roll over' => [UnusedHoursPolicy::RollOver, true],
    'expire' => [UnusedHoursPolicy::Expire, false],
]);

it('answers a tampered create form with a validation error, not a server error', function (string $field, mixed $value) {
    Livewire::actingAs($this->owner)->test('pages::projects.create')
        ->set('form.client_id', (string) $this->client->id)
        ->set('form.name', 'Monthly social')
        ->set('form.budget_model', BudgetModel::Retainer->value)
        ->set('form.deadline', '2027-06-30')
        ->set('form.base_hours', '40.00')
        ->set("form.{$field}", $value)
        ->call('save')
        ->assertHasErrors([$field]);

    expect(Project::query()->count())->toBe(0);
})->with([
    'budget model as a list' => ['budget_model', ['retainer']],
    'policy as a list' => ['unused_hours_policy', ['roll_over']],
    'hours as a list' => ['base_hours', ['40.00']],
    'name as a list' => ['name', ['Monthly social']],
    'client as a list' => ['client_id', ['1']],
    'deadline as a list' => ['deadline', ['2027-06-30']],
]);

it('answers a tampered period form with a validation error, not a server error', function (mixed $form) {
    $project = Project::factory()->retainer()->create(['client_id' => $this->client->id, 'account_manager_user_id' => $this->owner->id]);
    $period = BudgetPeriod::factory()->create(['project_id' => $project->id, 'period_start' => '2026-12-01', 'period_end' => '2026-12-31', 'base_hours' => '40.00']);

    Livewire::actingAs($this->owner)->test('pages::projects.show', ['project' => $project->id])
        ->set("periodForms.{$period->id}", $form)
        ->call('saveBudgetPeriod', $period->id)
        ->assertHasErrors(['base_hours']);

    expect($period->fresh()->base_hours)->toBe('40.00');
})->with([
    'text instead of a form' => ['tampered'],
    'hours as a list' => [['base_hours' => ['40.00'], 'unused_hours_policy' => 'expire']],
]);

it('accepts hours with stray white space around them', function () {
    $project = Project::factory()->retainer()->create(['client_id' => $this->client->id, 'account_manager_user_id' => $this->owner->id]);
    $period = BudgetPeriod::factory()->create(['project_id' => $project->id, 'period_start' => '2026-12-01', 'period_end' => '2026-12-31', 'base_hours' => '40.00']);

    Livewire::actingAs($this->owner)->test('pages::projects.show', ['project' => $project->id])
        ->set("periodForms.{$period->id}.base_hours", "35\n")
        ->call('saveBudgetPeriod', $period->id)
        ->assertHasNoErrors();

    expect($period->fresh()->base_hours)->toBe('35.00');
});

it('links Management to the new client page when there are no clients', function () {
    $this->client->delete();

    Livewire::actingAs($this->management)->test('pages::projects.create')
        ->assertSee('No clients yet.')
        ->assertSee(route('filament.admin.resources.clients.create'))
        ->assertDontSee('Ask Management to add a client.');
});

it('tells an Account Manager to ask Management when there are no clients, without a link they cannot open', function () {
    $this->client->delete();

    Livewire::actingAs($this->owner)->test('pages::projects.create')
        ->assertSee('No clients yet.')
        ->assertSee('Ask Management to add a client.')
        ->assertDontSee(route('filament.admin.resources.clients.create'));
});

it('does not say there are no clients once one exists', function () {
    Livewire::actingAs($this->management)->test('pages::projects.create')
        ->assertOk()
        ->assertDontSee('No clients yet.');
});
