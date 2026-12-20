<?php

namespace App\Models;

enum HarvestWeightBasis: string
{
    case Fresh = 'fresh';
    case Dry = 'dry';
}
