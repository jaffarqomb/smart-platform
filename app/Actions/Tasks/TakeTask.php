<?php

namespace App\Actions\Tasks;

use App\Models\AuditEvent;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * A person in a department takes an unassigned department task, which makes them its assignee (D5). Assigned tasks are never taken over.
 */
class TakeTask
{
    public function handle(Task $task, User $actor): Task
    {
        return DB::transaction(function () use ($task, $actor): Task {
            $stored = Task::query()->whereKey($task->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('take', $stored);

            $stored->forceFill(['assignee_user_id' => $actor->id])->save();

            AuditEvent::record($actor, 'task_assigned', Task::class, $stored->id, [
                'from_user_id' => null,
                'to_user_id' => $actor->id,
            ]);

            return $stored;
        });
    }
}
