<?php

namespace App\Models;

enum ProductionCycleStatus: string
{
    case Growing = 'growing';
    case Completed = 'completed';
    case Lost = 'lost';
    case Voided = 'voided';
}
