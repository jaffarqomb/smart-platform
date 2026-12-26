<?php

use App\Enums\TaskStatus;
use App\Enums\UserRole;
use App\Models\Department;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

/*
 * A page that was open before a right was taken away must not still act on it (R4.5, R7.3, R7.5, section 4.2).
 * The component is mounted first, the right is removed in the database, then the browser sends the action.
 */
beforeEach(function () {
    $this->travelTo(Carbon::create(2026, 12, 27, 9, 0, 0, 'Asia/Bahrain'));

    $this->owner = User::factory()->create(['role' => UserRole::AccountManager, 'name' => 'Rania Haddad']);
    $this->newOwner = User::factory()->create(['role' => UserRole::AccountManager, 'name' => 'Nadia Newowner']);
    $this->design = Department::factory()->create(['name' => 'Design']);
    $this->video = Department::factory()->create(['name' => 'Video']);
    $this->lead = User::factory()->create(['role' => UserRole::TeamLead, 'department_id' => $this->design->id, 'name' => 'Omar Lead']);
    $this->creative = User::factory()->create(['role' => UserRole::Creative, 'department_id' => $this->design->id, 'name' => 'Sara Creative']);
    $this->freelancer = User::factory()->create(['role' => UserRole::Freelancer, 'name' => 'Lina Freelance']);
    $this->newcomer = User::factory()->create(['role' => UserRole::Creative, 'department_id' => $this->video->id]);

    $this->project = Project::factory()->create(['account_manager_user_id' => $this->owner->id, 'name' => 'Spring campaign']);
    $this->task = Task::factory()->for($this->project)->forDepartment($this->design)->assignedTo($this->creative)
        ->create(['title' => 'Logo sketches', 'planned_hours' => '6.50']);
    $this->freelanceTask = Task::factory()->for($this->project)->assignedTo($this->freelancer)
        ->create(['title' => 'Freelance copy', 'planned_hours' => '9.25']);
});

it('refuses an Account Manager who was reassigned off the project: assign, create and status are refused', function () {
    $board = Livewire::actingAs($this->owner)->test('tasks.board', ['projectId' => $this->project->id]);

    $this->project->forceFill(['account_manager_user_id' => $this->newOwner->id])->save();

    $board->call('assignTask', $this->task->id, (string) $this->creative->id);
    $board->call('updateStatus', $this->task->id, 'done');
    $board->set('taskForm', ['title' => 'Late task', 'planned_hours' => '2', 'due_date' => '2027-01-20', 'external_link' => '', 'department_id' => '', 'assignee_user_id' => '']);
    $board->call('createTask');

    expect($this->task->fresh()->assignee_user_id)->toBe($this->creative->id)
        ->and($this->task->fresh()->status)->toBe(TaskStatus::Todo)
        ->and(Task::query()->where('title', 'Late task')->exists())->toBeFalse();
});

it('refuses a Team Lead who changed role to Creative while the board was open', function () {
    $board = Livewire::actingAs($this->lead)->test('tasks.board', ['projectId' => $this->project->id]);

    $this->lead->forceFill(['role' => UserRole::Creative])->save();

    $board->call('assignTask', $this->task->id, (string) $this->creative->id);
    $board->call('updateStatus', $this->task->id, 'blocked');

    expect($this->task->fresh()->status)->toBe(TaskStatus::Todo);
});

it('refuses a Team Lead who moved to another department while the board was open to rebalance or change status', function () {
    $board = Livewire::actingAs($this->lead)->test('tasks.board', ['projectId' => $this->project->id]);

    $this->lead->forceFill(['department_id' => $this->video->id])->save();

    $board->call('assignTask', $this->task->id, null);
    $board->call('updateStatus', $this->task->id, 'blocked');

    expect($this->task->fresh()->status)->toBe(TaskStatus::Todo)
        ->and($this->task->fresh()->assignee_user_id)->toBe($this->creative->id);
});

it('refuses a Team Lead who moved department to create a task under the old department', function () {
    $board = Livewire::actingAs($this->lead)->test('tasks.board', ['projectId' => $this->project->id]);

    $this->lead->forceFill(['department_id' => $this->video->id])->save();

    $board->set('taskForm', ['title' => 'Helper task', 'planned_hours' => '1', 'due_date' => '2027-01-20', 'external_link' => '', 'department_id' => (string) $this->design->id, 'assignee_user_id' => '']);
    $board->call('createTask');

    expect(Task::query()->where('title', 'Helper task')->exists())->toBeFalse();
});

it('refuses a Creative whose task was unassigned while the page was open to change its status or add a note', function () {
    $board = Livewire::actingAs($this->creative)->test('tasks.board', ['projectId' => $this->project->id]);

    $this->task->forceFill(['assignee_user_id' => null])->save();

    $board->call('updateStatus', $this->task->id, 'done');
    $board->set("noteDrafts.{$this->task->id}", 'Still mine?');
    $board->call('addNote', $this->task->id);

    expect($this->task->fresh()->status)->toBe(TaskStatus::Todo)
        ->and($this->task->notes()->count())->toBe(0);
});

it('refuses a Creative who lost every task on the project to act on it, and shows the project no more', function () {
    $board = Livewire::actingAs($this->creative)->test('tasks.board', ['projectId' => $this->project->id]);

    $this->task->forceFill(['assignee_user_id' => $this->newcomer->id, 'department_id' => $this->video->id])->save();

    $board->call('updateStatus', $this->task->id, 'done');

    expect($this->task->fresh()->status)->toBe(TaskStatus::Todo);
    $this->actingAs($this->creative)->get(route('projects.show', $this->project))->assertForbidden();
});

it('refuses a Freelancer whose task was unassigned while the page was open to add a note', function () {
    $board = Livewire::actingAs($this->freelancer)->test('tasks.board', ['mine' => true]);

    $this->freelanceTask->forceFill(['assignee_user_id' => null])->save();

    $board->set("noteDrafts.{$this->freelanceTask->id}", 'Late note');
    $board->call('addNote', $this->freelanceTask->id);

    expect($this->freelanceTask->notes()->count())->toBe(0);
});

it('stops a Team Lead from taking a department task once it was assigned to someone else while the page was open', function () {
    $open = Task::factory()->for($this->project)->forDepartment($this->design)->create(['title' => 'Open storyboard']);
    $board = Livewire::actingAs($this->lead)->test('tasks.board', ['projectId' => $this->project->id]);

    $open->forceFill(['assignee_user_id' => $this->creative->id])->save();
    $board->call('takeTask', $open->id);

    expect($open->fresh()->assignee_user_id)->toBe($this->creative->id);
});

it('keeps a Freelancer who lost a task to a transfer out of the task page on their next visit', function () {
    $this->freelanceTask->forceFill(['assignee_user_id' => null])->save();

    $this->actingAs($this->freelancer)->get(route('tasks.mine'))->assertOk()->assertDontSee('Freelance copy');
});
