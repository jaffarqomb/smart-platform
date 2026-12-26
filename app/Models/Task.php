<?php

namespace App\Models;

use App\Enums\TaskStatus;
use App\Enums\UserRole;
use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

/**
 * A unit of work on a project (R7). Written only by the task actions. The visibleTo scope is the one place that decides which
 * tasks a viewer sees; the detail rules are in TaskPolicy::viewDetails.
 *
 * @property int $id
 * @property int $project_id
 * @property int|null $department_id
 * @property int|null $assignee_user_id
 * @property int $created_by_user_id
 * @property string $title
 * @property string|null $external_link
 * @property string $planned_hours
 * @property Carbon $due_date
 * @property TaskStatus $status
 */
#[Fillable(['project_id', 'department_id', 'assignee_user_id', 'created_by_user_id', 'title', 'external_link', 'planned_hours', 'due_date', 'status'])]
class Task extends Model
{
    /** @use HasFactory<TaskFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => TaskStatus::class,
            'planned_hours' => 'decimal:2',
            'due_date' => 'date:Y-m-d',
        ];
    }

    /**
     * Tasks the viewer may see. Management and Account Managers see all; a Team Lead sees their department's tasks; a Creative
     * sees every task on a project they work on (R7.3, R17.4); a Freelancer sees only their own (R7.4). Finance/HR sees none.
     *
     * @param  Builder<Task>  $query
     */
    public function scopeVisibleTo(Builder $query, User $viewer): void
    {
        if (in_array($viewer->role, [UserRole::Management, UserRole::AccountManager], true)) {
            return;
        }

        if ($viewer->role === UserRole::TeamLead && $viewer->department_id !== null) {
            $query->where('department_id', $viewer->department_id);

            return;
        }

        if ($viewer->role === UserRole::Creative) {
            $query->whereIn('project_id', Project::query()->visibleTo($viewer)->select('id'));

            return;
        }

        if ($viewer->role === UserRole::Freelancer) {
            $query->where('assignee_user_id', $viewer->id);

            return;
        }

        $query->whereRaw('1 = 0');
    }

    /**
     * The fields a viewer may see on this task, shaped for a page. A field the viewer may not see is left out of the array,
     * never hidden in the view (section 5, R17.4, R17.5). Freelancers get no colleague names.
     *
     * @return array<string, mixed>
     */
    public function rowFor(User $viewer): array
    {
        $gate = Gate::forUser($viewer);
        $row = [
            'id' => $this->id,
            'title' => $this->title,
            'status' => $this->status->value,
            'due_date' => $this->due_date->toDateString(),
            'project' => $this->project->name,
            'can' => [
                'assign' => $gate->allows('assign', $this),
                'take' => $gate->allows('take', $this),
                'status' => $gate->allows('updateStatus', $this),
                'note' => $gate->allows('addNote', $this),
            ],
        ];

        if (! $gate->allows('viewDetails', $this)) {
            return $row;
        }

        $namesVisible = $viewer->role !== UserRole::Freelancer;

        $row += [
            'planned_hours' => $this->planned_hours,
            'external_link' => $this->external_link,
            'notes' => $this->notes->map(fn (TaskNote $note): array => array_filter([
                'body' => $note->body,
                'created_at' => $note->created_at->format('j M Y H:i'),
                'author' => $namesVisible ? $note->author->name : null,
            ], fn (mixed $value): bool => $value !== null))->values()->all(),
        ];

        if ($namesVisible) {
            $row += [
                'assignee_id' => $this->assignee_user_id,
                'assignee' => $this->assignee?->name,
                'department' => $this->department?->name,
            ];
        }

        return $row;
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_user_id');
    }

    /**
     * @return HasMany<TaskNote, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(TaskNote::class)->orderBy('id');
    }
}
