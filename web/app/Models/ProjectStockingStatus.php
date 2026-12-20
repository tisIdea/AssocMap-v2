<?php

namespace App\Models;

enum ProjectStockingStatus: string
{
    case Unstocked = 'unstocked';
    case PartiallyStocked = 'partially_stocked';
    case FullyStocked = 'fully_stocked';
}
