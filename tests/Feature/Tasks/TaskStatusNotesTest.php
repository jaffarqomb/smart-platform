<?php

use App\Actions\Tasks\AddTaskNote;
use App\Enums\TaskStatus;
use App\Enums\UserRole;
use App\Models\AuditEvent;
use App\Models\Department;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskNote;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(Carbon::create(2026, 12, 27, 9, 0, 0, 'Asia/Bahrain'));
    $this->owner = User::factory()->create(['role' => UserRole::AccountManager]);
    $this->design = Department::factory()->create(['name' => 'Design']);
    $this->designLead = User::factory()->create(['role' => UserRole::TeamLead, 'department_id' => $this->design->id]);
    $this->creative = User::factory()->create(['role' => UserRole::Creative, 'department_id' => $this->design->id]);
    $this->colleague = User::factory()->create(['role' => UserRole::Creative, 'department_id' => $this->design->id]);
    $this->freelancer = User::factory()->create(['role' => UserRole::Freelancer]);
    $this->project = Project::factory()->create(['account_manager_user_id' => $this->owner->id]);
    $this->task = Task::factory()->for($this->project)->forDepartment($this->design)->assignedTo($this->creative)->create();
});

it('lets the assigned Creative change the status of their task', function () {
    Livewire::actingAs($this->creative)->test('tasks.board', ['projectId' => $this->project->id])
        ->call('updateStatus', $this->task->id, 'in_progress')
        ->assertHasNoErrors();

    expect($this->task->fresh()->status)->toBe(TaskStatus::InProgress);
});

it('refuses a status change by a Creative on a colleague task', function () {
    $colleagueTask = Task::factory()->for($this->project)->forDepartment($this->design)->assignedTo($this->colleague)->create();

    Livewire::actingAs($this->creative)->test('tasks.board', ['projectId' => $this->project->id])
        ->call('updateStatus', $colleagueTask->id, 'done')
        ->assertStatus(403);

    expect($colleagueTask->fresh()->status)->toBe(TaskStatus::Todo);
});

it('refuses a status change by a Freelancer (D21)', function () {
    $own = Task::factory()->for($this->project)->assignedTo($this->freelancer)->create();

    Livewire::actingAs($this->freelancer)->test('tasks.board', ['projectId' => $this->project->id])
        ->call('updateStatus', $own->id, 'done')
        ->assertStatus(403);

    expect($own->fresh()->status)->toBe(TaskStatus::Todo);
});

it('lets a Team Lead change the status of a department task', function () {
    Livewire::actingAs($this->designLead)->test('tasks.board', ['projectId' => $this->project->id])
        ->call('updateStatus', $this->task->id, 'blocked')
        ->assertHasNoErrors();

    expect($this->task->fresh()->status)->toBe(TaskStatus::Blocked);
});

it('writes an audit record for a status change and none for a repeated status', function () {
    $component = Livewire::actingAs($this->creative)->test('tasks.board', ['projectId' => $this->project->id])
        ->call('updateStatus', $this->task->id, 'done');

    $component->call('updateStatus', $this->task->id, 'done');

    expect(AuditEvent::query()->where('event_type', 'task_status_changed')->count())->toBe(1);
});

it('stores short status notes, not chat threads', function () {
    Livewire::actingAs($this->creative)->test('tasks.board', ['projectId' => $this->project->id])
        ->set('noteDrafts.'.$this->task->id, 'Waiting on the logo files.')
        ->call('addNote', $this->task->id)
        ->assertHasNoErrors();

    $note = TaskNote::query()->sole();
    expect($note->body)->toBe('Waiting on the logo files.')
        ->and($note->task_id)->toBe($this->task->id)
        ->and($note->author_user_id)->toBe($this->creative->id);
});

it('refuses a status note longer than the short-note limit', function () {
    Livewire::actingAs($this->creative)->test('tasks.board', ['projectId' => $this->project->id])
        ->set('noteDrafts.'.$this->task->id, str_repeat('x', AddTaskNote::MAX_BODY_LENGTH + 1))
        ->call('addNote', $this->task->id)
        ->assertHasErrors('page');

    expect(TaskNote::query()->count())->toBe(0);
});

it('refuses an empty status note', function () {
    Livewire::actingAs($this->creative)->test('tasks.board', ['projectId' => $this->project->id])
        ->set('noteDrafts.'.$this->task->id, '   ')
        ->call('addNote', $this->task->id)
        ->assertHasErrors('page');

    expect(TaskNote::query()->count())->toBe(0);
});

it('lets the assigned Freelancer add a note to their own task only', function () {
    $own = Task::factory()->for($this->project)->assignedTo($this->freelancer)->create();

    Livewire::actingAs($this->freelancer)->test('tasks.board', ['projectId' => $this->project->id])
        ->set('noteDrafts.'.$own->id, 'Sent the first draft.')
        ->call('addNote', $own->id)
        ->assertHasNoErrors();

    Livewire::actingAs($this->freelancer)->test('tasks.board', ['projectId' => $this->project->id])
        ->set('noteDrafts.'.$this->task->id, 'Not mine.')
        ->call('addNote', $this->task->id)
        ->assertStatus(404);

    expect(TaskNote::query()->where('task_id', $own->id)->count())->toBe(1)
        ->and(TaskNote::query()->where('task_id', $this->task->id)->count())->toBe(0);
});

it('lets a non-owning Account Manager view but not change a task', function () {
    $otherOwner = User::factory()->create(['role' => UserRole::AccountManager]);

    Livewire::actingAs($otherOwner)->test('tasks.board', ['projectId' => $this->project->id])
        ->call('updateStatus', $this->task->id, 'done')
        ->assertStatus(403);

    expect($this->task->fresh()->status)->toBe(TaskStatus::Todo);
});
