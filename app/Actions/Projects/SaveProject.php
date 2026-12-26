<?php

namespace App\Actions\Projects;

use App\Actions\BudgetPeriods\BudgetPeriodInput;
use App\Actions\BudgetPeriods\CreateBudgetPeriod;
use App\Actions\BudgetPeriods\SaveBudgetPeriod;
use App\Enums\BudgetModel;
use App\Enums\ProjectStatus;
use App\Enums\UnusedHoursPolicy;
use App\Enums\UserRole;
use App\Models\AuditEvent;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Creates and edits projects (R4). Every write authorizes, validates at the boundary, and re-reads the locked row before
 * it compares or changes anything. Only Management may choose or change the Account Manager (D9).
 */
class SaveProject
{
    public function __construct(
        private CreateBudgetPeriod $createBudgetPeriod,
        private SaveBudgetPeriod $saveBudgetPeriod,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public function create(array $input, User $actor): Project
    {
        Gate::forUser($actor)->authorize('create', Project::class);

        $budgetModel = $this->budgetModelOf($input);
        if ($budgetModel === BudgetModel::Retainer) {
            $input['unused_hours_policy'] = $this->blankToNull($input['unused_hours_policy'] ?? null) ?? UnusedHoursPolicy::Expire->value;
        }

        $fields = $this->validatedFields($input, $actor, null);
        $periodFigures = BudgetPeriodInput::validate($input, $budgetModel);
        $periodDates = $this->firstPeriodDates($fields['budget_model'], $fields['deadline']);

        return DB::transaction(function () use ($fields, $periodFigures, $periodDates, $actor): Project {
            $project = Project::query()->create([
                'client_id' => $fields['client_id'],
                'account_manager_user_id' => $fields['account_manager_user_id'],
                'name' => $fields['name'],
                'budget_model' => $fields['budget_model'],
                'deadline' => $fields['deadline'],
                'status' => ProjectStatus::Active,
                'completed_at' => null,
            ]);

            $this->createBudgetPeriod->create($project, $periodDates + $periodFigures, $actor);

            AuditEvent::record($actor, 'project_created', Project::class, $project->id, [
                ...$this->auditState($project),
                'budget_model' => $project->budget_model->value,
                'status' => ProjectStatus::Active->value,
            ]);

            return $project;
        });
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function update(Project $project, array $input, User $actor): Project
    {
        return DB::transaction(function () use ($project, $input, $actor): Project {
            $stored = Project::query()->whereKey($project->id)->lockForUpdate()->firstOrFail();
            // The page may have been opened before another save changed the Account Manager or the actor's role.
            Gate::forUser($actor)->authorize('update', $stored);

            $fields = $this->validatedFields($input, $actor, $stored);
            $before = $this->auditState($stored);
            $completedAt = $this->completedAt($stored, $fields['status']);

            $stored->forceFill([
                'name' => $fields['name'],
                'client_id' => $fields['client_id'],
                'deadline' => $fields['deadline'],
                'status' => $fields['status'],
                'account_manager_user_id' => $fields['account_manager_user_id'],
                'completed_at' => $completedAt,
            ])->save();

            if ($stored->budget_model === BudgetModel::FixedFee && $before['deadline'] !== $fields['deadline']) {
                $period = $stored->budgetPeriods()->orderBy('period_start')->lockForUpdate()->first();
                if ($period !== null) {
                    $this->saveBudgetPeriod->alignEnd($period, Carbon::parse($fields['deadline']), $actor);
                }
            }

            $changes = $this->changes($before, $this->auditState($stored));
            if ($changes !== []) {
                AuditEvent::record($actor, 'project_updated', Project::class, $stored->id, ['changes' => $changes]);
            }

            return $stored;
        });
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{name: string, client_id: int, budget_model: BudgetModel, deadline: string, status: ProjectStatus|null, account_manager_user_id: int}
     */
    private function validatedFields(array $input, User $actor, ?Project $stored): array
    {
        $input = array_map(fn (mixed $value): mixed => $this->blankToNull($value), $input);
        $isCreate = $stored === null;

        $validated = Validator::make($input, [
            'client_id' => ['required', 'integer', Rule::exists('clients', 'id')],
            'name' => ['required', 'string', 'max:255'],
            'budget_model' => ['required', Rule::enum(BudgetModel::class)],
            'deadline' => ['required', 'date_format:Y-m-d', $isCreate ? 'after_or_equal:'.Date::now()->toDateString() : 'date'],
            'status' => $isCreate ? ['prohibited'] : ['required', Rule::enum(ProjectStatus::class)],
            'account_manager_user_id' => $actor->role === UserRole::Management
                ? ['required', 'integer', Rule::exists('users', 'id')]
                : ['nullable', 'integer'],
        ])->validate();

        $budgetModel = BudgetModel::from($validated['budget_model']);
        if ($stored !== null && $stored->budget_model !== $budgetModel) {
            throw ValidationException::withMessages(['budget_model' => 'The budget model cannot change after a project is created.']);
        }

        return [
            'name' => $validated['name'],
            'client_id' => (int) $validated['client_id'],
            'budget_model' => $budgetModel,
            'deadline' => $validated['deadline'],
            'status' => isset($validated['status']) ? ProjectStatus::from($validated['status']) : null,
            'account_manager_user_id' => $this->accountManagerFor($validated['account_manager_user_id'] ?? null, $actor, $stored),
        ];
    }

    /**
     * Management picks an Account Manager from the eligible roles. Anyone else keeps the current one, and a different value is refused.
     */
    private function accountManagerFor(mixed $requested, User $actor, ?Project $stored): int
    {
        if ($actor->role !== UserRole::Management) {
            $current = $stored?->account_manager_user_id ?? $actor->id;

            if ($requested !== null && (int) $requested !== $current) {
                throw ValidationException::withMessages([
                    'account_manager_user_id' => 'Only Management can choose or change the account manager.',
                ]);
            }

            return $current;
        }

        if ($requested === null) {
            throw ValidationException::withMessages(['account_manager_user_id' => 'Choose an account manager.']);
        }

        $manager = User::query()->find((int) $requested);
        if ($manager === null || ! $manager->role->canBeProjectAccountManager()) {
            throw ValidationException::withMessages([
                'account_manager_user_id' => 'The account manager must be an Account Manager or a Management user.',
            ]);
        }

        return $manager->id;
    }

    /**
     * A fixed-fee period runs from today to the deadline. A retainer's first period is the current calendar month.
     *
     * @return array{period_start: string, period_end: string}
     */
    private function firstPeriodDates(BudgetModel $budgetModel, string $deadline): array
    {
        $today = Date::now();

        if ($budgetModel === BudgetModel::FixedFee) {
            return ['period_start' => $today->toDateString(), 'period_end' => $deadline];
        }

        return [
            'period_start' => $today->startOfMonth()->toDateString(),
            'period_end' => $today->endOfMonth()->toDateString(),
        ];
    }

    /**
     * Completing a project stamps the time; reopening clears it. Moving to archived keeps the earlier stamp.
     */
    private function completedAt(Project $stored, ?ProjectStatus $status): mixed
    {
        return match ($status) {
            ProjectStatus::Complete => $stored->status === ProjectStatus::Complete ? $stored->completed_at : now(),
            ProjectStatus::Active => null,
            default => $stored->completed_at,
        };
    }

    /**
     * @return array{name: string, client_id: int, deadline: string, status: string, account_manager_user_id: int}
     */
    private function auditState(Project $project): array
    {
        return [
            'name' => $project->name,
            'client_id' => $project->client_id,
            'deadline' => $project->deadline->toDateString(),
            'status' => $project->status->value,
            'account_manager_user_id' => $project->account_manager_user_id,
        ];
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array<string, array{from: mixed, to: mixed}>
     */
    private function changes(array $before, array $after): array
    {
        $changes = [];
        foreach ($after as $field => $value) {
            if ($before[$field] !== $value) {
                $changes[$field] = ['from' => $before[$field], 'to' => $value];
            }
        }

        return $changes;
    }

    private function budgetModelOf(array $input): BudgetModel
    {
        $value = $input['budget_model'] ?? null;

        return (is_string($value) ? BudgetModel::tryFrom($value) : null) ?? BudgetModel::FixedFee;
    }

    private function blankToNull(mixed $value): mixed
    {
        return $value === '' ? null : $value;
    }
}
