<?php

namespace App\Services;

final readonly class AssociationRosterApproval
{
    public function __construct(
        public array $previewRows,
        public array $approvedRows,
        public array $reviewedRows,
        public int|string|null $presidentRow,
    ) {}
}
