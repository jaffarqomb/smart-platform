<?php

namespace App\Models;

use Database\Factories\TaskNoteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A short status note on a task (R7.1). Written only by AddTaskNote. It has no updated_at, so it is never edited.
 *
 * @property int $id
 * @property int $task_id
 * @property int $author_user_id
 * @property string $body
 * @property Carbon $created_at
 */
#[Fillable(['task_id', 'author_user_id', 'body'])]
class TaskNote extends Model
{
    /** @use HasFactory<TaskNoteFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Task, $this>
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_user_id');
    }
}
