<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class MembershipClaim extends Model
{
    use HasFullName, HasUuids;

    protected $fillable = ['first_name', 'middle_name', 'last_name'];
}
