<?php

namespace App\Actions\BudgetPeriods;

use App\Models\BudgetPeriod;

/**
 * Planned hours of billed scope changes assigned to a period (R5.5, R6.3). Step 5 (scope changes) fills this in.
 * shortcut: returns zero until scope changes exist; replace with the sum of planned hours of billed scope changes in step 5.
 */
class BilledScopeHours
{
    public function forPeriod(BudgetPeriod $period): string
    {
        return '0.00';
    }
}
