<?php

use App\Enums\UserRole;
use App\Models\BudgetPeriod;
use App\Models\Client;
use App\Models\Department;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskNote;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

/**
 * The forbidden strings that appear in a response. Used instead of assertDontSee so a failure names the leaked figure.
 *
 * @param  list<string>  $forbidden
 * @return list<string>
 */
function leakedStrings(TestResponse|string $page, array $forbidden): array
{
    $html = $page instanceof TestResponse ? $page->getContent() : $page;

    return array_values(array_filter($forbidden, fn (string $text): bool => str_contains($html, $text)));
}

/*
 * Each role against each page that shows tasks or projects (R17, R7.4, section 5). The figures are distinctive so a leak is
 * found whatever the formatting: BHD 7391.625, base hours 137.25, colleague estimate 13.75, freelancer estimate 9.25.
 */
beforeEach(function () {
    $this->travelTo(Carbon::create(2026, 12, 27, 9, 0, 0, 'Asia/Bahrain'));

    $this->management = User::factory()->withTwoFactor()->create(['role' => UserRole::Management, 'name' => 'Mona Manager']);
    $this->owner = User::factory()->create(['role' => UserRole::AccountManager, 'name' => 'Rania Haddad']);
    $this->otherOwner = User::factory()->create(['role' => UserRole::AccountManager, 'name' => 'Karim Other']);
    $this->finance = User::factory()->create(['role' => UserRole::FinanceHr, 'name' => 'Fadi Finance']);

    $this->design = Department::factory()->create(['name' => 'Design']);
    $this->video = Department::factory()->create(['name' => 'Video']);
    $this->designLead = User::factory()->create(['role' => UserRole::TeamLead, 'department_id' => $this->design->id, 'name' => 'Omar Lead']);
    $this->videoLead = User::factory()->create(['role' => UserRole::TeamLead, 'department_id' => $this->video->id, 'name' => 'Vera Videolead']);
    $this->creative = User::factory()->create(['role' => UserRole::Creative, 'department_id' => $this->design->id, 'name' => 'Sara Creative']);
    $this->colleague = User::factory()->create(['role' => UserRole::Creative, 'department_id' => $this->design->id, 'name' => 'Zed Colleague']);
    $this->videoCreative = User::factory()->create(['role' => UserRole::Creative, 'department_id' => $this->video->id, 'name' => 'Vida Video']);
    $this->freelancer = User::factory()->create(['role' => UserRole::Freelancer, 'name' => 'Lina Freelance']);

    $this->project = Project::factory()->create([
        'client_id' => Client::factory()->create(['name' => 'Gulf Bakery Client'])->id,
        'account_manager_user_id' => $this->owner->id,
        'name' => 'Spring campaign',
    ]);
    BudgetPeriod::factory()->create([
        'project_id' => $this->project->id,
        'period_start' => '2027-01-01',
        'period_end' => '2027-03-31',
        'base_hours' => '137.25',
        'value_bhd' => '7391.625',
    ]);

    $this->creativeTask = Task::factory()->for($this->project)->forDepartment($this->design)->assignedTo($this->creative)
        ->create(['title' => 'Logo sketches', 'planned_hours' => '6.50']);
    $this->colleagueTask = Task::factory()->for($this->project)->forDepartment($this->design)->assignedTo($this->colleague)
        ->create(['title' => 'Motion board', 'planned_hours' => '13.75']);
    $this->freelanceTask = Task::factory()->for($this->project)->assignedTo($this->freelancer)
        ->create(['title' => 'Freelance copy', 'planned_hours' => '17.35']);
    $this->openDepartmentTask = Task::factory()->for($this->project)->forDepartment($this->design)
        ->create(['title' => 'Unclaimed storyboard', 'planned_hours' => '4.75']);

    TaskNote::query()->create([
        'task_id' => $this->freelanceTask->id,
        'author_user_id' => $this->owner->id,
        'body' => 'Freelancer private brief note',
    ]);
    TaskNote::query()->create([
        'task_id' => $this->colleagueTask->id,
        'author_user_id' => $this->owner->id,
        'body' => 'Colleague estimate note',
    ]);

    // A second project that only a Video person works on: nobody in Design may see it.
    $this->otherProject = Project::factory()->create(['name' => 'Desert Launch', 'account_manager_user_id' => $this->otherOwner->id]);
    Task::factory()->for($this->otherProject)->forDepartment($this->video)->assignedTo($this->videoCreative)
        ->create(['title' => 'Secret video plan', 'planned_hours' => '21.50']);
});

it('keeps the project list to the projects a role may see, and hides client and manager names from a Freelancer', function () {
    $this->actingAs($this->freelancer)->get(route('projects.index'))
        ->assertOk()
        ->assertSee('Spring campaign')
        ->assertDontSee('Desert Launch')
        ->assertDontSee('Gulf Bakery Client')
        ->assertDontSee('Rania Haddad')
        ->assertDontSee('7391.625');
});

it('shows a Creative only the projects they work on in the list', function () {
    $this->actingAs($this->creative)->get(route('projects.index'))
        ->assertOk()
        ->assertSee('Spring campaign')
        ->assertDontSee('Desert Launch')
        ->assertDontSee('7391.625');
});

it('shows a Team Lead only the projects their department works on in the list, without BHD', function () {
    $this->actingAs($this->designLead)->get(route('projects.index'))
        ->assertOk()
        ->assertSee('Spring campaign')
        ->assertDontSee('Desert Launch')
        ->assertDontSee('7391.625');
});

it('hides the BHD value from an Account Manager who does not own the project in the list and on the page', function () {
    $this->actingAs($this->otherOwner)->get(route('projects.index'))
        ->assertOk()
        ->assertDontSee('7391.625');

    $response = $this->actingAs($this->otherOwner)->get(route('projects.show', $this->project))->assertOk();

    expect(leakedStrings($response, ['7391.625']))->toBe([]);
});

it('shows the BHD value to Management, Finance/HR and the owning Account Manager only', function (string $who) {
    $this->actingAs($this->{$who})->get(route('projects.show', $this->project))
        ->assertOk()
        ->assertSee('7391.625');
})->with(['management', 'finance', 'owner']);

it('shows a Freelancer the project name and their own task only, with no project totals, client, manager or colleague', function () {
    $response = $this->actingAs($this->freelancer)->get(route('projects.show', $this->project))->assertOk();

    $response->assertSee('Spring campaign')->assertSee('Freelance copy')->assertSee('17.35');
    expect(leakedStrings($response, [
        'Gulf Bakery Client', 'Rania Haddad', '7391.625', '137.25', 'Logo sketches', 'Motion board',
        'Unclaimed storyboard', '13.75', '6.50', 'Zed Colleague', 'Colleague estimate note',
    ]))->toBe([]);
});

it('does not show the author of a status note to a Freelancer on their own task', function () {
    $this->actingAs($this->freelancer)->get(route('projects.tasks', $this->project))
        ->assertOk()
        ->assertSee('Freelancer private brief note')
        ->assertDontSee('Rania Haddad');
});

it('shows a Freelancer on my tasks only their own tasks, planned hours and the project name', function () {
    $this->actingAs($this->freelancer)->get(route('tasks.mine'))
        ->assertOk()
        ->assertSee('Freelance copy')
        ->assertSee('17.35')
        ->assertSee('Spring campaign')
        ->assertDontSee('Logo sketches')
        ->assertDontSee('Motion board')
        ->assertDontSee('Secret video plan')
        ->assertDontSee('Zed Colleague')
        ->assertDontSee('Gulf Bakery Client')
        ->assertDontSee('7391.625');
});

it('shows a Creative the colleague task by name and status but not its estimate or notes', function () {
    $response = $this->actingAs($this->creative)->get(route('projects.tasks', $this->project))->assertOk();

    $response->assertSee('Motion board')->assertSee('Logo sketches')->assertSee('6.50');
    expect(leakedStrings($response, [
        '13.75', 'Colleague estimate note', '17.35', 'Secret video plan', '7391.625', '137.25',
    ]))->toBe([]);
});

it('shows a Creative no BHD, hour budget or warning on the project page', function () {
    $this->actingAs($this->creative)->get(route('projects.show', $this->project))
        ->assertOk()
        ->assertDontSee('7391.625')
        ->assertDontSee('137.25')
        ->assertDontSee('Budget periods')
        ->assertDontSee('75%');
});

it('shows a Team Lead their department tasks with estimates, and no other department task or BHD', function () {
    $this->actingAs($this->designLead)->get(route('projects.tasks', $this->project))
        ->assertOk()
        ->assertSee('Motion board')
        ->assertSee('13.75')
        ->assertSee('Unclaimed storyboard')
        ->assertDontSee('Freelance copy')
        ->assertDontSee('Lina Freelance')
        ->assertDontSee('Secret video plan')
        ->assertDontSee('7391.625')
        ->assertDontSee('137.25');
});

it('refuses a Team Lead of another department the project page and its task board', function () {
    $this->actingAs($this->videoLead)->get(route('projects.show', $this->project))->assertForbidden();
    $this->actingAs($this->videoLead)->get(route('projects.tasks', $this->project))->assertForbidden();
});

it('shows Finance/HR no task titles, planned hours or notes on a project', function () {
    $this->actingAs($this->finance)->get(route('projects.show', $this->project))
        ->assertOk()
        ->assertDontSee('Logo sketches')
        ->assertDontSee('Motion board')
        ->assertDontSee('Freelance copy')
        ->assertDontSee('Colleague estimate note');
});

it('refuses Finance/HR the task pages', function () {
    $this->actingAs($this->finance)->get(route('projects.tasks', $this->project))->assertForbidden();
    $this->actingAs($this->finance)->get(route('tasks.mine'))->assertForbidden();
});

it('keeps Management and the owning Account Manager able to see every task estimate and note', function (string $who) {
    $this->actingAs($this->{$who})->get(route('projects.tasks', $this->project))
        ->assertOk()
        ->assertSee('Motion board')
        ->assertSee('13.75')
        ->assertSee('Freelance copy')
        ->assertSee('17.35')
        ->assertSee('Colleague estimate note');
})->with(['management', 'owner']);

it('keeps a Livewire board free of colleague estimates and BHD in its component state for a Creative', function () {
    $component = Livewire::actingAs($this->creative)->test('tasks.board', ['projectId' => $this->project->id]);

    expect($component->html())->not->toContain('13.75')
        ->and($component->html())->not->toContain('7391.625')
        ->and($component->html())->not->toContain('Colleague estimate note');

    $state = json_encode($component->get('taskForm'));
    expect($state)->not->toContain('13.75')->and($state)->not->toContain('7391');
});

it('keeps the project page component state free of BHD for a Creative', function () {
    $component = Livewire::actingAs($this->creative)->test('pages::projects.show', ['project' => $this->project->id]);

    expect($component->html())->not->toContain('7391.625')
        ->and($component->html())->not->toContain('137.25');
});

it('does not run a query for each task row on the task board', function (string $who) {
    $user = $this->{$who};
    $countQueries = function () use ($user): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::actingAs($user)->test('tasks.board', ['projectId' => $this->project->id])->html();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    $before = $countQueries();
    expect($before)->toBeGreaterThan(0);

    foreach (range(1, 8) as $number) {
        Task::factory()->for($this->project)->forDepartment($this->design)->create(['title' => "Extra task {$number}"]);
    }

    expect($countQueries())->toBe($before);
})->with(['management', 'designLead', 'creative', 'freelancer', 'owner']);

it('does not run a query for each task row on my tasks', function () {
    $countQueries = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::actingAs($this->freelancer)->test('tasks.board', ['mine' => true])->html();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    $before = $countQueries();

    foreach (range(1, 8) as $number) {
        Task::factory()->for($this->project)->assignedTo($this->freelancer)->create(['title' => "Freelance extra {$number}"]);
    }

    expect($countQueries())->toBe($before);
});
