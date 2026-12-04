<?php

namespace App\Services;

enum MembershipAcceptance: string
{
    case Automatic = 'automatic';
    case Manual = 'manual';
}
