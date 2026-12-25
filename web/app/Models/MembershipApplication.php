<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class MembershipApplication extends Model
{
    use HasFullName, HasUuids;

    public $timestamps = false;

    protected $fillable = ['first_name', 'middle_name', 'last_name', 'suffix'];

    protected $hidden = ['distinct_identity_review'];
}
