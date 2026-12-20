<?php

namespace App\Models;

enum ProjectStatus: string
{
    case NotStarted = 'Not Started';
    case Ongoing = 'Ongoing';
    case Suspended = 'Suspended';
    case Completed = 'Completed';
}
