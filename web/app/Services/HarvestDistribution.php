<?php

namespace App\Services;

final readonly class HarvestDistribution
{
    public function __construct(
        public HarvestDistributionType $type,
        public string $harvestId,
        public array $data,
        public ?string $recordId,
    ) {}
}
