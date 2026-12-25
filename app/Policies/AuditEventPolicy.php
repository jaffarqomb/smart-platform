<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\AuditEvent;
use App\Models\User;

/**
 * Read-only for Management. Nobody, Management included, may create, change or delete a record (R18.2).
 */
class AuditEventPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role === UserRole::Management;
    }

    public function view(User $user, AuditEvent $auditEvent): bool
    {
        return $user->role === UserRole::Management;
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, AuditEvent $auditEvent): bool
    {
        return false;
    }

    public function delete(User $user, AuditEvent $auditEvent): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
