<?php

namespace App\Enums;

enum RetainerWarningBasis: string
{
    case MonthOnly = 'month_only';
    case TotalWithRollover = 'total_with_rollover';
}
