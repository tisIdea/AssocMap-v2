<?php

namespace App\Models;

enum CycleScheduleFlag: string
{
    case OnTrack = 'on_track';
    case HarvestDueSoon = 'harvest_due_soon';
    case HarvestDueToday = 'harvest_due_today';
    case Overdue = 'overdue';
    case NoSchedule = 'no_schedule';
}
