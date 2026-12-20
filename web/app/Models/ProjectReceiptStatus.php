<?php

namespace App\Models;

enum ProjectReceiptStatus: string
{
    case NotReceived = 'not_received';
    case Received = 'received';
    case PartiallyReceived = 'partially_received';
    case FullyReceived = 'fully_received';
    case ExcessReceived = 'excess_received';
}
