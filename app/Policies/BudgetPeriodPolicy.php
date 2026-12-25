<?php

namespace App\Policies;

use App\Models\BudgetPeriod;
use App\Models\User;

/**
 * A period is changed by whoever may update its project (section 4.1: Management and the owning Account Manager).
 */
class BudgetPeriodPolicy
{
    public function update(User $user, BudgetPeriod $budgetPeriod): bool
    {
        return app(ProjectPolicy::class)->update($user, $budgetPeriod->project);
    }

    public function delete(User $user, BudgetPeriod $budgetPeriod): bool
    {
        return false;
    }
}
