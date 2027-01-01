<?php

namespace App\Models;

final readonly class ProjectRecordVisibility
{
    public function __construct(
        public string $relation,
        public ?AssociationPosition $memberPosition,
        public bool $adminOnly,
        public bool $staffOnly,
    ) {}
}
