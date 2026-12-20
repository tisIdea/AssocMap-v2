<?php

namespace App\Models;

enum CycleYieldComparison: string
{
    case Above = 'above';
    case Met = 'met';
    case Below = 'below';
    case NoEstimate = 'no_estimate';
}
