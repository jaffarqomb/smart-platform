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
}
