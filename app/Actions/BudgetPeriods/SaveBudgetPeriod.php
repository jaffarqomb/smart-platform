<?php

namespace App\Actions\BudgetPeriods;

use App\Models\AuditEvent;
use App\Models\BudgetPeriod;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Changes a budget period's figures (R5.2, R5.3), and moves a fixed-fee period's end with its deadline (R5.1).
 */
class SaveBudgetPeriod
{
    /**
     * @param  array<string, mixed>  $input
     */
    public function update(BudgetPeriod $period, array $input, User $actor): BudgetPeriod
    {
        return DB::transaction(function () use ($period, $input, $actor): BudgetPeriod {
            // Project first, then period: the same order as project saves and the monthly task.
            $project = Project::query()->whereKey($period->project_id)->lockForUpdate()->firstOrFail();
            $stored = BudgetPeriod::query()->whereKey($period->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('update', $stored);

            $attributes = BudgetPeriodInput::validate($input, $project->budget_model);
            $before = $stored->editableState();
            $stored->forceFill($attributes)->save();

            $changes = $this->changes($before, $stored->editableState());
            if ($changes !== []) {
                AuditEvent::record($actor, 'budget_period_updated', BudgetPeriod::class, $stored->id, [
                    'project_id' => $project->id,
                    'changes' => $changes,
                ]);
            }

            return $stored;
        });
    }

    /**
     * A fixed-fee period runs to its project's deadline. The caller holds the project lock.
     */
    public function alignEnd(BudgetPeriod $period, Carbon $end, User $actor): void
    {
        $stored = BudgetPeriod::query()->whereKey($period->id)->lockForUpdate()->firstOrFail();
        $endDate = $end->toDateString();

        if ($stored->period_end->toDateString() === $endDate) {
            return;
        }

        if ($endDate < $stored->period_start->toDateString()) {
            throw ValidationException::withMessages(['deadline' => 'The deadline cannot be before the project period starts.']);
        }

        $before = $stored->period_end->toDateString();
        $stored->forceFill(['period_end' => $endDate])->save();

        AuditEvent::record($actor, 'budget_period_updated', BudgetPeriod::class, $stored->id, [
            'project_id' => $stored->project_id,
            'changes' => ['period_end' => ['from' => $before, 'to' => $endDate]],
        ]);
    }

    /**
     * @param  array<string, string|null>  $before
     * @param  array<string, string|null>  $after
     * @return array<string, array{from: string|null, to: string|null}>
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
}
