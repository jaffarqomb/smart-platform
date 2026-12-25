<?php

namespace App\Actions\Departments;

use App\Enums\UserRole;
use App\Models\AuditEvent;
use App\Models\Department;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Creates a department, and renames it or sets its Team Lead (R3.1). A department is created without a lead, so the first
 * Team Lead is added afterwards: the lead must already belong to the department, which avoids a circular step.
 */
class SaveDepartment
{
    public function create(string $name, User $actor): Department
    {
        Gate::forUser($actor)->authorize('create', Department::class);

        $validated = Validator::make(['name' => $name], [
            'name' => ['required', 'string', 'max:255', Rule::unique('departments', 'name')],
        ])->validate();

        return DB::transaction(function () use ($validated, $actor): Department {
            $department = Department::query()->create(['name' => $validated['name']]);

            AuditEvent::record($actor, 'department_created', Department::class, $department->id, [
                'name' => $department->name,
            ]);

            return $department;
        });
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function update(Department $department, array $input, User $actor): Department
    {
        Gate::forUser($actor)->authorize('update', $department);

        $validated = Validator::make($input, [
            'name' => ['required', 'string', 'max:255', Rule::unique('departments', 'name')->ignore($department->id)],
            'team_lead_user_id' => ['nullable', 'integer', Rule::exists('users', 'id')],
        ])->validate();

        $leadId = isset($validated['team_lead_user_id']) ? (int) $validated['team_lead_user_id'] : null;

        return DB::transaction(function () use ($department, $validated, $leadId, $actor): Department {
            Department::lockAll();
            // The page may have loaded this department before another admin's save: use the stored values.
            $department->refresh();

            if ($leadId !== null) {
                $this->ensureEligibleLead($department, $leadId);
            }

            $before = ['name' => $department->name, 'team_lead_user_id' => $department->team_lead_user_id];

            $department->forceFill(['name' => $validated['name'], 'team_lead_user_id' => $leadId])->save();

            $changes = [];
            foreach (['name', 'team_lead_user_id'] as $field) {
                $after = $department->{$field};
                if ($before[$field] !== $after) {
                    $changes[$field] = ['from' => $before[$field], 'to' => $after];
                }
            }

            if ($changes !== []) {
                AuditEvent::record($actor, 'department_updated', Department::class, $department->id, ['changes' => $changes]);
            }

            return $department;
        });
    }

    /**
     * The lead must be a Team Lead of this department, and may lead no other department (R3.1, R3.2).
     */
    private function ensureEligibleLead(Department $department, int $leadId): void
    {
        $lead = User::query()->find($leadId);

        if ($lead?->role !== UserRole::TeamLead || $lead->department_id !== $department->id) {
            throw ValidationException::withMessages([
                'team_lead_user_id' => 'The Team Lead must be a Team Lead in this department.',
            ]);
        }

        $leadsAnotherDepartment = Department::query()
            ->where('team_lead_user_id', $leadId)
            ->whereKeyNot($department->id)
            ->exists();

        if ($leadsAnotherDepartment) {
            throw ValidationException::withMessages([
                'team_lead_user_id' => 'This person already leads another department.',
            ]);
        }
    }
}
