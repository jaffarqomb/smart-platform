<?php

namespace App\Console\Commands;

use App\Actions\BudgetPeriods\CreateCurrentRetainerPeriod;
use App\Models\Project;
use Illuminate\Console\Command;
use Throwable;

/**
 * Daily: creates the current month's period for each active retainer. One failing project is reported and skipped (R5.6).
 */
class CreateRetainerPeriods extends Command
{
    protected $signature = 'retainers:create-monthly-periods';

    protected $description = 'Create the current month budget period for each active retainer that does not have one';

    public function handle(CreateCurrentRetainerPeriod $createCurrentRetainerPeriod): int
    {
        $failed = 0;

        foreach (Project::query()->activeRetainers()->orderBy('id')->pluck('id') as $projectId) {
            try {
                $createCurrentRetainerPeriod->handle($projectId);
            } catch (Throwable $exception) {
                report($exception);
                $this->error("Project {$projectId}: {$exception->getMessage()}");
                $failed++;
            }
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
