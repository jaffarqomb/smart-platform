<?php

namespace App\Enums;

enum ProjectStatus: string
{
    case Active = 'active';
    case Complete = 'complete';
    case Archived = 'archived';
}
