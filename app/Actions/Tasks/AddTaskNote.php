<?php

namespace App\Actions\Tasks;

use App\Models\AuditEvent;
use App\Models\Task;
use App\Models\TaskNote;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * Adds a short status note to a task (R7.1). Notes are short text, not a chat thread (R7 acceptance, intent).
 */
class AddTaskNote
{
    public const MAX_BODY_LENGTH = 500;

    public function handle(Task $task, mixed $body, User $actor): TaskNote
    {
        $text = $this->validatedBody($body);

        return DB::transaction(function () use ($task, $text, $actor): TaskNote {
            $stored = Task::query()->whereKey($task->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('addNote', $stored);

            $note = TaskNote::query()->create([
                'task_id' => $stored->id,
                'author_user_id' => $actor->id,
                'body' => $text,
            ]);

            AuditEvent::record($actor, 'task_note_added', Task::class, $stored->id, ['note_id' => $note->id]);

            return $note;
        });
    }

    private function validatedBody(mixed $body): string
    {
        $validated = Validator::make(['body' => is_string($body) ? trim($body) : $body], [
            'body' => ['required', 'string', 'max:'.self::MAX_BODY_LENGTH],
        ])->validate();

        return $validated['body'];
    }
}
