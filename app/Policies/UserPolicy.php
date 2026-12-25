<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

/**
 * Management only (R1.1, section 4). Deletion is never offered: later steps attach history to these records.
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role === UserRole::Management;
    }

    public function view(User $user, User $model): bool
    {
        return $user->role === UserRole::Management;
    }

    public function create(User $user): bool
    {
        return $user->role === UserRole::Management;
    }

    public function update(User $user, User $model): bool
    {
        return $user->role === UserRole::Management;
    }

    public function delete(User $user, User $model): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
