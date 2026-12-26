<?php

use App\Enums\UserRole;
use App\Models\AuditEvent;
use App\Models\Department;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(Carbon::create(2026, 12, 27, 9, 0, 0, 'Asia/Bahrain'));
    $this->owner = User::factory()->create(['role' => UserRole::AccountManager]);
    $this->otherOwner = User::factory()->create(['role' => UserRole::AccountManager]);
    $this->design = Department::factory()->create(['name' => 'Design']);
    $this->video = Department::factory()->create(['name' => 'Video']);
    $this->designLead = User::factory()->create(['role' => UserRole::TeamLead, 'department_id' => $this->design->id]);
    $this->designCreative = User::factory()->create(['role' => UserRole::Creative, 'department_id' => $this->design->id]);
    $this->videoCreative = User::factory()->create(['role' => UserRole::Creative, 'department_id' => $this->video->id]);
    $this->freelancer = User::factory()->create(['role' => UserRole::Freelancer]);
    $this->project = Project::factory()->create(['account_manager_user_id' => $this->owner->id, 'name' => 'Spring campaign']);

    $this->validForm = fn (array $overrides = []): array => array_merge([
        'title' => 'Brief review',
        'planned_hours' => '4.00',
        'due_date' => '2027-01-20',
        'external_link' => '',
        'department_id' => '',
        'assignee_user_id' => '',
    ], $overrides);
});

it('lets an Account Manager create a task only on their own project', function () {
    Livewire::actingAs($this->owner)->test('tasks.board', ['projectId' => $this->project->id])
        ->set('taskForm', ($this->validForm)())
        ->call('createTask')
        ->assertHasNoErrors();

    expect(Task::query()->where('project_id', $this->project->id)->where('title', 'Brief review')->exists())->toBeTrue();

    $foreign = Project::factory()->create(['account_manager_user_id' => $this->otherOwner->id]);
    Livewire::actingAs($this->owner)->test('tasks.board', ['projectId' => $foreign->id])
        ->set('taskForm', ($this->validForm)())
        ->call('createTask')
        ->assertStatus(403);

    expect(Task::query()->where('project_id', $foreign->id)->exists())->toBeFalse();
});

it('lets a Team Lead create a helper task only under their own department', function () {
    Task::factory()->for($this->project)->forDepartment($this->design)->create();

    Livewire::actingAs($this->designLead)->test('tasks.board', ['projectId' => $this->project->id])
        ->set('taskForm', ($this->validForm)(['department_id' => (string) $this->video->id]))
        ->call('createTask')
        ->assertStatus(403);

    expect(Task::query()->where('department_id', $this->video->id)->exists())->toBeFalse();
});

it('lets a Team Lead create a task under their own department on a project their department works on', function () {
    Task::factory()->for($this->project)->forDepartment($this->design)->create();

    Livewire::actingAs($this->designLead)->test('tasks.board', ['projectId' => $this->project->id])
        ->set('taskForm', ($this->validForm)([
            'department_id' => (string) $this->design->id,
            'assignee_user_id' => (string) $this->designCreative->id,
        ]))
        ->call('createTask')
        ->assertHasNoErrors();

    $created = Task::query()->where('title', 'Brief review')->sole();
    expect($created->department_id)->toBe($this->design->id)
        ->and($created->assignee_user_id)->toBe($this->designCreative->id)
        ->and($created->created_by_user_id)->toBe($this->designLead->id);
});

it('refuses a Team Lead a project their department has no task on', function () {
    Livewire::actingAs($this->designLead)->test('tasks.board', ['projectId' => $this->project->id])
        ->assertStatus(403);

    expect(Task::query()->count())->toBe(0);
});

it('refuses an assignee from another department on a department task at creation', function () {
    Livewire::actingAs($this->owner)->test('tasks.board', ['projectId' => $this->project->id])
        ->set('taskForm', ($this->validForm)([
            'department_id' => (string) $this->design->id,
            'assignee_user_id' => (string) $this->videoCreative->id,
        ]))
        ->call('createTask')
        ->assertHasErrors(['taskForm.assignee_user_id']);

    expect(Task::query()->count())->toBe(0);
});

it('refuses a Freelancer as assignee on a department task at creation', function () {
    Livewire::actingAs($this->owner)->test('tasks.board', ['projectId' => $this->project->id])
        ->set('taskForm', ($this->validForm)([
            'department_id' => (string) $this->design->id,
            'assignee_user_id' => (string) $this->freelancer->id,
        ]))
        ->call('createTask')
        ->assertHasErrors(['taskForm.assignee_user_id']);
});

it('refuses a role that holds no tasks as assignee', function () {
    $manager = User::factory()->create(['role' => UserRole::FinanceHr]);

    Livewire::actingAs($this->owner)->test('tasks.board', ['projectId' => $this->project->id])
        ->set('taskForm', ($this->validForm)(['assignee_user_id' => (string) $manager->id]))
        ->call('createTask')
        ->assertHasErrors(['taskForm.assignee_user_id']);
});

it('refuses an external link that is not http or https', function (string $link) {
    Livewire::actingAs($this->owner)->test('tasks.board', ['projectId' => $this->project->id])
        ->set('taskForm', ($this->validForm)(['external_link' => $link]))
        ->call('createTask')
        ->assertHasErrors(['taskForm.external_link']);

    expect(Task::query()->count())->toBe(0);
})->with(['javascript:alert(1)', 'ftp://files.example.com/brief', 'data:text/html,hello']);

it('accepts an https external link and stores it', function () {
    Livewire::actingAs($this->owner)->test('tasks.board', ['projectId' => $this->project->id])
        ->set('taskForm', ($this->validForm)(['external_link' => 'https://files.example.com/brief']))
        ->call('createTask')
        ->assertHasNoErrors();

    expect(Task::query()->sole()->external_link)->toBe('https://files.example.com/brief');
});

it('refuses a made-up department or assignee id', function () {
    Livewire::actingAs($this->owner)->test('tasks.board', ['projectId' => $this->project->id])
        ->set('taskForm', ($this->validForm)(['department_id' => '999999']))
        ->call('createTask')
        ->assertHasErrors(['taskForm.department_id']);

    Livewire::actingAs($this->owner)->test('tasks.board', ['projectId' => $this->project->id])
        ->set('taskForm', ($this->validForm)(['assignee_user_id' => '999999']))
        ->call('createTask')
        ->assertHasErrors(['taskForm.assignee_user_id']);

    expect(Task::query()->count())->toBe(0);
});

it('writes an audit record when a task is created', function () {
    Livewire::actingAs($this->owner)->test('tasks.board', ['projectId' => $this->project->id])
        ->set('taskForm', ($this->validForm)())
        ->call('createTask');

    $event = AuditEvent::query()->where('event_type', 'task_created')->sole();
    expect($event->actor_user_id)->toBe($this->owner->id)
        ->and($event->subject_type)->toBe(Task::class);
});
