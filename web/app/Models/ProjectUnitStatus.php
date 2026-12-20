<?php

namespace App\Models;

enum ProjectUnitStatus: string
{
    case Planned = 'planned';
    case Ready = 'ready';
    case Inactive = 'inactive';
}
