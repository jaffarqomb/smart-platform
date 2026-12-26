<?php

use App\Actions\Tasks\AddTaskNote;
use App\Actions\Tasks\AssignTask;
use App\Actions\Tasks\CreateTask;
use App\Actions\Tasks\TakeTask;
use App\Actions\Tasks\TaskAssignmentRule;
use App\Actions\Tasks\UpdateTaskStatus;
use App\Concerns\ReportsValidationOnForm;
use App\Enums\TaskStatus;
use App\Enums\UserRole;
use App\Models\Department;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/*
 * Tasks on one project (S9, S13) or the viewer's own tasks across projects (S14). Every row comes from Task::rowFor, and every
 * action re-checks the task through the scope and the policy, so a task outside this board is not found.
 */
new class extends Component
{
    use ReportsValidationOnForm;

    #[Locked]
    public ?int $projectId = null;

    #[Locked]
    public bool $mine = false;

    /** New task fields (R7.1). Every id is checked again on the server. */
    public array $taskForm = [];

    /** Status note text, keyed by task id. */
    public array $noteDrafts = [];

    public function mount(?int $projectId = null, bool $mine = false): void
    {
        $this->authorize('viewAny', Task::class);

        if ($projectId !== null) {
            $this->authorize('view', Project::query()->findOrFail($projectId));
        }

        $this->projectId = $projectId;
        $this->mine = $mine;
        $this->resetTaskForm();
    }

    /**
     * @return list<array<string, mixed>>
     */
    #[Computed]
    public function tasks(): array
    {
        $viewer = auth()->user();
        $assignees = $this->assignees;

        return $this->scopedTasks()->get()->map(function (Task $task) use ($viewer, $assignees): array {
            $row = $task->rowFor($viewer);

            if ($row['can']['assign']) {
                $row['assignee_options'] = $assignees
                    ->filter(fn (User $user): bool => TaskAssignmentRule::violation($task->department_id, $user) === null)
                    ->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name])
                    ->values()
                    ->all();
            }

            return $row;
        })->all();
    }

    /**
     * Who may be assigned here. Team Leads see their own department only; other viewers without assigning rights see no list.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function assignees(): Collection
    {
        $viewer = auth()->user();

        $canAssign = in_array($viewer->role, [UserRole::Management, UserRole::AccountManager], true)
            || ($viewer->role === UserRole::TeamLead && $viewer->department_id !== null);

        if (! $canAssign) {
            return collect();
        }

        return User::query()
            ->whereIn('role', [UserRole::Creative, UserRole::TeamLead, UserRole::Freelancer])
            ->when($viewer->role === UserRole::TeamLead, fn (Builder $query) => $query->where('department_id', $viewer->department_id))
            ->orderBy('name')
            ->get(['id', 'name', 'role', 'department_id']);
    }

    /**
     * @return Collection<int, Department>
     */
    #[Computed]
    public function departments(): Collection
    {
        $viewer = auth()->user();

        return Department::query()
            ->when($viewer->role === UserRole::TeamLead, fn (Builder $query) => $query->whereKey($viewer->department_id))
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    #[Computed]
    public function canCreate(): bool
    {
        $project = $this->projectId === null ? null : Project::query()->find($this->projectId);

        return $project !== null && Gate::allows('create', [Task::class, $project, $this->defaultDepartmentId()]);
    }

    public function createTask(): void
    {
        try {
            app(CreateTask::class)->handle($this->project(), $this->taskForm, auth()->user());
        } catch (ValidationException $exception) {
            throw $this->asFormValidation($exception, 'taskForm');
        }

        $this->resetTaskForm();
        unset($this->tasks);
        Flux::toast(variant: 'success', text: __('Task created.'));
    }

    public function assignTask(int $taskId, ?string $assigneeId = null): void
    {
        $this->runRowAction(fn () => app(AssignTask::class)->handle($this->taskFor($taskId), $assigneeId ?: null, auth()->user()));
    }

    public function takeTask(int $taskId): void
    {
        $this->runRowAction(fn () => app(TakeTask::class)->handle($this->taskFor($taskId), auth()->user()));
    }

    public function updateStatus(int $taskId, string $status): void
    {
        $this->runRowAction(fn () => app(UpdateTaskStatus::class)->handle($this->taskFor($taskId), $status, auth()->user()));
    }

    public function addNote(int $taskId): void
    {
        $this->runRowAction(function () use ($taskId): void {
            app(AddTaskNote::class)->handle($this->taskFor($taskId), $this->noteDrafts[$taskId] ?? null, auth()->user());
            unset($this->noteDrafts[$taskId]);
        });
    }

    /**
     * Row-level failures are shown once, page-wide, because a row has no form of its own.
     */
    private function runRowAction(callable $action): void
    {
        try {
            $action();
        } catch (ValidationException $exception) {
            throw $this->asFormValidation($exception, 'page', []);
        }

        unset($this->tasks);
    }

    /**
     * Only tasks in this board's scope are reachable: a task of another project is not found (section 5).
     */
    private function taskFor(int $taskId): Task
    {
        return $this->scopedTasks()->whereKey($taskId)->firstOrFail();
    }

    private function scopedTasks(): Builder
    {
        $viewer = auth()->user();

        return Task::query()
            ->visibleTo($viewer)
            ->with(['project', 'department', 'assignee', 'notes.author'])
            ->when($this->projectId !== null, fn (Builder $query) => $query->where('project_id', $this->projectId))
            ->when($this->mine, fn (Builder $query) => $query->where('assignee_user_id', $viewer->id))
            ->orderBy('due_date')
            ->orderBy('id');
    }

    /**
     * A Team Lead creates tasks only for their own department, so the form is fixed to it (R7.3, R7.5).
     */
    private function defaultDepartmentId(): ?int
    {
        return auth()->user()->role === UserRole::TeamLead ? auth()->user()->department_id : null;
    }

    private function resetTaskForm(): void
    {
        $departmentId = $this->defaultDepartmentId();

        $this->taskForm = ['department_id' => $departmentId === null ? '' : (string) $departmentId];
    }

    private function project(): Project
    {
        $project = Project::query()->findOrFail($this->projectId);
        $this->authorize('view', $project);

        return $project;
    }
}; ?>

<div class="flex w-full flex-col gap-4">
    @error('page')
        <flux:callout variant="danger" icon="exclamation-triangle">{{ $message }}</flux:callout>
    @enderror

    @if ($this->canCreate)
        <form wire:submit="createTask" class="flex w-full max-w-2xl flex-col gap-4">
            <flux:card class="flex flex-col gap-4">
                <flux:heading size="md">{{ __('New task') }}</flux:heading>
                <flux:input wire:model="taskForm.title" :label="__('Title')" required />
                <flux:input type="number" step="0.01" min="0" wire:model="taskForm.planned_hours" :label="__('Planned hours')" required />
                <flux:input type="date" wire:model="taskForm.due_date" :label="__('Due date')" required />
                <flux:input type="url" wire:model="taskForm.external_link" :label="__('External link (optional, http or https)')" />
                <flux:select wire:model="taskForm.department_id" :label="__('Department')">
                    @if (auth()->user()->role !== UserRole::TeamLead)
                        <flux:select.option value="">{{ __('No department (one person)') }}</flux:select.option>
                    @endif
                    @foreach ($this->departments as $department)
                        <flux:select.option :value="$department->id">{{ $department->name }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model="taskForm.assignee_user_id" :label="__('Assign to (optional)')">
                    <flux:select.option value="">{{ __('Nobody yet') }}</flux:select.option>
                    @foreach ($this->assignees as $assignee)
                        <flux:select.option :value="$assignee->id">{{ $assignee->name }}</flux:select.option>
                    @endforeach
                </flux:select>
                <div>
                    <flux:button type="submit" variant="primary">{{ __('Create task') }}</flux:button>
                </div>
            </flux:card>
        </form>
    @endif

    @forelse ($this->tasks as $task)
        <flux:card class="flex flex-col gap-3" wire:key="task-{{ $task['id'] }}">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <flux:heading size="md">{{ $task['title'] }}</flux:heading>
                <flux:badge size="sm">{{ ucfirst(str_replace('_', ' ', $task['status'])) }}</flux:badge>
            </div>
            <flux:text>
                {{ __('Due') }} {{ $task['due_date'] }}@if ($mine) · {{ $task['project'] }}@endif
            </flux:text>

            @if (array_key_exists('planned_hours', $task))
                <flux:text>{{ __('Planned hours') }}: {{ $task['planned_hours'] }}</flux:text>
            @endif
            @if (array_key_exists('department', $task))
                <flux:text>{{ __('Department') }}: {{ $task['department'] ?? __('None') }}</flux:text>
            @endif
            @if (array_key_exists('assignee', $task))
                <flux:text>{{ __('Assigned to') }}: {{ $task['assignee'] ?? __('Nobody yet') }}</flux:text>
            @endif
            @if (! empty($task['external_link']))
                <flux:link href="{{ $task['external_link'] }}" target="_blank" rel="noopener noreferrer">{{ __('Open external files') }}</flux:link>
            @endif

            @if (array_key_exists('assignee_options', $task))
                <flux:select :label="__('Assignee')" wire:change="assignTask({{ $task['id'] }}, $event.target.value)">
                    <flux:select.option value="">{{ __('Nobody yet') }}</flux:select.option>
                    @foreach ($task['assignee_options'] as $option)
                        <flux:select.option :value="$option['id']">{{ $option['name'] }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif

            @if ($task['can']['take'])
                <div>
                    <flux:button size="sm" wire:click="takeTask({{ $task['id'] }})">{{ __('Take this task') }}</flux:button>
                </div>
            @endif

            @if ($task['can']['status'])
                <div class="flex flex-wrap gap-2">
                    @foreach (TaskStatus::cases() as $status)
                        <flux:button size="sm" :variant="$task['status'] === $status->value ? 'primary' : 'ghost'" wire:click="updateStatus({{ $task['id'] }}, '{{ $status->value }}')">
                            {{ ucfirst(str_replace('_', ' ', $status->value)) }}
                        </flux:button>
                    @endforeach
                </div>
            @endif

            @if (array_key_exists('notes', $task))
                <div class="flex flex-col gap-2">
                    @foreach ($task['notes'] as $note)
                        <flux:text size="sm">
                            {{ $note['body'] }}
                            <span class="text-zinc-500">· {{ $note['created_at'] }}@if (isset($note['author'])) · {{ $note['author'] }}@endif</span>
                        </flux:text>
                    @endforeach
                </div>
            @endif

            @if ($task['can']['note'])
                <form wire:submit="addNote({{ $task['id'] }})" class="flex flex-col gap-2">
                    <flux:textarea wire:model="noteDrafts.{{ $task['id'] }}" :label="__('Status note')" rows="2" />
                    <div>
                        <flux:button type="submit" size="sm">{{ __('Add note') }}</flux:button>
                    </div>
                </form>
            @endif
        </flux:card>
    @empty
        <flux:text>{{ __('No tasks yet.') }}</flux:text>
    @endforelse
</div>
