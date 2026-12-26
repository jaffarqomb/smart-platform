<?php

use App\Enums\UserRole;
use App\Models\BudgetPeriod;
use App\Models\Client;
use App\Models\Department;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

/*
 * Distinctive figures, so a leak is found whatever the formatting: BHD 7391.625, base hours 137.25, colleague estimate 13.75.
 */
beforeEach(function () {
    $this->travelTo(Carbon::create(2026, 12, 27, 9, 0, 0, 'Asia/Bahrain'));
    $this->management = User::factory()->withTwoFactor()->create(['role' => UserRole::Management]);
    $this->owner = User::factory()->create(['role' => UserRole::AccountManager, 'name' => 'Rania Haddad']);
    $this->finance = User::factory()->create(['role' => UserRole::FinanceHr]);
    $this->design = Department::factory()->create(['name' => 'Design']);
    $this->video = Department::factory()->create(['name' => 'Video']);
    $this->designLead = User::factory()->create(['role' => UserRole::TeamLead, 'department_id' => $this->design->id, 'name' => 'Omar Lead']);
    $this->creative = User::factory()->create(['role' => UserRole::Creative, 'department_id' => $this->design->id, 'name' => 'Sara Creative']);
    $this->colleague = User::factory()->create(['role' => UserRole::Creative, 'department_id' => $this->design->id, 'name' => 'Zed Colleague']);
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

    $this->creativeTask = Task::factory()->for($this->project)->forDepartment($this->design)->assignedTo($this->creative)->create(['title' => 'Logo sketches', 'planned_hours' => '6.50']);
    $this->colleagueTask = Task::factory()->for($this->project)->forDepartment($this->design)->assignedTo($this->colleague)->create(['title' => 'Motion board', 'planned_hours' => '13.75']);
});

it('hides a BHD value from a Creative on a project they work on', function () {
    $this->actingAs($this->creative)->get(route('projects.show', $this->project))
        ->assertOk()
        ->assertDontSee('7391');
});

it('hides a BHD value from a Team Lead on a project their department works on', function () {
    $this->actingAs($this->designLead)->get(route('projects.show', $this->project))
        ->assertOk()
        ->assertDontSee('7391')
        ->assertDontSee('137.25');
});

it('hides colleague task estimated hours from a Creative', function () {
    $response = $this->actingAs($this->creative)->get(route('projects.show', $this->project));

    // D24: a colleague's task shows its title and status only, so the colleague's name is left out too.
    $response->assertOk()
        ->assertSee('Motion board')
        ->assertDontSee('13.75')
        ->assertDontSee('Zed Colleague');

    $component = Livewire::actingAs($this->creative)->test('tasks.board', ['projectId' => $this->project->id]);
    expect($component->html())->toContain('Motion board')->not->toContain('13.75');

    $row = $this->colleagueTask->rowFor($this->creative);
    expect($row)->toHaveKey('title', 'Motion board')
        ->and($row)->toHaveKey('status')
        ->and($row)->not->toHaveKey('planned_hours')
        ->and($row)->not->toHaveKey('external_link')
        ->and($row)->not->toHaveKey('notes');
});

it('shows a Creative their own task estimate', function () {
    Livewire::actingAs($this->creative)->test('tasks.board', ['projectId' => $this->project->id])
        ->assertSee('6.50');
});

it('does not place a forbidden figure in a Livewire component property or a rendered attribute', function () {
    $component = Livewire::actingAs($this->creative)->test('pages::projects.show', ['project' => $this->project->id]);

    expect(json_encode([$component->get('projectForm'), $component->get('periodForms')]))->not->toContain('7391')
        ->and($component->html())->not->toContain('7391')
        ->and($component->html())->not->toContain('137.25')
        ->and($component->html())->not->toContain('13.75');

    $board = Livewire::actingAs($this->creative)->test('tasks.board', ['projectId' => $this->project->id]);
    expect(json_encode([$board->get('taskForm'), $board->get('noteDrafts')]))->not->toContain('13.75');
});

it('hides project totals from a Freelancer', function () {
    $own = Task::factory()->for($this->project)->assignedTo($this->freelancer)->create(['title' => 'Caption pack', 'planned_hours' => '3.25']);

    $response = $this->actingAs($this->freelancer)->get(route('projects.show', $this->project));

    $response->assertOk()
        ->assertSee('Caption pack')
        ->assertSee('3.25')
        ->assertDontSee('137.25')
        ->assertDontSee('7391')
        ->assertDontSee('13.75')
        ->assertDontSee('Motion board')
        ->assertDontSee('Gulf Bakery Client')
        ->assertDontSee('Rania Haddad')
        ->assertDontSee('Zed Colleague')
        ->assertDontSee('Sara Creative');
    expect($own->fresh())->not->toBeNull();
});

it('shows a Freelancer only their own assigned tasks', function () {
    Task::factory()->for($this->project)->assignedTo($this->freelancer)->create(['title' => 'Caption pack']);

    $this->actingAs($this->freelancer)->get(route('tasks.mine'))
        ->assertOk()
        ->assertSee('Caption pack')
        ->assertDontSee('Logo sketches')
        ->assertDontSee('Motion board');

    $this->actingAs($this->freelancer)->get(route('projects.show', $this->project))
        ->assertOk()
        ->assertDontSee('Logo sketches')
        ->assertDontSee('Motion board');
});

it('shows a Freelancer the project name only in the project list', function () {
    Task::factory()->for($this->project)->assignedTo($this->freelancer)->create();

    $response = $this->actingAs($this->freelancer)->get(route('projects.index'));

    $response->assertOk()
        ->assertSee('Spring campaign')
        ->assertDontSee('Gulf Bakery Client')
        ->assertDontSee('Rania Haddad')
        ->assertDontSee('7391');
});

it('shows Finance/HR no task titles on a project', function () {
    $this->actingAs($this->finance)->get(route('projects.show', $this->project))
        ->assertOk()
        ->assertDontSee('Logo sketches')
        ->assertDontSee('Motion board');

    $this->actingAs($this->finance)->get(route('projects.tasks', $this->project))->assertForbidden();
});

it('shows a Team Lead only their department tasks', function () {
    $videoTask = Task::factory()->for($this->project)->forDepartment($this->video)->create(['title' => 'Cut the reel']);

    $this->actingAs($this->designLead)->get(route('projects.tasks', $this->project))
        ->assertOk()
        ->assertSee('Logo sketches')
        ->assertDontSee('Cut the reel');

    expect($videoTask->fresh())->not->toBeNull();
});

it('shows a Creative the other tasks on the project by name and status, without their estimates', function () {
    $this->actingAs($this->creative)->get(route('projects.tasks', $this->project))
        ->assertOk()
        ->assertSee('Motion board')
        ->assertDontSee('13.75');
});

it('shows Account Managers and Management every task with its estimate', function () {
    $this->actingAs($this->owner)->get(route('projects.tasks', $this->project))
        ->assertOk()
        ->assertSee('Motion board')
        ->assertSee('13.75');

    $this->actingAs($this->management)->get(route('projects.tasks', $this->project))
        ->assertOk()
        ->assertSee('13.75');
});

it('refuses a task page to a Freelancer on a project where they hold no task', function () {
    $otherProject = Project::factory()->create(['account_manager_user_id' => $this->owner->id]);

    $this->actingAs($this->freelancer)->get(route('projects.tasks', $otherProject))->assertForbidden();
});

it('sends a guest to sign in for the task routes', function () {
    $this->get(route('tasks.mine'))->assertRedirect(route('login'));
    $this->get(route('projects.tasks', $this->project))->assertRedirect(route('login'));
});
