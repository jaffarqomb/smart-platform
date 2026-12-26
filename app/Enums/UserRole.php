<?php

namespace App\Enums;

enum UserRole: string
{
    case Management = 'management';
    case AccountManager = 'account_manager';
    case TeamLead = 'team_lead';
    case Creative = 'creative';
    case FinanceHr = 'finance_hr';
    case Freelancer = 'freelancer';

    /**
     * Creatives and Team Leads belong to exactly one department (R3.2).
     */
    public function requiresDepartment(): bool
    {
        return in_array($this, [self::Creative, self::TeamLead], true);
    }

    /**
     * Full-time status is only meaningful for Creatives (D33).
     */
    public function allowsFullTime(): bool
    {
        return $this === self::Creative;
    }

    /**
     * Roles that see every project, its dates and its status (R4, section 4.1). Other roles see only projects their tasks reach (section 4.2).
     */
    public function seesEveryProject(): bool
    {
        return in_array($this, [self::Management, self::AccountManager, self::FinanceHr], true);
    }

    /**
     * A project's Account Manager must hold one of these roles (D9).
     */
    public function canBeProjectAccountManager(): bool
    {
        return in_array($this, [self::Management, self::AccountManager], true);
    }
}
