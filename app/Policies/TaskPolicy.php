<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;

/**
 * Section 4.1 and R7. Visibility is the Task::visibleTo scope; the other abilities compare attributes of the locked row the
 * action re-reads. Account Managers change tasks only on projects they own; Management changes any task (R7.3).
 */
class TaskPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role !== UserRole::FinanceHr;
    }

    public function view(User $user, Task $task): bool
    {
        return Task::query()->visibleTo($user)->whereKey($task->id)->exists();
    }

    /**
     * Estimated hours, external link, notes and the assignee's name. Overseers see all; a Team Lead sees their department's;
     * a Creative or Freelancer sees these on their own tasks only (R17.4, R17.5). Colleagues' estimates stay hidden.
     */
    public function viewDetails(User $user, Task $task): bool
    {
        if ($this->isOverseer($user)) {
            return true;
        }

        if ($user->role === UserRole::TeamLead) {
            return $this->isOwnDepartmentTask($user, $task);
        }

        return in_array($user->role, [UserRole::Creative, UserRole::Freelancer], true) && $task->assignee_user_id === $user->id;
    }

    /**
     * A Team Lead creates a helper task only under their own department, on a project they can already see (R7.3, R7.5).
     */
    public function create(User $user, Project $project, ?int $departmentId): bool
    {
        if ($user->role === UserRole::Management) {
            return true;
        }

        if ($user->role === UserRole::AccountManager) {
            return $project->isOwnedBy($user);
        }

        return $user->role === UserRole::TeamLead
            && $user->department_id !== null
            && $departmentId === $user->department_id
            && Project::query()->visibleTo($user)->whereKey($project->id)->exists();
    }

    public function assign(User $user, Task $task): bool
    {
        return $this->canChange($user, $task);
    }

    public function updateStatus(User $user, Task $task): bool
    {
        if ($user->role === UserRole::Creative) {
            return $task->assignee_user_id === $user->id;
        }

        return $this->canChange($user, $task);
    }

    /**
     * A department task with no assignee may be taken by anyone in that department (D5). Assigned tasks are never taken over.
     */
    public function take(User $user, Task $task): bool
    {
        return in_array($user->role, [UserRole::Creative, UserRole::TeamLead], true)
            && $user->department_id !== null
            && $task->department_id === $user->department_id
            && $task->assignee_user_id === null;
    }

    /**
     * Notes follow the status rule, and the assigned Freelancer may also add a note to their own task (D21, S14).
     */
    public function addNote(User $user, Task $task): bool
    {
        if ($user->role === UserRole::Freelancer) {
            return $task->assignee_user_id === $user->id;
        }

        return $this->updateStatus($user, $task);
    }

    private function isOverseer(User $user): bool
    {
        return in_array($user->role, [UserRole::Management, UserRole::AccountManager], true);
    }

    private function isOwnDepartmentTask(User $user, Task $task): bool
    {
        return $user->department_id !== null && $task->department_id === $user->department_id;
    }

    private function canChange(User $user, Task $task): bool
    {
        if ($user->role === UserRole::Management) {
            return true;
        }

        if ($user->role === UserRole::AccountManager) {
            return $task->project->isOwnedBy($user);
        }

        return $user->role === UserRole::TeamLead && $this->isOwnDepartmentTask($user, $task);
    }
}
