<?php

namespace App\Enums;

enum InterimSettingKey: string
{
    case OvertimeEligibleRoles = 'overtime_eligible_roles';
    case CountRejectedOvertimeTowardBudget = 'count_rejected_overtime_toward_budget';
    case RetainerWarningBasis = 'retainer_warning_basis';

    /**
     * The value used while no row is stored for this key. Stored values are strings.
     */
    public function defaultValue(): string
    {
        return match ($this) {
            self::OvertimeEligibleRoles => UserRole::Creative->value,
            self::CountRejectedOvertimeTowardBudget => '1',
            self::RetainerWarningBasis => RetainerWarningBasis::TotalWithRollover->value,
        };
    }

    /**
     * The label shown on the settings screen, marked as interim until the open question is answered.
     */
    public function label(): string
    {
        return match ($this) {
            self::OvertimeEligibleRoles => 'Overtime-eligible roles (interim, Q5)',
            self::CountRejectedOvertimeTowardBudget => 'Count rejected overtime toward the budget (interim, Q8)',
            self::RetainerWarningBasis => 'Retainer warning basis (interim, Q29)',
        };
    }
}
