<?php

namespace App\Enums;

enum BudgetModel: string
{
    case FixedFee = 'fixed_fee';
    case Retainer = 'retainer';
}
