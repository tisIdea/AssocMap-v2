<?php

namespace App\Services\Project;

use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final readonly class SiteOperation
{
    public string $key;

    private string $fingerprint;

    public function __construct(string $key, array $values)
    {
        $this->key = strtolower($key);
        $this->fingerprint = hash('sha256', json_encode($values, JSON_THROW_ON_ERROR));
    }

    public function metadata(): array
    {
        return ['operation_key' => $this->key, 'request_fingerprint' => $this->fingerprint];
    }

    public function ensureMatches(string $fingerprint): void
    {
        if ($fingerprint !== $this->fingerprint) {
            throw new DomainRuleException('This operation key was already used with different values.', field: 'operation_key');
        }
    }

    public static function write(Closure $write, ?string $operationIndex): mixed
    {
        for ($attempt = 0; $attempt < 2; $attempt++) {
            try {
                return DB::transaction($write);
            } catch (UniqueConstraintViolationException $exception) {
                if ($operationIndex === null || ! str_contains($exception->errorInfo[2] ?? '', '"'.$operationIndex.'"')) {
                    throw $exception;
                }
                // Look up the winning row after rollback, with fresh authorization and locks.
            }
        }

        throw new DomainRuleException('This operation could not be replayed. Refresh and try again.');
    }
}
