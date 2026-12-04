<?php

namespace App\Services;

final readonly class ProjectScheduleChange
{
    public function __construct(
        public ProjectActivityType $type,
        public array $data,
        public ?string $id = null,
    ) {}

    public function status(): string
    {
        return $this->data['status'] ?? 'completed';
    }

    public function completionDate(): ?string
    {
        return $this->data[$this->type->completionDateColumn()] ?? null;
    }
}
