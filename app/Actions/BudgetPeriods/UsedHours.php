<?php

namespace App\Actions\BudgetPeriods;

use App\Models\BudgetPeriod;

/**
 * Hours logged against a period, counted with their rounded hours (R8.5). Step 6 (time entries) fills this in.
 * shortcut: returns zero until time entries exist, so roll-over assumes nothing was used; replace with a sum over time entries in step 6.
 */
class UsedHours
{
    public function forPeriod(BudgetPeriod $period): string
    {
        return '0.00';
    }
}
