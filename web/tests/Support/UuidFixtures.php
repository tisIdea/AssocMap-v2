<?php

namespace Tests\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Str;

final class UuidFixtures
{
    public static function insert(Builder $query, array $rows): bool
    {
        $rows = array_is_list($rows) ? $rows : [$rows];

        return $query->insert(array_map(
            fn (array $row) => $row + ['id' => (string) Str::uuid7()],
            $rows,
        ));
    }
}
