<?php

namespace App\Actions\Users;

use App\Enums\TaskStatus;
use App\Models\AuditEvent;
use App\Models\Department;
use App\Models\Task;
use App\Models\User;
use App\Notifications\DepartmentTransferred;

/**
 * R7.6. Runs inside SaveUser's transaction, after the user's new department is saved. Incomplete tasks the person held in the
 * old department lose their assignee and stay in its queue. Done tasks are left alone. The old Team Lead gets an in-app notice (D14).
 */
class TransferUserDepartment
{
    public function handle(User $user, int $fromDepartmentId, User $actor): void
    {
        $unassigned = Task::query()
            ->where('department_id', $fromDepartmentId)
            ->where('assignee_user_id', $user->id)
            ->where('status', '!=', TaskStatus::Done->value)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $unassigned->each(fn (Task $task): bool => $task->forceFill(['assignee_user_id' => null])->save());

        $fromDepartment = Department::query()->whereKey($fromDepartmentId)->firstOrFail();
        $toDepartment = $user->department_id === null ? null : Department::query()->whereKey($user->department_id)->first();

        AuditEvent::record($actor, 'department_transferred', User::class, $user->id, [
            'from_department_id' => $fromDepartment->id,
            'to_department_id' => $toDepartment?->id,
            'unassigned_task_ids' => $unassigned->modelKeys(),
        ]);

        $teamLead = $fromDepartment->team_lead_user_id === null ? null : User::query()->find($fromDepartment->team_lead_user_id);
        $teamLead?->notify(new DepartmentTransferred(
            $user->name,
            $fromDepartment->name,
            $toDepartment?->name,
            $unassigned->pluck('title')->values()->all(),
        ));
    }
}
