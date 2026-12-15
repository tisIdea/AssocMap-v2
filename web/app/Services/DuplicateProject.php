<?php

namespace App\Services;

use App\Models\Project;
use RuntimeException;

final class DuplicateProject extends RuntimeException
{
    public function __construct(public readonly Project $project)
    {
        parent::__construct('A project with this name and commodity already exists for the selected association.');
    }
}
