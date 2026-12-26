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
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

/*
 * The project pages rendered as the user sees them. Distinctive figures (BHD 7391.625, hours 137.25) make a leak easy to spot.
 */
beforeEach(function () {
    $this->travelTo(Carbon::create(2026, 12, 26, 10, 0, 0, 'Asia/Bahrain'));
    $this->management = User::factory()->withTwoFactor()->create(['role' => UserRole::Management]);
    $this->owner = User::factory()->create(['role' => UserRole::AccountManager]);
    $this->otherAccountManager = User::factory()->create(['role' => UserRole::AccountManager]);
    $this->finance = User::factory()->create(['role' => UserRole::FinanceHr]);
    $this->client = Client::factory()->create();

    $this->fixedFeeProject = fn (User $owner, string $name, string $bhd, string $periodStart = '2026-03-01', string $periodEnd = '2026-06-30'): Project => tap(
        Project::factory()->create([
            'client_id' => $this->client->id,
            'account_manager_user_id' => $owner->id,
            'name' => $name,
            'budget_model' => BudgetModel::FixedFee,
            'deadline' => '2026-06-30',
        ]),
        fn (Project $project) => BudgetPeriod::factory()->create([
            'project_id' => $project->id,
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'base_hours' => '137.25',
            'value_bhd' => $bhd,
            'unused_hours_policy' => null,
        ]),
    );

    $this->retainerProject = fn (User $owner, string $name): Project => tap(
        Project::factory()->create([
            'client_id' => $this->client->id,
            'account_manager_user_id' => $owner->id,
            'name' => $name,
            'budget_model' => BudgetModel::Retainer,
            'deadline' => '2027-06-30',
        ]),
        function (Project $project) {
            BudgetPeriod::factory()->create([
                'project_id' => $project->id,
                'period_start' => '2026-11-01',
                'period_end' => '2026-11-30',
                'base_hours' => '40.00',
                'value_bhd' => '500.000',
                'unused_hours_policy' => UnusedHoursPolicy::Expire,
            ]);
            BudgetPeriod::factory()->create([
                'project_id' => $project->id,
                'period_start' => '2026-12-01',
                'period_end' => '2026-12-31',
                'base_hours' => '40.00',
                'value_bhd' => '880.000',
                'unused_hours_policy' => UnusedHoursPolicy::Expire,
            ]);
        },
    );
});

/*
 * Project list (S8): the model label, the BHD column and the query count.
 */

it('labels a retainer as a monthly retainer on the project list', function () {
    ($this->retainerProject)($this->owner, 'Monthly social');

    $response = $this->actingAs($this->management)->get(route('projects.index'));

    $response->assertOk();
    expect($response->getContent())->toContain('Monthly retainer')->not->toContain('Fixed fee');
});

it('labels a fixed-fee project as a fixed fee on the project list', function () {
    ($this->fixedFeeProject)($this->owner, 'Spring campaign', '7391.625');

    $response = $this->actingAs($this->management)->get(route('projects.index'));

    $response->assertOk();
    expect($response->getContent())->toContain('Fixed fee')->not->toContain('Monthly retainer');
});

it('shows a fixed-fee BHD value on the project list after its deadline has passed', function () {
    ($this->fixedFeeProject)($this->owner, 'Spring campaign', '7391.625');

    $response = $this->actingAs($this->management)->get(route('projects.index'));

    $response->assertOk();
    expect($response->getContent())->toContain('7391.625')->not->toContain('Not entered');
});

it('labels the BHD column without "this month" when every listed project is fixed-fee', function () {
    ($this->fixedFeeProject)($this->owner, 'Spring campaign', '7391.625');

    $response = $this->actingAs($this->management)->get(route('projects.index'));

    $response->assertOk();
    expect($response->getContent())->toContain('BHD')->not->toContain('this month');
});

it('shows a retainer BHD value for the current month and not the value of another month', function () {
    ($this->retainerProject)($this->owner, 'Monthly social');

    $response = $this->actingAs($this->management)->get(route('projects.index'));

    $response->assertOk();
    expect($response->getContent())->toContain('880.000')->not->toContain('500.000');
});

it('shows "Not entered" for a retainer whose current month has no BHD value yet', function () {
    $retainer = ($this->retainerProject)($this->owner, 'Monthly social');
    $retainer->budgetPeriods()->whereDate('period_start', '2026-12-01')->update(['value_bhd' => null]);

    $response = $this->actingAs($this->management)->get(route('projects.index'));

    $response->assertOk();
    expect($response->getContent())->toContain('Not entered')->not->toContain('880.000');
});

it('shows an Account Manager the BHD value of their own project only in the project list', function () {
    // Both periods contain today, so the value is current and only the ownership decides what is shown.
    ($this->fixedFeeProject)($this->owner, 'Own project', '111.111', '2026-12-01', '2027-03-31');
    ($this->fixedFeeProject)($this->otherAccountManager, 'Other project', '222.222', '2026-12-01', '2027-03-31');

    $response = $this->actingAs($this->owner)->get(route('projects.index'));

    $response->assertOk();
    expect($response->getContent())
        ->toContain('Own project')
        ->toContain('111.111')
        ->toContain('Other project')
        ->not->toContain('222.222');
});

it('keeps the project list query count the same as projects are added', function () {
    ($this->fixedFeeProject)($this->owner, 'Alpha', '1.000');
    ($this->retainerProject)($this->owner, 'Bravo');

    $countQueries = function (): int {
        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });

        $this->actingAs($this->management)->get(route('projects.index'))->assertOk();

        return $queries;
    };

    $withTwoProjects = $countQueries();

    foreach (range(1, 8) as $number) {
        ($this->fixedFeeProject)($this->owner, "Extra {$number}", "{$number}.000");
    }

    expect($countQueries())->toBe($withTwoProjects);
});

// Step 4: these roles open the list. It holds only the projects their tasks reach, so a project they have no task on is absent.
it('opens the project list to every role and hides projects without a task of theirs', function (string $who) {
    ($this->fixedFeeProject)($this->owner, 'Spring campaign', '7391.625');
    $user = match ($who) {
        'creative' => User::factory()->create(['role' => UserRole::Creative, 'department_id' => Department::factory()->create()->id]),
        'team lead' => User::factory()->create(['role' => UserRole::TeamLead, 'department_id' => Department::factory()->create()->id]),
        'freelancer' => User::factory()->create(['role' => UserRole::Freelancer]),
    };

    $response = $this->actingAs($user)->get(route('projects.index'));

    $response->assertOk();
    expect($response->getContent())->not->toContain('Spring campaign');
})->with(['creative', 'team lead', 'freelancer']);

it('sends an unverified user away from every project page', function () {
    $unverified = User::factory()->unverified()->create(['role' => UserRole::AccountManager]);
    $project = ($this->fixedFeeProject)($this->owner, 'Spring campaign', '7391.625');

    foreach ([route('projects.index'), route('projects.create'), route('projects.show', $project)] as $url) {
        $this->actingAs($unverified)->get($url)->assertRedirect(route('verification.notice'));
    }
});

it('sends a Management user without two-factor to set it up on every project page', function () {
    $unsecured = User::factory()->create(['role' => UserRole::Management]);
    $project = ($this->fixedFeeProject)($this->owner, 'Spring campaign', '7391.625');

    foreach ([route('projects.index'), route('projects.create'), route('projects.show', $project)] as $url) {
        $this->actingAs($unsecured)->get($url)->assertRedirect(route('security.edit'));
    }
});

/*
 * BHD isolation for every role, in the rendered HTML and in the Livewire state.
 */
it('shows the BHD value in the page and the Livewire state only to roles that may see it', function (string $who, bool $canSeeBhd) {
    $project = ($this->fixedFeeProject)($this->owner, 'Spring campaign', '7391.625');
    $actor = $this->{$who};

    $response = $this->actingAs($actor)->get(route('projects.show', $project));
    $component = Livewire::actingAs($actor)->test('pages::projects.show', ['project' => $project->id]);

    $state = json_encode([$component->get('projectForm'), $component->get('periodForms')]);

    if ($canSeeBhd) {
        $response->assertOk();
        expect($response->getContent())->toContain('7391.625');
        expect($state)->toContain('7391.625');
    } else {
        expect($response->getContent())->not->toContain('7391.625');
        expect($state)->not->toContain('7391.625');
    }
})->with([
    'management' => ['management', true],
    'owning account manager' => ['owner', true],
    'other account manager' => ['otherAccountManager', false],
]);

it('shows Finance/HR the BHD value in the page without the hour budget or the edit forms', function () {
    $project = ($this->fixedFeeProject)($this->owner, 'Spring campaign', '7391.625');

    $response = $this->actingAs($this->finance)->get(route('projects.show', $project));
    $component = Livewire::actingAs($this->finance)->test('pages::projects.show', ['project' => $project->id]);

    $response->assertOk();
    expect($response->getContent())->toContain('7391.625')->not->toContain('137.25');
    expect($component->get('projectForm'))->toBe([])
        ->and($component->get('periodForms'))->toBe([]);
});

/*
 * Validation messages must reach the user. Each message is asserted as rendered text.
 */
it('shows the name message on the project details form', function () {
    $project = ($this->fixedFeeProject)($this->owner, 'Spring campaign', '7391.625');

    $component = Livewire::actingAs($this->owner)->test('pages::projects.show', ['project' => $project->id])
        ->set('projectForm.name', '')
        ->call('saveProject');

    expect($component->errors()->all())->toContain('The name field is required.')
        ->and($component->html())->toContain('The name field is required.')
        ->and($project->fresh()->name)->toBe('Spring campaign');
});

it('shows the message for hours above the maximum on a period form', function () {
    $project = ($this->fixedFeeProject)($this->owner, 'Spring campaign', '7391.625');
    $period = $project->budgetPeriods()->sole();

    $component = Livewire::actingAs($this->owner)->test('pages::projects.show', ['project' => $project->id])
        ->set("periodForms.{$period->id}.base_hours", '1000')
        ->call('saveBudgetPeriod', $period->id);

    expect($component->errors()->all())->toContain('The base hours field must not be greater than 999.99.')
        ->and($component->html())->toContain('The base hours field must not be greater than 999.99.')
        ->and($period->fresh()->base_hours)->toBe('137.25');
});

it('shows the deadline message on the create form', function () {
    $component = Livewire::actingAs($this->management)->test('pages::projects.create')
        ->set('form.client_id', (string) $this->client->id)
        ->set('form.name', 'Spring campaign')
        ->set('form.deadline', '2026-12-01')
        ->set('form.base_hours', '137.25')
        ->set('form.value_bhd', '7391.625')
        ->set('form.account_manager_user_id', (string) $this->owner->id)
        ->call('save');

    expect($component->errors()->all())->toContain('The deadline field must be a date after or equal to 2026-12-26.')
        ->and($component->html())->toContain('The deadline field must be a date after or equal to 2026-12-26.')
        ->and(Project::query()->count())->toBe(0);
});

/*
 * Retainer switched from roll over to expire after a cap or expiry was entered.
 */
it('saves a period switched from roll over to expire and clears its cap and expiry', function () {
    $project = ($this->retainerProject)($this->owner, 'Monthly social');
    $period = $project->budgetPeriods()->whereDate('period_start', '2026-12-01')->sole();

    Livewire::actingAs($this->owner)->test('pages::projects.show', ['project' => $project->id])
        ->set("periodForms.{$period->id}.unused_hours_policy", UnusedHoursPolicy::RollOver->value)
        ->set("periodForms.{$period->id}.rollover_cap_hours", '5.00')
        ->set("periodForms.{$period->id}.rollover_expires_on", '2027-06-30')
        ->set("periodForms.{$period->id}.unused_hours_policy", UnusedHoursPolicy::Expire->value)
        ->call('saveBudgetPeriod', $period->id)
        ->assertHasNoErrors();

    expect($period->fresh())
        ->unused_hours_policy->toBe(UnusedHoursPolicy::Expire)
        ->rollover_cap_hours->toBeNull()
        ->rollover_expires_on->toBeNull();
});

it('creates a retainer whose roll over was switched to expire, with its cap and expiry cleared', function () {
    Livewire::actingAs($this->management)->test('pages::projects.create')
        ->set('form.client_id', (string) $this->client->id)
        ->set('form.name', 'Monthly social')
        ->set('form.budget_model', BudgetModel::Retainer->value)
        ->set('form.deadline', '2027-06-30')
        ->set('form.base_hours', '40.00')
        ->set('form.account_manager_user_id', (string) $this->owner->id)
        ->set('form.unused_hours_policy', UnusedHoursPolicy::RollOver->value)
        ->set('form.rollover_cap_hours', '5.00')
        ->set('form.rollover_expires_on', '2027-06-30')
        ->set('form.unused_hours_policy', UnusedHoursPolicy::Expire->value)
        ->call('save')
        ->assertHasNoErrors();

    expect(Project::query()->sole()->budgetPeriods()->sole())
        ->unused_hours_policy->toBe(UnusedHoursPolicy::Expire)
        ->rollover_cap_hours->toBeNull()
        ->rollover_expires_on->toBeNull();
});

/*
 * Fixed-fee create through the page, with the policy the page sends by default.
 */
it('creates a fixed-fee project from the create page with the values the form shows', function () {
    Livewire::actingAs($this->management)->test('pages::projects.create')
        ->set('form.client_id', (string) $this->client->id)
        ->set('form.name', 'Spring campaign')
        ->set('form.deadline', '2027-03-31')
        ->set('form.base_hours', '137.25')
        ->set('form.value_bhd', '7391.625')
        ->set('form.account_manager_user_id', (string) $this->owner->id)
        ->call('save')
        ->assertHasNoErrors();

    $project = Project::query()->sole();

    expect($project->budget_model)->toBe(BudgetModel::FixedFee)
        ->and($project->budgetPeriods()->sole()->value_bhd)->toBe('7391.625');
});

/*
 * Direct Livewire calls and tampered input.
 */
it('refuses a change of the project id in a Livewire request', function () {
    $project = ($this->fixedFeeProject)($this->owner, 'Spring campaign', '7391.625');
    $other = ($this->fixedFeeProject)($this->owner, 'Other', '5.000');
    $component = Livewire::actingAs($this->owner)->test('pages::projects.show', ['project' => $project->id]);

    expect(fn () => $component->set('projectId', $other->id))->toThrow(CannotUpdateLockedPropertyException::class);
});

it('refuses an Account Manager who sends another account manager through the project form', function () {
    $project = ($this->fixedFeeProject)($this->owner, 'Spring campaign', '7391.625');

    Livewire::actingAs($this->owner)->test('pages::projects.show', ['project' => $project->id])
        ->set('projectForm.account_manager_user_id', (string) $this->otherAccountManager->id)
        ->call('saveProject')
        ->assertHasErrors(['account_manager_user_id']);

    expect($project->fresh()->account_manager_user_id)->toBe($this->owner->id);
});

it('refuses a budget model changed through the project form', function () {
    $project = ($this->fixedFeeProject)($this->owner, 'Spring campaign', '7391.625');

    Livewire::actingAs($this->owner)->test('pages::projects.show', ['project' => $project->id])
        ->set('projectForm.budget_model', BudgetModel::Retainer->value)
        ->call('saveProject')
        ->assertHasErrors(['budget_model']);

    expect($project->fresh()->budget_model)->toBe(BudgetModel::FixedFee);
});

it('refuses a Management create that names a user who is neither an Account Manager nor Management', function () {
    $creative = User::factory()->create(['role' => UserRole::Creative, 'department_id' => Department::factory()->create()->id]);

    Livewire::actingAs($this->management)->test('pages::projects.create')
        ->set('form.client_id', (string) $this->client->id)
        ->set('form.name', 'Spring campaign')
        ->set('form.deadline', '2027-03-31')
        ->set('form.base_hours', '137.25')
        ->set('form.value_bhd', '7391.625')
        ->set('form.account_manager_user_id', (string) $creative->id)
        ->call('save')
        ->assertHasErrors(['account_manager_user_id']);

    expect(Project::query()->count())->toBe(0);
});

/*
 * Rights lost while the page is open: the next request must leak nothing.
 */
it('clears the forms and the BHD when the Account Manager is reassigned while the page is open', function () {
    $project = ($this->fixedFeeProject)($this->owner, 'Spring campaign', '7391.625');
    $component = Livewire::actingAs($this->owner)->test('pages::projects.show', ['project' => $project->id]);

    app(SaveProject::class)->update($project, [
        'name' => 'Spring campaign',
        'client_id' => $this->client->id,
        'budget_model' => BudgetModel::FixedFee->value,
        'deadline' => '2026-06-30',
        'status' => 'active',
        'account_manager_user_id' => $this->otherAccountManager->id,
    ], $this->management);

    $component->call('$refresh');

    expect($component->get('projectForm'))->toBe([])
        ->and($component->get('periodForms'))->toBe([])
        ->and($component->html())->not->toContain('7391.625');
});

it('refuses a project and a period save after the Account Manager is reassigned while the page is open', function (string $action) {
    $project = ($this->fixedFeeProject)($this->owner, 'Spring campaign', '7391.625');
    $period = $project->budgetPeriods()->sole();
    $component = Livewire::actingAs($this->owner)->test('pages::projects.show', ['project' => $project->id])
        ->set('projectForm.name', 'Renamed')
        ->set("periodForms.{$period->id}.base_hours", '1.00');

    app(SaveProject::class)->update($project, [
        'name' => 'Spring campaign',
        'client_id' => $this->client->id,
        'budget_model' => BudgetModel::FixedFee->value,
        'deadline' => '2026-06-30',
        'status' => 'active',
        'account_manager_user_id' => $this->otherAccountManager->id,
    ], $this->management);

    $result = match ($action) {
        'project' => $component->call('saveProject'),
        'period' => $component->call('saveBudgetPeriod', $period->id),
    };
    $result->assertForbidden();

    expect($project->fresh()->name)->toBe('Spring campaign')
        ->and($period->fresh()->base_hours)->toBe('137.25');
})->with(['project', 'period']);

it('refuses a project and a period save by a former Account Manager who holds another role', function (string $role, bool $withDepartment, string $action) {
    $project = ($this->fixedFeeProject)($this->owner, 'Spring campaign', '7391.625');
    $period = $project->budgetPeriods()->sole();
    $component = Livewire::actingAs($this->owner)->test('pages::projects.show', ['project' => $project->id])
        ->set('projectForm.name', 'Renamed')
        ->set("periodForms.{$period->id}.base_hours", '1.00');

    $this->owner->forceFill([
        'role' => UserRole::from($role),
        'department_id' => $withDepartment ? Department::factory()->create()->id : null,
    ])->save();

    $result = match ($action) {
        'project' => $component->call('saveProject'),
        'period' => $component->call('saveBudgetPeriod', $period->id),
    };
    $result->assertForbidden();

    expect($project->fresh()->name)->toBe('Spring campaign')
        ->and($period->fresh()->base_hours)->toBe('137.25');
})->with([
    'creative project' => ['creative', true, 'project'],
    'creative period' => ['creative', true, 'period'],
    'team lead project' => ['team_lead', true, 'project'],
    'team lead period' => ['team_lead', true, 'period'],
    'freelancer project' => ['freelancer', false, 'project'],
    'freelancer period' => ['freelancer', false, 'period'],
]);

it('shows Finance/HR no hour budget after a former Account Manager changes to Finance/HR while the page is open', function () {
    $project = ($this->fixedFeeProject)($this->owner, 'Spring campaign', '7391.625');
    $component = Livewire::actingAs($this->owner)->test('pages::projects.show', ['project' => $project->id]);

    $this->owner->forceFill(['role' => UserRole::FinanceHr])->save();
    $component->call('$refresh');

    expect($component->get('projectForm'))->toBe([])
        ->and($component->get('periodForms'))->toBe([])
        ->and($component->html())->toContain('7391.625')
        ->and($component->html())->not->toContain('137.25');
});

it('refuses the open page after a former Account Manager changes to a role without project access', function () {
    $project = ($this->fixedFeeProject)($this->owner, 'Spring campaign', '7391.625');
    $component = Livewire::actingAs($this->owner)->test('pages::projects.show', ['project' => $project->id]);

    $this->owner->forceFill(['role' => UserRole::Creative, 'department_id' => Department::factory()->create()->id])->save();
    $component->call('$refresh')->assertForbidden();

    expect($component->html())->not->toContain('7391.625')->not->toContain('137.25');
});
