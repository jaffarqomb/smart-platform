<?php

namespace App\Actions\Tasks;

use App\Models\AuditEvent;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Sets or clears a task's assignee (R7.2, R7.3, R7.5). The task and the assignee are re-read under lock before the check.
 */
class AssignTask
{
    public function handle(Task $task, mixed $assigneeId, User $actor): Task
    {
        $requested = $this->validatedAssigneeId($assigneeId);

        return DB::transaction(function () use ($task, $requested, $actor): Task {
            $stored = Task::query()->whereKey($task->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('assign', $stored);

            $assignee = $requested === null ? null : User::query()->whereKey($requested)->lockForUpdate()->firstOrFail();
            $violation = TaskAssignmentRule::violation($stored->department_id, $assignee);
            if ($violation !== null) {
                throw ValidationException::withMessages(['assignee_user_id' => $violation]);
            }

            if ($stored->assignee_user_id === $requested) {
                return $stored;
            }

            $from = $stored->assignee_user_id;
            $stored->forceFill(['assignee_user_id' => $requested])->save();

            AuditEvent::record($actor, 'task_assigned', Task::class, $stored->id, [
                'from_user_id' => $from,
                'to_user_id' => $requested,
            ]);

            return $stored;
        });
    }

    private function validatedAssigneeId(mixed $assigneeId): ?int
    {
        $validated = Validator::make(['assignee_user_id' => $assigneeId], [
            'assignee_user_id' => ['nullable', 'integer', Rule::exists('users', 'id')],
        ])->validate();

        return isset($validated['assignee_user_id']) ? (int) $validated['assignee_user_id'] : null;
    }
}
