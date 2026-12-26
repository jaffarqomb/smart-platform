<?php

namespace App\Actions\Tasks;

use App\Enums\TaskStatus;
use App\Models\AuditEvent;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Creates a task on a project (R7.1, R7.3, R7.5). Authorizes and validates every id the client sent, and re-reads the locked
 * project and assignee before it checks the department rule.
 */
class CreateTask
{
    /**
     * @param  array<string, mixed>  $input
     */
    public function handle(Project $project, array $input, User $actor): Task
    {
        $data = $this->validated($input);

        return DB::transaction(function () use ($project, $data, $actor): Task {
            $stored = Project::query()->whereKey($project->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('create', [Task::class, $stored, $data['department_id']]);

            $assignee = $this->lockedAssignee($data['assignee_user_id']);
            $violation = TaskAssignmentRule::violation($data['department_id'], $assignee);
            if ($violation !== null) {
                throw ValidationException::withMessages(['assignee_user_id' => $violation]);
            }

            $task = Task::query()->create([
                'project_id' => $stored->id,
                'department_id' => $data['department_id'],
                'assignee_user_id' => $assignee?->id,
                'created_by_user_id' => $actor->id,
                'title' => $data['title'],
                'external_link' => $data['external_link'],
                'planned_hours' => $data['planned_hours'],
                'due_date' => $data['due_date'],
                'status' => TaskStatus::Todo,
            ]);

            AuditEvent::record($actor, 'task_created', Task::class, $task->id, [
                'project_id' => $stored->id,
                'department_id' => $task->department_id,
                'assignee_user_id' => $task->assignee_user_id,
                'planned_hours' => $task->planned_hours,
                'due_date' => $task->due_date->toDateString(),
            ]);

            return $task;
        });
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{title: string, planned_hours: string, due_date: string, external_link: string|null, department_id: int|null, assignee_user_id: int|null}
     */
    private function validated(array $input): array
    {
        $input = array_map(fn (mixed $value): mixed => is_string($value) ? trim($value) : $value, $input);
        $input = array_map(fn (mixed $value): mixed => $value === '' ? null : $value, $input);

        $validated = Validator::make($input, [
            'title' => ['required', 'string', 'max:255'],
            'planned_hours' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:999.99'],
            'due_date' => ['required', 'date_format:Y-m-d'],
            'external_link' => ['nullable', 'string', 'url:http,https', 'max:2048'],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')],
            'assignee_user_id' => ['nullable', 'integer', Rule::exists('users', 'id')],
        ])->validate();

        return [
            'title' => $validated['title'],
            'planned_hours' => bcadd((string) $validated['planned_hours'], '0', 2),
            'due_date' => $validated['due_date'],
            'external_link' => $validated['external_link'] ?? null,
            'department_id' => isset($validated['department_id']) ? (int) $validated['department_id'] : null,
            'assignee_user_id' => isset($validated['assignee_user_id']) ? (int) $validated['assignee_user_id'] : null,
        ];
    }

    /**
     * The assignee's row is locked so a concurrent department transfer cannot change it between the check and the save.
     */
    private function lockedAssignee(?int $assigneeId): ?User
    {
        if ($assigneeId === null) {
            return null;
        }

        return User::query()->whereKey($assigneeId)->lockForUpdate()->firstOrFail();
    }
}
