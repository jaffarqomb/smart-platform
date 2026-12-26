<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Project;
use App\Models\User;

/**
 * Section 4.1 and 4.2. Ownership is the project's Account Manager AND a current Account Manager or Management role,
 * so someone who moves to another role loses edit and BHD access at once (R4.5, R17.1, D9).
 *
 * Step 4 extends viewAny and view for Team Leads, Creatives and Freelancers through their tasks.
 */
class ProjectPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role->seesEveryProject();
    }

    public function view(User $user, Project $project): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->role->canBeProjectAccountManager();
    }

    public function update(User $user, Project $project): bool
    {
        return $user->role === UserRole::Management || $project->isOwnedBy($user);
    }

    /**
     * BHD values: Management and Finance/HR see all; the owning Account Manager sees their own (R17.1).
     */
    public function viewBhd(User $user, Project $project): bool
    {
        return in_array($user->role, [UserRole::Management, UserRole::FinanceHr], true) || $project->isOwnedBy($user);
    }

    /**
     * Hour budgets: Management and Account Managers see all projects. Finance/HR sees approved totals only, and none exist yet (R17.2).
     */
    public function viewHourBudget(User $user, Project $project): bool
    {
        return in_array($user->role, [UserRole::Management, UserRole::AccountManager], true);
    }

    public function delete(User $user, Project $project): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
