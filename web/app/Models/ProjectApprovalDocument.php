<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProjectApprovalDocument extends Model
{
    public $timestamps = false;

    protected $hidden = ['storage_key'];

    protected function casts(): array
    {
        return [
            'uploaded_at' => 'datetime',
            'issue_date' => 'date',
        ];
    }
}
