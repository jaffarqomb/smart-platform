<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\InterimSetting;
use App\Models\User;

/**
 * Management reads and changes interim settings; nobody creates or deletes a key (R22.1).
 */
class InterimSettingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role === UserRole::Management;
    }

    /**
     * Checked against the class when there is no single row to act on (the settings are a key-value table).
     */
    public function update(User $user, ?InterimSetting $setting = null): bool
    {
        return $user->role === UserRole::Management;
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function delete(User $user, InterimSetting $setting): bool
    {
        return false;
    }
}
