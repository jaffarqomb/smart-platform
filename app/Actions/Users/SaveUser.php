<?php

namespace App\Actions\Users;

use App\Enums\UserRole;
use App\Models\AuditEvent;
use App\Models\Department;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Creates and changes users' role, department and full-time status (R1.1, R3, D6, D7, D33).
 * These fields are never mass-assigned from a form: this action is the only writer.
 */
class SaveUser
{
    /**
     * @param  array<string, mixed>  $input
     */
    public function create(array $input, User $actor): User
    {
        Gate::forUser($actor)->authorize('create', User::class);
        $data = $this->validatedAssignment($input, null);

        return DB::transaction(function () use ($data, $actor): User {
            Department::lockAll();
            $this->ensureTeamLeadIsUniqueInDepartment($data, null);

            $user = new User;
            $user->forceFill([
                'name' => $data['name'],
                'email' => $data['email'],
                'role' => $data['role'],
                'department_id' => $data['department_id'],
                'is_full_time' => $data['is_full_time'],
                // Random and never shown: the person sets their own password through the emailed link (D27).
                'password' => Str::random(64),
            ])->save();

            AuditEvent::record($actor, 'user_created', User::class, $user->id, [
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role->value,
                'department_id' => $user->department_id,
                'is_full_time' => $user->is_full_time,
            ]);

            return $user;
        });
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function update(User $user, array $input, User $actor): User
    {
        Gate::forUser($actor)->authorize('update', $user);
        $data = $this->validatedAssignment($input, $user);

        return DB::transaction(function () use ($user, $data, $actor): User {
            Department::lockAll();
            // The page may have loaded this user before another admin's save: use the stored values.
            $user->refresh();
            $this->ensureTeamLeadIsUniqueInDepartment($data, $user);
            $this->ensureAnotherManagementUserRemains($user, $data['role']);

            $before = $this->snapshot($user);
            $this->releaseLeadIfIneligible($user, $data, $actor);

            $user->forceFill([
                'name' => $data['name'],
                'email' => $data['email'],
                'role' => $data['role'],
                'department_id' => $data['department_id'],
                'is_full_time' => $data['is_full_time'],
            ]);

            // A changed email must be verified again, as on the profile page.
            if ($user->isDirty('email')) {
                $user->email_verified_at = null;
            }

            $user->save();

            // R7.6: any change of department, including one that removes it, is a transfer, in this same transaction.
            if ($before['department_id'] !== null && $before['department_id'] !== $user->department_id) {
                app(TransferUserDepartment::class)->handle($user, $before['department_id'], $actor);
            }

            $changes = $this->changes($before, $this->snapshot($user));
            if ($changes !== []) {
                AuditEvent::record($actor, 'user_updated', User::class, $user->id, ['changes' => $changes]);
            }

            return $user;
        });
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{name: string, email: string, role: UserRole, department_id: int|null, is_full_time: bool}
     */
    private function validatedAssignment(array $input, ?User $existing): array
    {
        if (($input['role'] ?? null) instanceof UserRole) {
            $input['role'] = $input['role']->value;
        }
        $input['email'] = Str::lower(trim((string) ($input['email'] ?? '')));

        $validated = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($existing?->id)],
            'role' => ['required', Rule::enum(UserRole::class)],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')],
            'is_full_time' => ['nullable', 'boolean'],
        ])->validate();

        $role = UserRole::from($validated['role']);
        $departmentId = isset($validated['department_id']) ? (int) $validated['department_id'] : null;

        if ($role->requiresDepartment() && $departmentId === null) {
            throw ValidationException::withMessages(['department_id' => 'Creatives and Team Leads need a department.']);
        }

        return [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'role' => $role,
            // Roles without a department, and non-Creatives, have these fields cleared on save (audited as a change).
            'department_id' => $role->requiresDepartment() ? $departmentId : null,
            'is_full_time' => $role->allowsFullTime() && (bool) ($validated['is_full_time'] ?? false),
        ];
    }

    /**
     * @param  array{role: UserRole, department_id: int|null}  $data
     */
    private function ensureTeamLeadIsUniqueInDepartment(array $data, ?User $existing): void
    {
        if ($data['role'] !== UserRole::TeamLead) {
            return;
        }

        $otherTeamLeadExists = User::query()
            ->where('role', UserRole::TeamLead)
            ->where('department_id', $data['department_id'])
            ->when($existing, fn ($query) => $query->whereKeyNot($existing->id))
            ->exists();

        if ($otherTeamLeadExists) {
            throw ValidationException::withMessages(['role' => 'This department already has a Team Lead.']);
        }
    }

    /**
     * The last Management user cannot leave the role, or the panel would have no one to manage it (R1.1).
     */
    private function ensureAnotherManagementUserRemains(User $user, UserRole $newRole): void
    {
        if ($user->role !== UserRole::Management || $newRole === UserRole::Management) {
            return;
        }

        $managementUserIds = User::query()->where('role', UserRole::Management)->orderBy('id')->lockForUpdate()->pluck('id');

        if ($managementUserIds->count() <= 1) {
            throw ValidationException::withMessages(['role' => 'At least one Management user must remain.']);
        }
    }

    /**
     * A Team Lead who stops being the lead of their department clears that department's lead, in the same transaction.
     *
     * @param  array{role: UserRole, department_id: int|null}  $data
     */
    private function releaseLeadIfIneligible(User $user, array $data, User $actor): void
    {
        $department = $user->ledDepartment()->first();

        if ($department === null) {
            return;
        }

        $stillEligible = $data['role'] === UserRole::TeamLead && $data['department_id'] === $department->id;
        if ($stillEligible) {
            return;
        }

        $department->forceFill(['team_lead_user_id' => null])->save();

        AuditEvent::record($actor, 'department_updated', Department::class, $department->id, [
            'changes' => ['team_lead_user_id' => ['from' => $user->id, 'to' => null]],
            'reason' => 'the lead changed role or department',
        ]);
    }

    /**
     * @return array{name: string, email: string, role: string, department_id: int|null, is_full_time: bool}
     */
    private function snapshot(User $user): array
    {
        return [
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role->value,
            'department_id' => $user->department_id,
            'is_full_time' => (bool) $user->is_full_time,
        ];
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array<string, array{from: mixed, to: mixed}>
     */
    private function changes(array $before, array $after): array
    {
        $changes = [];
        foreach ($after as $field => $value) {
            if ($before[$field] !== $value) {
                $changes[$field] = ['from' => $before[$field], 'to' => $value];
            }
        }

        return $changes;
    }
}
