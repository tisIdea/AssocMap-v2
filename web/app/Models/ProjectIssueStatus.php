<?php

namespace App\Models;

enum ProjectIssueStatus: string
{
    case Open = 'open';
    case Resolved = 'resolved';
}
