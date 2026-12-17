<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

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

    public static function requireCommodityMatch(?string $commodity, ?string $stockType, string $field = 'stock_type'): void
    {
        $expected = match (strtolower($commodity ?? '')) {
            'milkfish', 'tilapia' => self::Fingerlings,
            'seaweed' => self::SeaweedPropagules,
            default => null,
        };
        if ($stockType !== null && $expected !== null && $expected->value !== self::formValue($stockType)) {
            throw ValidationException::withMessages([
                $field => 'Use fingerlings for milkfish or tilapia and seaweed propagules for seaweed.',
            ]);
        }
    }
}
