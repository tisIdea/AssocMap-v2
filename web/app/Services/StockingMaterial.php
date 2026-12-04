<?php

namespace App\Services;

enum StockingMaterial: string
{
    case Fingerlings = 'fingerlings';
    case SeaweedPropagules = 'seaweed_propagules';

    public static function formValue(mixed $value): mixed
    {
        return match ($value) {
            'seedlings', 'seaweed_seedlings' => self::SeaweedPropagules->value,
            default => $value,
        };
    }

    public function storageValue(): string
    {
        return match ($this) {
            self::Fingerlings => $this->value,
            self::SeaweedPropagules => 'seaweed_seedlings',
        };
    }

    public static function deliveryLabel(string $item): string
    {
        return str_ireplace('seaweed seedlings', 'Seaweed propagules', $item);
    }
}
