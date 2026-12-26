<?php

use App\Actions\Users\SaveUser;
use App\Actions\Users\TransferUserDepartment;
use App\Enums\TaskStatus;
use App\Enums\UserRole;
use App\Models\AuditEvent;
use App\Models\Department;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Notifications\DepartmentTransferred;
use Illuminate\Support\Carbon;

/*
 * R7.6 and D14 beyond the basic move: role changes that clear or set a department, moves to and from no department, the
 * Team Lead moving themselves, status kept on every incomplete task, and a rollback when the transfer fails.
 */
beforeEach(function () {
    $this->travelTo(Carbon::create(2026, 12, 27, 9, 0, 0, 'Asia/Bahrain'));

    $this->management = User::factory()->withTwoFactor()->create(['role' => UserRole::Management]);
    $this->owner = User::factory()->create(['role' => UserRole::AccountManager]);
    $this->design = Department::factory()->create(['name' => 'Design']);
    $this->video = Department::factory()->create(['name' => 'Video']);
    $this->designLead = User::factory()->create(['role' => UserRole::TeamLead, 'department_id' => $this->design->id, 'name' => 'Omar Lead']);
    $this->design->forceFill(['team_lead_user_id' => $this->designLead->id])->save();
    $this->creative = User::factory()->create(['role' => UserRole::Creative, 'department_id' => $this->design->id, 'name' => 'Sara Creative']);
    $this->freelancer = User::factory()->create(['role' => UserRole::Freelancer, 'name' => 'Lina Freelance']);
    $this->project = Project::factory()->create(['account_manager_user_id' => $this->owner->id]);

    $this->todo = Task::factory()->for($this->project)->forDepartment($this->design)->assignedTo($this->creative)->create(['title' => 'Todo one']);
    $this->blocked = Task::factory()->for($this->project)->forDepartment($this->design)->assignedTo($this->creative)
        ->create(['title' => 'Blocked one', 'status' => TaskStatus::Blocked]);
    $this->inProgress = Task::factory()->for($this->project)->forDepartment($this->design)->assignedTo($this->creative)
        ->create(['title' => 'Progress one', 'status' => TaskStatus::InProgress]);
    $this->done = Task::factory()->for($this->project)->forDepartment($this->design)->assignedTo($this->creative)
        ->done()->create(['title' => 'Done one']);
    $this->noDepartmentTask = Task::factory()->for($this->project)->assignedTo($this->creative)->create(['title' => 'Personal task']);

    $this->save = fn (User $user, array $overrides = []): User => app(SaveUser::class)->update($user, array_merge([
        'name' => $user->name,
        'email' => $user->email,
        'role' => $user->role->value,
        'department_id' => $user->department_id,
        'is_full_time' => false,
    ], $overrides), $this->management);
});

it('unassigns every incomplete status when a Creative moves to another department', function () {
    ($this->save)($this->creative, ['department_id' => $this->video->id]);

    expect($this->todo->fresh()->assignee_user_id)->toBeNull()
        ->and($this->blocked->fresh()->assignee_user_id)->toBeNull()
        ->and($this->blocked->fresh()->status)->toBe(TaskStatus::Blocked)
        ->and($this->inProgress->fresh()->assignee_user_id)->toBeNull()
        ->and($this->inProgress->fresh()->status)->toBe(TaskStatus::InProgress)
        ->and($this->done->fresh()->assignee_user_id)->toBe($this->creative->id)
        ->and($this->noDepartmentTask->fresh()->assignee_user_id)->toBe($this->creative->id);
});

it('clears the department and releases the old tasks when a Creative becomes a Freelancer', function () {
    ($this->save)($this->creative, ['role' => UserRole::Freelancer->value, 'department_id' => null]);

    $creative = $this->creative->fresh();
    expect($creative->department_id)->toBeNull()
        ->and($this->todo->fresh()->assignee_user_id)->toBeNull()
        ->and($this->done->fresh()->assignee_user_id)->toBe($this->creative->id)
        ->and($this->designLead->notifications()->sole()->data['to_department'])->toBeNull();
});

it('releases the old department tasks when a Creative becomes Management, which has no department', function () {
    ($this->save)($this->creative, ['role' => UserRole::Management->value, 'department_id' => null]);

    expect($this->todo->fresh()->assignee_user_id)->toBeNull()
        ->and($this->creative->fresh()->department_id)->toBeNull();
});

it('does not treat a Team Lead who becomes a Creative in the same department as a transfer, but releases the lead', function () {
    ($this->save)($this->designLead, ['role' => UserRole::Creative->value, 'department_id' => $this->design->id]);

    expect($this->design->fresh()->team_lead_user_id)->toBeNull()
        ->and($this->designLead->fresh()->department_id)->toBe($this->design->id)
        ->and($this->designLead->notifications()->count())->toBe(0)
        ->and(AuditEvent::query()->where('event_type', 'department_transferred')->count())->toBe(0);
});

it('keeps tasks when a Freelancer is given no department and no department changes', function () {
    ($this->save)($this->freelancer, ['department_id' => $this->design->id]);

    expect($this->freelancer->fresh()->department_id)->toBeNull();
});

it('gives a Creative a department without releasing their tasks, since nothing left a department', function () {
    $newcomer = User::factory()->create(['role' => UserRole::Creative, 'department_id' => null]);
    $loose = Task::factory()->for($this->project)->assignedTo($newcomer)->create(['title' => 'Loose task']);

    ($this->save)($newcomer, ['department_id' => $this->video->id]);

    expect($newcomer->fresh()->department_id)->toBe($this->video->id)
        ->and($loose->fresh()->assignee_user_id)->toBe($newcomer->id)
        ->and(AuditEvent::query()->where('event_type', 'department_transferred')->count())->toBe(0);
});

it('releases the lead and sends no notice to anyone when the Team Lead moves themselves', function () {
    ($this->save)($this->designLead, ['department_id' => $this->video->id]);

    expect($this->design->fresh()->team_lead_user_id)->toBeNull()
        ->and($this->designLead->fresh()->department_id)->toBe($this->video->id)
        ->and($this->designLead->notifications()->count())->toBe(0)
        ->and(AuditEvent::query()->where('event_type', 'department_transferred')->where('subject_id', $this->designLead->id)->count())->toBe(1);
});

it('keeps the notice to the old Team Lead complete when a Creative moves out of a department, listing every released task', function () {
    ($this->save)($this->creative, ['department_id' => $this->video->id]);

    $notification = $this->designLead->notifications()->sole();

    expect($notification->type)->toBe(DepartmentTransferred::class)
        ->and($notification->data['unassigned_tasks'])->toEqualCanonicalizing(['Todo one', 'Blocked one', 'Progress one']);
});

it('rolls back the user change, the released tasks and the audit when the transfer fails', function () {
    $this->app->instance(TransferUserDepartment::class, new class extends TransferUserDepartment
    {
        public function handle(User $user, int $fromDepartmentId, User $actor): void
        {
            parent::handle($user, $fromDepartmentId, $actor);

            throw new RuntimeException('Notice channel failed');
        }
    });

    expect(fn () => ($this->save)($this->creative, ['department_id' => $this->video->id]))
        ->toThrow(RuntimeException::class, 'Notice channel failed');

    expect($this->creative->fresh()->department_id)->toBe($this->design->id)
        ->and($this->todo->fresh()->assignee_user_id)->toBe($this->creative->id)
        ->and($this->designLead->notifications()->count())->toBe(0)
        ->and(AuditEvent::query()->where('event_type', 'department_transferred')->count())->toBe(0)
        ->and(AuditEvent::query()->where('event_type', 'user_updated')->count())->toBe(0);
});

it('writes one transfer audit record with the released task ids and the department names', function () {
    ($this->save)($this->creative, ['department_id' => $this->video->id]);

    $audit = AuditEvent::query()->where('event_type', 'department_transferred')->sole();

    expect($audit->actor_user_id)->toBe($this->management->id)
        ->and($audit->subject_id)->toBe($this->creative->id)
        ->and($audit->details['from_department_id'])->toBe($this->design->id)
        ->and($audit->details['to_department_id'])->toBe($this->video->id)
        ->and($audit->details['unassigned_task_ids'])->toEqualCanonicalizing([$this->todo->id, $this->blocked->id, $this->inProgress->id]);
});
