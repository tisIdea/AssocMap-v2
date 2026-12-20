<?php

namespace App\Models;

enum HarvestUsePurpose: string
{
    case Retained = 'retained';
    case Distributed = 'distributed';
    case Spoiled = 'spoiled';
}
