<?php

namespace App\Models;

enum ReceiptExcessStatus: string
{
    case Pending = 'pending';
    case Returned = 'returned';
    case Verified = 'verified';
    case Direct = 'direct';
    case Withdrawn = 'withdrawn';
}
