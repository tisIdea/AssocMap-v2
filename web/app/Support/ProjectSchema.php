<?php

namespace App\Support;

use Illuminate\Support\Facades\Schema;

final class ProjectSchema
{
    public static function available(): bool
    {
        $attributes = request()->attributes;
        if (! $attributes->has(self::class)) {
            $attributes->set(self::class, Schema::hasTable('projects'));
        }

        return $attributes->get(self::class);
    }
}
