<?php

namespace App\Models;

enum ProjectHarvestKind: string
{
    case Partial = 'partial';
    case Final = 'final';
}
