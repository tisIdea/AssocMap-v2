<?php

namespace App\Services;

enum HarvestDistributionType
{
    case Sale;
    case Use;

    public function dateColumn(): string
    {
        return match ($this) {
            self::Sale => 'sale_date',
            self::Use => 'used_on',
        };
    }

    public function quantityColumn(): string
    {
        return match ($this) {
            self::Sale => 'quantity_sold',
            self::Use => 'quantity_used',
        };
    }
}
