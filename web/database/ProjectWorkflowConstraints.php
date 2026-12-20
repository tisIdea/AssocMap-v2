<?php

use Illuminate\Support\Facades\DB;

final class ProjectWorkflowConstraints
{
    public static function driver(): string
    {
        $driver = DB::getDriverName();
        if (! in_array($driver, ['pgsql', 'sqlite'], true)) {
            throw new RuntimeException("Project workflow migrations require PostgreSQL or SQLite. Received {$driver}.");
        }

        return $driver;
    }

    public static function check(string $table, string $name, string $predicate): void
    {
        if (self::driver() === 'pgsql') {
            DB::statement("ALTER TABLE assocmap.{$table} ADD CONSTRAINT {$name} CHECK ({$predicate})");

            return;
        }

        // SQLite cannot add a table CHECK after creation.
        foreach (['INSERT', 'UPDATE'] as $operation) {
            $suffix = strtolower($operation);
            DB::unprepared("CREATE TRIGGER {$name}_{$suffix} BEFORE {$operation} ON {$table}
                WHEN NOT ({$predicate}) BEGIN SELECT RAISE(ABORT, '{$name}'); END");
        }
    }

    public static function fallback(string $table): void
    {
        $role = self::column('covered_role');
        $reason = self::column('fallback_reason');
        $present = self::nonBlank($reason);

        self::check($table, $table.'_fallback_check', "
            ({$role} IS NULL AND {$reason} IS NULL) OR ({$role} IS NOT NULL AND {$present})
        ");
    }

    public static function column(string $name): string
    {
        return self::driver() === 'sqlite' ? "NEW.{$name}" : $name;
    }

    public static function nonBlank(string $value): string
    {
        return self::driver() === 'pgsql'
            ? "({$value} IS NOT NULL AND {$value} ~ '[^[:space:]]')"
            : "({$value} IS NOT NULL AND length(trim({$value}, char(9, 10, 11, 12, 13, 32))) > 0)";
    }

    public static function finiteNumber(string $value): string
    {
        return self::driver() === 'pgsql'
            ? "{$value} < 'Infinity'::numeric"
            : "typeof({$value}) IN ('integer', 'real') AND {$value} < 1e999";
    }

    public static function positiveNumber(string $name): string
    {
        $column = self::column($name);
        $finite = self::finiteNumber($column);

        return "({$column} > 0 AND {$finite})";
    }

    public static function positiveWhole(string $value): string
    {
        return self::driver() === 'pgsql'
            ? "{$value} > 0"
            : "typeof({$value}) = 'integer' AND {$value} > 0";
    }

    public static function voidMarker(string $table): void
    {
        $at = self::column('voided_at');
        $by = self::column('voided_by');
        $reason = self::column('void_reason');
        $present = self::nonBlank($reason);

        self::check($table, $table.'_void_check', "
            ({$at} IS NULL AND {$by} IS NULL AND {$reason} IS NULL)
            OR ({$at} IS NOT NULL AND {$by} IS NOT NULL AND {$present})
        ");
    }
}
