<?php

namespace App\Actions\Tasks;

use App\Enums\UserRole;
use App\Models\User;

/**
 * R7.5 (D4): a task with a department goes only to a Creative or Team Lead of that department. A task without one may go to
 * any Creative, Team Lead or Freelancer (R7.2). No other role holds a task.
 */
class TaskAssignmentRule
{
    /**
     * The reason an assignee may not hold a task, or null when they may.
     */
    public static function violation(?int $departmentId, ?User $assignee): ?string
    {
        if ($assignee === null) {
            return null;
        }

        if (! in_array($assignee->role, [UserRole::Creative, UserRole::TeamLead, UserRole::Freelancer], true)) {
            return 'Only Creatives, Team Leads and Freelancers can hold a task.';
        }

        if ($departmentId !== null && $assignee->department_id !== $departmentId) {
            return "The assignee must belong to the task's department.";
        }

        return null;
    }
}
