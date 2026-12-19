<?php

namespace App\Models;

trait HasFullName
{
    public function getFullNameAttribute(): string
    {
        $parts = array_map(
            fn (string $field): string => trim((string) ($this->getAttributes()[$field] ?? '')),
            ['first_name', 'middle_name', 'last_name', 'suffix'],
        );

        return implode(' ', array_filter($parts, fn (string $part): bool => $part !== ''));
    }
}
