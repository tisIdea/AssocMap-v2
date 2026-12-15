<?php

namespace App\Services;

final readonly class ProjectInputReceiptChange
{
    public function __construct(
        public string $inputId,
        public array $data,
        public ?string $receiptId = null,
    ) {}
}
