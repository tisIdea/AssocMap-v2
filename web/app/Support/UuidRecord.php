<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Str;

final class UuidRecord
{
    public static function insert(Builder $query, array $attributes): string
    {
        $id = (string) Str::uuid7();
        $query->insert(['id' => $id] + $attributes);

        return $id;
    }
}
