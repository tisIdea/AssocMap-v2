<?php

namespace App\Services;

final readonly class FieldOfficerInvitationToken
{
    public function __construct(#[\SensitiveParameter] private string $value) {}

    public static function issue(): self
    {
        return new self(bin2hex(random_bytes(32)));
    }

    public function hash(): string
    {
        return hash('sha256', $this->value);
    }

    public function routeParameters(): array
    {
        return ['token' => $this->value];
    }
}
