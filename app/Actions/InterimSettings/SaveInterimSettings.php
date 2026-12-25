<?php

namespace App\Actions\InterimSettings;

use App\Enums\InterimSettingKey;
use App\Enums\RetainerWarningBasis;
use App\Models\AuditEvent;
use App\Models\InterimSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Saves the interim settings (R22). Each key that changes writes one audit record; unchanged keys are skipped.
 */
class SaveInterimSettings
{
    /**
     * @param  array<string, mixed>  $input
     */
    public function save(array $input, User $actor): void
    {
        Gate::forUser($actor)->authorize('update', InterimSetting::class);

        $input[InterimSettingKey::OvertimeEligibleRoles->value] ??= [];
        $roleOptions = array_map(fn ($role): string => $role->value, InterimSetting::OVERTIME_ELIGIBLE_ROLE_OPTIONS);

        $validated = Validator::make($input, [
            InterimSettingKey::OvertimeEligibleRoles->value => ['present', 'array'],
            InterimSettingKey::OvertimeEligibleRoles->value.'.*' => ['required', Rule::in($roleOptions)],
            InterimSettingKey::CountRejectedOvertimeTowardBudget->value => ['required', 'boolean'],
            InterimSettingKey::RetainerWarningBasis->value => ['required', Rule::enum(RetainerWarningBasis::class)],
        ])->validate();

        // Stored in option order, so the same selection always gives the same string.
        $selectedRoles = array_filter(
            $roleOptions,
            fn (string $role): bool => in_array($role, $validated[InterimSettingKey::OvertimeEligibleRoles->value], true),
        );

        $values = [
            InterimSettingKey::OvertimeEligibleRoles->value => implode(',', $selectedRoles),
            InterimSettingKey::CountRejectedOvertimeTowardBudget->value => filter_var(
                $validated[InterimSettingKey::CountRejectedOvertimeTowardBudget->value],
                FILTER_VALIDATE_BOOLEAN,
            ) ? '1' : '0',
            InterimSettingKey::RetainerWarningBasis->value => $validated[InterimSettingKey::RetainerWarningBasis->value],
        ];

        DB::transaction(function () use ($values, $actor): void {
            foreach ($values as $key => $value) {
                $previous = InterimSetting::valueFor(InterimSettingKey::from($key));

                if ($previous === $value) {
                    continue;
                }

                InterimSetting::query()->updateOrCreate(['key' => $key], [
                    'value' => $value,
                    'changed_by_user_id' => $actor->id,
                    'changed_at' => now(),
                ]);

                AuditEvent::record($actor, 'interim_setting_changed', InterimSetting::class, null, [
                    'key' => $key,
                    'from' => $previous,
                    'to' => $value,
                ]);
            }
        });
    }
}
