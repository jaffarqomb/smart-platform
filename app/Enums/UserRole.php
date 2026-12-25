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
}
