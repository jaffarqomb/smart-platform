<?php

namespace App\Enums;

enum UnusedHoursPolicy: string
{
    case Expire = 'expire';
    case RollOver = 'roll_over';
}
