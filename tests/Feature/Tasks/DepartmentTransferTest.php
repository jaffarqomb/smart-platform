<?php

use App\Actions\Users\SaveUser;
use App\Enums\TaskStatus;
use App\Enums\UserRole;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Models\AuditEvent;
use App\Models\Department;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Notifications\DepartmentTransferred;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(Carbon::create(2026, 12, 27, 9, 0, 0, 'Asia/Bahrain'));
    $this->management = User::factory()->withTwoFactor()->create(['role' => UserRole::Management]);
    $this->owner = User::factory()->create(['role' => UserRole::AccountManager]);
    $this->design = Department::factory()->create(['name' => 'Design']);
    $this->video = Department::factory()->create(['name' => 'Video']);
    $this->designLead = User::factory()->create(['role' => UserRole::TeamLead, 'department_id' => $this->design->id, 'name' => 'Omar Lead']);
    $this->design->forceFill(['team_lead_user_id' => $this->designLead->id])->save();
    $this->creative = User::factory()->create(['role' => UserRole::Creative, 'department_id' => $this->design->id, 'name' => 'Sara Creative']);
    $this->project = Project::factory()->create(['account_manager_user_id' => $this->owner->id]);

    $this->openTask = Task::factory()->for($this->project)->forDepartment($this->design)->assignedTo($this->creative)->create(['title' => 'Logo sketches']);
    $this->doneTask = Task::factory()->for($this->project)->forDepartment($this->design)->assignedTo($this->creative)->done()->create(['title' => 'Brand guide']);
    $this->personalTask = Task::factory()->for($this->project)->assignedTo($this->creative)->create(['title' => 'Client call']);

    $this->saveAssignment = fn (User $user, array $overrides = []): User => app(SaveUser::class)->update($user, array_merge([
        'name' => $user->name,
        'email' => $user->email,
        'role' => $user->role->value,
        'department_id' => $this->video->id,
        'is_full_time' => false,
    ], $overrides), $this->management);
});

it('unassigns incomplete tasks in the old department when a user transfers', function () {
    ($this->saveAssignment)($this->creative);

    expect($this->openTask->fresh()->assignee_user_id)->toBeNull()
        ->and($this->openTask->fresh()->department_id)->toBe($this->design->id)
        ->and($this->openTask->fresh()->status)->toBe(TaskStatus::Todo)
        ->and($this->doneTask->fresh()->assignee_user_id)->toBe($this->creative->id)
        ->and($this->personalTask->fresh()->assignee_user_id)->toBe($this->creative->id)
        ->and($this->creative->fresh()->department_id)->toBe($this->video->id);
});

it('notifies the old Team Lead in the app when a user transfers', function () {
    ($this->saveAssignment)($this->creative);

    $notification = $this->designLead->notifications()->sole();

    expect($notification->type)->toBe(DepartmentTransferred::class)
        ->and($notification->data['message'])->toBe('Sara Creative moved from Design to Video.')
        ->and($notification->data['unassigned_tasks'])->toBe(['Logo sketches'])
        ->and($this->creative->notifications()->count())->toBe(0);
});

it('writes an audit record for a transfer with the tasks it released', function () {
    ($this->saveAssignment)($this->creative);

    $event = AuditEvent::query()->where('event_type', 'department_transferred')->sole();

    expect($event->subject_id)->toBe($this->creative->id)
        ->and($event->details['from_department_id'])->toBe($this->design->id)
        ->and($event->details['to_department_id'])->toBe($this->video->id)
        ->and($event->details['unassigned_task_ids'])->toBe([$this->openTask->id]);
});

it('treats a change that removes the department as a transfer', function () {
    ($this->saveAssignment)($this->creative, ['role' => UserRole::Freelancer->value, 'department_id' => null]);

    expect($this->creative->fresh()->department_id)->toBeNull()
        ->and($this->openTask->fresh()->assignee_user_id)->toBeNull()
        ->and($this->doneTask->fresh()->assignee_user_id)->toBe($this->creative->id)
        ->and($this->designLead->notifications()->count())->toBe(1);
});

it('transfers from the admin panel and releases the incomplete tasks', function () {
    Livewire::actingAs($this->management)
        ->test(EditUser::class, ['record' => $this->creative->id])
        ->set('data.department_id', $this->video->id)
        ->call('save')
        ->assertHasNoFormErrors();

    expect($this->creative->fresh()->department_id)->toBe($this->video->id)
        ->and($this->openTask->fresh()->assignee_user_id)->toBeNull()
        ->and($this->designLead->notifications()->count())->toBe(1);
});

it('leaves tasks alone when the department does not change', function () {
    ($this->saveAssignment)($this->creative, ['name' => 'Sara Renamed', 'department_id' => $this->design->id]);

    expect($this->openTask->fresh()->assignee_user_id)->toBe($this->creative->id)
        ->and($this->designLead->notifications()->count())->toBe(0)
        ->and(AuditEvent::query()->where('event_type', 'department_transferred')->exists())->toBeFalse();
});

it('transfers without a notice when the old department has no Team Lead', function () {
    $this->design->forceFill(['team_lead_user_id' => null])->save();

    ($this->saveAssignment)($this->creative);

    expect($this->openTask->fresh()->assignee_user_id)->toBeNull()
        ->and($this->designLead->notifications()->count())->toBe(0);
});

it('clears an assignee who no longer fits a task when it is reopened after a transfer', function () {
    ($this->saveAssignment)($this->creative);

    Livewire::actingAs($this->owner)->test('tasks.board', ['projectId' => $this->project->id])
        ->call('updateStatus', $this->doneTask->id, 'todo')
        ->assertHasNoErrors();

    $reopened = $this->doneTask->fresh();
    $event = AuditEvent::query()->where('event_type', 'task_status_changed')->sole();

    expect($reopened->status)->toBe(TaskStatus::Todo)
        ->and($reopened->assignee_user_id)->toBeNull()
        ->and($event->details['cleared_assignee_user_id'])->toBe($this->creative->id);
});

it('shows the transfer notice to the old Team Lead and lets them mark it read', function () {
    ($this->saveAssignment)($this->creative);
    $notificationId = $this->designLead->notifications()->sole()->id;

    $this->actingAs($this->designLead)->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Sara Creative moved from Design to Video.');

    Livewire::actingAs($this->management)->test('notices.inbox')
        ->call('markRead', $notificationId);
    expect($this->designLead->unreadNotifications()->count())->toBe(1);

    Livewire::actingAs($this->designLead)->test('notices.inbox')
        ->call('markRead', $notificationId);
    expect($this->designLead->unreadNotifications()->count())->toBe(0);
});
