<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class AssociationRegistrationReference extends Model
{
    use HasUuids;

    public const AGENCIES = ['DOLE', 'SEC', 'CDA'];
}
