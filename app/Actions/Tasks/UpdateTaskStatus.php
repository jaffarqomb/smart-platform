<?php

namespace App\Actions\Tasks;

use App\Enums\TaskStatus;
use App\Models\AuditEvent;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Changes a task's status (R7.1). A task reopened after a department transfer may hold an assignee who no longer fits its
 * department; that assignee is cleared in the same change, so R7.5 holds again (audited).
 */
class UpdateTaskStatus
{
    public function handle(Task $task, mixed $status, User $actor): Task
    {
        $next = $this->validatedStatus($status);

        return DB::transaction(function () use ($task, $next, $actor): Task {
            $stored = Task::query()->whereKey($task->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('updateStatus', $stored);

            $previous = $stored->status;
            $clearedAssigneeId = $this->assigneeToClear($stored, $previous, $next);

            if ($previous === $next && $clearedAssigneeId === null) {
                return $stored;
            }

            $stored->forceFill(['status' => $next, 'assignee_user_id' => $clearedAssigneeId !== null ? null : $stored->assignee_user_id])->save();

            AuditEvent::record($actor, 'task_status_changed', Task::class, $stored->id, [
                'status' => ['from' => $previous->value, 'to' => $next->value],
                ...($clearedAssigneeId !== null ? ['cleared_assignee_user_id' => $clearedAssigneeId] : []),
            ]);

            return $stored;
        });
    }

    /**
     * Only a reopened task can break R7.5: a done task keeps its assignee through a transfer (R7.6).
     */
    private function assigneeToClear(Task $stored, TaskStatus $previous, TaskStatus $next): ?int
    {
        if ($previous !== TaskStatus::Done || $next === TaskStatus::Done || $stored->assignee_user_id === null) {
            return null;
        }

        $assignee = User::query()->whereKey($stored->assignee_user_id)->lockForUpdate()->first();

        return TaskAssignmentRule::violation($stored->department_id, $assignee) === null ? null : $assignee->id;
    }

    private function validatedStatus(mixed $status): TaskStatus
    {
        $validated = Validator::make(['status' => $status], [
            'status' => ['required', Rule::enum(TaskStatus::class)],
        ])->validate();

        return TaskStatus::from($validated['status']);
    }
}
