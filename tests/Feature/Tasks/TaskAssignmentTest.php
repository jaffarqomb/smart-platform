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
    $this->design = Department::factory()->create(['name' => 'Design']);
    $this->video = Department::factory()->create(['name' => 'Video']);
    $this->designLead = User::factory()->create(['role' => UserRole::TeamLead, 'department_id' => $this->design->id]);
    $this->designCreative = User::factory()->create(['role' => UserRole::Creative, 'department_id' => $this->design->id]);
    $this->otherDesignCreative = User::factory()->create(['role' => UserRole::Creative, 'department_id' => $this->design->id]);
    $this->videoCreative = User::factory()->create(['role' => UserRole::Creative, 'department_id' => $this->video->id]);
    $this->freelancer = User::factory()->create(['role' => UserRole::Freelancer]);
    $this->project = Project::factory()->create(['account_manager_user_id' => $this->owner->id]);
    $this->designTask = Task::factory()->for($this->project)->forDepartment($this->design)->create(['title' => 'Logo sketches']);
    $this->personalTask = Task::factory()->for($this->project)->create(['title' => 'Client call notes']);
});

it('lets a Team Lead move a task only within their department', function () {
    $videoTask = Task::factory()->for($this->project)->forDepartment($this->video)->create(['title' => 'Cut the reel']);

    Livewire::actingAs($this->designLead)->test('tasks.board', ['projectId' => $this->project->id])
        ->call('assignTask', $this->designTask->id, (string) $this->designCreative->id)
        ->assertHasNoErrors();
    expect($this->designTask->fresh()->assignee_user_id)->toBe($this->designCreative->id);

    Livewire::actingAs($this->designLead)->test('tasks.board', ['projectId' => $this->project->id])
        ->call('assignTask', $videoTask->id, (string) $this->videoCreative->id)
        ->assertStatus(404);
    expect($videoTask->fresh()->assignee_user_id)->toBeNull();

    Livewire::actingAs($this->designLead)->test('tasks.board', ['projectId' => $this->project->id])
        ->call('assignTask', $this->designTask->id, (string) $this->videoCreative->id)
        ->assertHasErrors('page');
    expect($this->designTask->fresh()->assignee_user_id)->toBe($this->designCreative->id);
});

it('refuses an assignee from another department on a department task', function () {
    Livewire::actingAs($this->owner)->test('tasks.board', ['projectId' => $this->project->id])
        ->call('assignTask', $this->designTask->id, (string) $this->videoCreative->id)
        ->assertHasErrors('page');

    expect($this->designTask->fresh()->assignee_user_id)->toBeNull();
});

it('refuses a Freelancer on a department task', function () {
    Livewire::actingAs($this->owner)->test('tasks.board', ['projectId' => $this->project->id])
        ->call('assignTask', $this->designTask->id, (string) $this->freelancer->id)
        ->assertHasErrors('page');

    expect($this->designTask->fresh()->assignee_user_id)->toBeNull();
});

it('allows a Freelancer on a task with no department', function () {
    Livewire::actingAs($this->owner)->test('tasks.board', ['projectId' => $this->project->id])
        ->call('assignTask', $this->personalTask->id, (string) $this->freelancer->id)
        ->assertHasNoErrors();

    expect($this->personalTask->fresh()->assignee_user_id)->toBe($this->freelancer->id);
});

it('lets a person take an unassigned department task in their department (D5)', function () {
    Livewire::actingAs($this->otherDesignCreative)->test('tasks.board', ['projectId' => $this->project->id])
        ->call('takeTask', $this->designTask->id)
        ->assertHasNoErrors();

    expect($this->designTask->fresh()->assignee_user_id)->toBe($this->otherDesignCreative->id);
});

it('never takes over a task that already has an assignee', function () {
    $this->designTask->forceFill(['assignee_user_id' => $this->designCreative->id])->save();

    Livewire::actingAs($this->otherDesignCreative)->test('tasks.board', ['projectId' => $this->project->id])
        ->call('takeTask', $this->designTask->id)
        ->assertStatus(403);

    expect($this->designTask->fresh()->assignee_user_id)->toBe($this->designCreative->id);
});

it('writes an audit record only when the assignee changes', function () {
    $component = Livewire::actingAs($this->owner)->test('tasks.board', ['projectId' => $this->project->id])
        ->call('assignTask', $this->designTask->id, (string) $this->designCreative->id);

    $component->call('assignTask', $this->designTask->id, (string) $this->designCreative->id);

    expect(AuditEvent::query()->where('event_type', 'task_assigned')->count())->toBe(1);
});

it('refuses a made-up assignee id', function () {
    Livewire::actingAs($this->owner)->test('tasks.board', ['projectId' => $this->project->id])
        ->call('assignTask', $this->designTask->id, '999999')
        ->assertHasErrors('page');

    expect($this->designTask->fresh()->assignee_user_id)->toBeNull();
});
