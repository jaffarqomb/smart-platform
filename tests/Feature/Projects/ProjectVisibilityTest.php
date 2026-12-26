<?php

use App\Actions\Projects\SaveProject;
use App\Enums\BudgetModel;
use App\Enums\UserRole;
use App\Models\BudgetPeriod;
use App\Models\Client;
use App\Models\Department;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

/*
 * Distinctive figures, so a leak is found whatever the formatting: BHD 7391.625 and base hours 137.25.
 */
beforeEach(function () {
    $this->travelTo(Carbon::create(2026, 12, 26, 10, 0, 0, 'Asia/Bahrain'));
    $this->management = User::factory()->withTwoFactor()->create(['role' => UserRole::Management]);
    $this->owner = User::factory()->create(['role' => UserRole::AccountManager]);
    $this->otherAccountManager = User::factory()->create(['role' => UserRole::AccountManager]);
    $this->finance = User::factory()->create(['role' => UserRole::FinanceHr]);
    $this->creative = User::factory()->create(['role' => UserRole::Creative, 'department_id' => Department::factory()->create()->id]);
    $this->teamLead = User::factory()->create(['role' => UserRole::TeamLead, 'department_id' => Department::factory()->create()->id]);
    $this->freelancer = User::factory()->create(['role' => UserRole::Freelancer]);

    $this->project = app(SaveProject::class)->create([
        'client_id' => Client::factory()->create()->id,
        'name' => 'Spring campaign',
        'budget_model' => BudgetModel::FixedFee->value,
        'deadline' => '2027-03-31',
        'base_hours' => '137.25',
        'value_bhd' => '7391.625',
        'account_manager_user_id' => $this->owner->id,
    ], $this->owner);
});

it('hides a BHD value from a Creative', function () {
    $response = $this->actingAs($this->creative)->get(route('projects.show', $this->project));

    $response->assertForbidden();
    expect($response->getContent())->not->toContain('7391');
});

it('hides a BHD value from a Team Lead and a Freelancer', function (string $who) {
    $response = $this->actingAs($this->{$who})->get(route('projects.show', $this->project));

    $response->assertForbidden();
    expect($response->getContent())->not->toContain('7391');
})->with(['teamLead', 'freelancer']);

it('hides a BHD value from an Account Manager on another Account Manager project', function () {
    $response = $this->actingAs($this->otherAccountManager)->get(route('projects.show', $this->project));

    $response->assertOk();
    // Account Managers see every project's hours (R17.2); only the BHD value is withheld.
    expect($response->getContent())
        ->not->toContain('7391')
        ->and($response->getContent())->toContain('137.25')
        ->and($response->getContent())->toContain('Spring campaign');
});

it('hides a BHD value from the other Account Manager in the project list', function () {
    $response = $this->actingAs($this->otherAccountManager)->get(route('projects.index'));

    $response->assertOk();
    expect($response->getContent())->toContain('Spring campaign')->not->toContain('7391');
});

it('shows the BHD value and the hours to Management and to the owning Account Manager', function (string $who) {
    $response = $this->actingAs($this->{$who})->get(route('projects.show', $this->project));

    $response->assertOk();
    expect($response->getContent())->toContain('7391.625')->toContain('137.25');
})->with(['management', 'owner']);

it('shows Finance/HR the BHD value and no hour budget', function () {
    $response = $this->actingAs($this->finance)->get(route('projects.show', $this->project));

    $response->assertOk();
    expect($response->getContent())
        ->toContain('7391.625')
        ->not->toContain('137.25');
});

it('keeps the forbidden figures out of the Livewire snapshot for an Account Manager on another project', function () {
    $response = $this->actingAs($this->otherAccountManager)->get(route('projects.show', $this->project));
    $response->assertOk();

    $component = Livewire::actingAs($this->otherAccountManager)
        ->test('pages::projects.show', ['project' => $this->project->id]);

    expect($response->getContent())->not->toContain('7391')
        ->and(json_encode([$component->get('projectForm'), $component->get('periodForms')]))->not->toContain('7391')
        ->and(json_encode([$component->get('projectForm'), $component->get('periodForms')]))->not->toContain('137.25');
});

it('shows the forbidden figures in the snapshot only to a role that may see them', function () {
    $response = $this->actingAs($this->owner)->get(route('projects.show', $this->project));

    expect($response->getContent())->toContain('7391.625');
});

it('refuses every direct Livewire call on the project page by a role that may not edit', function (string $who, int $status) {
    $actor = $this->{$who};
    $component = Livewire::actingAs($actor)->test('pages::projects.show', ['project' => $this->project->id]);

    $component->set('projectForm', [
        'name' => 'Renamed',
        'client_id' => (string) $this->project->client_id,
        'budget_model' => 'fixed_fee',
        'deadline' => '2027-03-31',
        'status' => 'active',
        'account_manager_user_id' => (string) $this->owner->id,
    ]);

    $component->call('saveProject')->assertStatus($status);

    expect($this->project->fresh()->name)->toBe('Spring campaign');
})->with([
    'other account manager (sees the project)' => ['otherAccountManager', 403],
    'finance (sees the project)' => ['finance', 403],
]);
// Creative, Team Lead and Freelancer are not listed: without a task on the project they cannot open the page, so no save can be
// sent. ProjectPagesTest "refuses a project and a period save by a former Account Manager who holds another role" proves the save is refused for them.

it('refuses a direct budget period save by a role that may not edit the project', function (string $who, int $status) {
    $period = BudgetPeriod::query()->where('project_id', $this->project->id)->sole();
    $component = Livewire::actingAs($this->{$who})->test('pages::projects.show', ['project' => $this->project->id]);

    $component->set("periodForms.{$period->id}", [
        'base_hours' => '1.00',
        'value_bhd' => '1.000',
        'unused_hours_policy' => null,
        'rollover_cap_hours' => null,
        'rollover_expires_on' => null,
    ]);

    $component->call('saveBudgetPeriod', $period->id)->assertStatus($status);

    expect($period->fresh()->base_hours)->toBe('137.25');
})->with([
    'other account manager (sees the project)' => ['otherAccountManager', 403],
    'finance (sees the project)' => ['finance', 403],
]);
// Creative and Freelancer are not listed: without a task on the project they cannot open the page. ProjectPagesTest proves the save is refused for them.

it('refuses a period id that belongs to another project', function () {
    $other = app(SaveProject::class)->create([
        'client_id' => Client::factory()->create()->id,
        'name' => 'Other',
        'budget_model' => BudgetModel::FixedFee->value,
        'deadline' => '2027-03-31',
        'base_hours' => '10.00',
        'value_bhd' => '5.000',
    ], $this->owner);
    $foreignPeriod = BudgetPeriod::query()->where('project_id', $other->id)->sole();

    $component = Livewire::actingAs($this->owner)->test('pages::projects.show', ['project' => $this->project->id]);

    $component->set("periodForms.{$foreignPeriod->id}", [
        'base_hours' => '1.00',
        'value_bhd' => '1.000',
        'unused_hours_policy' => null,
        'rollover_cap_hours' => null,
        'rollover_expires_on' => null,
    ]);

    $component->call('saveBudgetPeriod', $foreignPeriod->id)->assertStatus(404);
});

it('refuses the create page to every role except Management and Account Managers', function (string $who) {
    $this->actingAs($this->{$who})->get(route('projects.create'))->assertForbidden();
})->with(['creative', 'teamLead', 'freelancer', 'finance']);

it('opens the create page to Management and to Account Managers', function (string $who) {
    $this->actingAs($this->{$who})->get(route('projects.create'))->assertOk();
})->with(['management', 'owner']);

it('shows the projects link in the sidebar only to roles that may list projects', function (string $who, bool $shown) {
    $response = $this->actingAs($this->{$who})->get(route('dashboard'));

    $response->assertOk();
    if ($shown) {
        expect($response->getContent())->toContain(route('projects.index'));
    } else {
        expect($response->getContent())->not->toContain(route('projects.index'));
    }
})->with([
    'management' => ['management', true],
    'account manager' => ['owner', true],
    'finance' => ['finance', true],
    // Step 4: these roles open the list and see only the projects their tasks reach (section 4.2).
    'creative' => ['creative', true],
    'team lead' => ['teamLead', true],
    'freelancer' => ['freelancer', true],
]);

it('sends a guest to sign in for every project route', function () {
    foreach ([route('projects.index'), route('projects.create'), route('projects.show', $this->project)] as $url) {
        $this->get($url)->assertRedirect(route('login'));
    }
});

it('sends a Management user without two-factor to set it up on a project route', function () {
    $unsecured = User::factory()->create(['role' => UserRole::Management]);

    $this->actingAs($unsecured)->get(route('projects.index'))->assertRedirect(route('security.edit'));
});
