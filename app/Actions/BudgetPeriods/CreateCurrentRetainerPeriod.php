<?php

namespace App\Actions\BudgetPeriods;

use App\Enums\BudgetModel;
use App\Enums\ProjectStatus;
use App\Models\BudgetPeriod;
use App\Models\Project;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Creates the current calendar month's period for an active retainer if it is missing (R5.6, D32). Hours and roll-over
 * settings are copied from the latest earlier period; the BHD value is left empty. Safe to run twice, and in parallel.
 */
class CreateCurrentRetainerPeriod
{
    public function __construct(private CreateBudgetPeriod $createBudgetPeriod) {}

    /**
     * @return bool true when a period was created
     *
     * @throws RuntimeException when the retainer has no earlier period to copy from
     */
    public function handle(int $projectId): bool
    {
        return DB::transaction(function () use ($projectId): bool {
            $project = Project::query()->whereKey($projectId)->lockForUpdate()->firstOrFail();

            if ($project->budget_model !== BudgetModel::Retainer || $project->status !== ProjectStatus::Active) {
                return false;
            }

            // Month boundaries in Asia/Bahrain (the app timezone), so 21:30 UTC on 31 December is already January.
            $monthStart = Date::now()->startOfMonth();
            $monthStartDate = $monthStart->toDateString();

            if ($project->budgetPeriods()->whereDate('period_start', $monthStartDate)->exists()) {
                return false;
            }

            $earlier = $project->budgetPeriods()
                ->whereDate('period_start', '<', $monthStartDate)
                ->orderByDesc('period_start')
                ->first() ?? throw new RuntimeException("Retainer {$project->id} has no earlier period to copy hours from.");

            try {
                $this->createBudgetPeriod->create($project, [
                    'period_start' => $monthStartDate,
                    'period_end' => $monthStart->endOfMonth()->toDateString(),
                    'base_hours' => $earlier->base_hours,
                    'value_bhd' => null,
                    'unused_hours_policy' => $earlier->unused_hours_policy,
                    'rollover_cap_hours' => $earlier->rollover_cap_hours,
                    'rollover_expires_on' => $earlier->rollover_expires_on?->toDateString(),
                ], null);
            } catch (QueryException $exception) {
                // Another run inserted the month after our check: the month is done, which is the outcome we want.
                if (! BudgetPeriod::query()->where('project_id', $project->id)->whereDate('period_start', $monthStartDate)->exists()) {
                    throw $exception;
                }

                return false;
            }

            return true;
        });
    }
}
