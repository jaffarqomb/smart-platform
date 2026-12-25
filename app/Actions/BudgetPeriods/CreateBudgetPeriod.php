<?php

namespace App\Actions\BudgetPeriods;

use App\Models\AuditEvent;
use App\Models\BudgetPeriod;
use App\Models\Project;
use App\Models\User;

/**
 * Inserts one budget period and audits it. Shared by project creation and the monthly retainer task.
 * Callers hold the project's row lock inside their transaction.
 */
class CreateBudgetPeriod
{
    /**
     * @param  array<string, mixed>  $attributes  period_start, period_end and the figures from BudgetPeriodInput
     */
    public function create(Project $project, array $attributes, ?User $actor): BudgetPeriod
    {
        $period = BudgetPeriod::query()->create(['project_id' => $project->id] + $attributes);

        AuditEvent::record($actor, 'budget_period_created', BudgetPeriod::class, $period->id, [
            'project_id' => $project->id,
            'period_start' => $period->period_start->toDateString(),
            'period_end' => $period->period_end->toDateString(),
        ] + $period->editableState());

        return $period;
    }
}
