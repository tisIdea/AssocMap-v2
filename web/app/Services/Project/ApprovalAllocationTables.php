<?php

namespace App\Services\Project;

use App\Models\ProjectInputCategory;
use App\Services\StockingMaterial;
use Brick\Math\BigDecimal;

final class ApprovalAllocationTables
{
    public function columns(array $cells): array
    {
        $columns = [];
        foreach ($cells as $index => $cell) {
            $name = preg_replace('/\s*\([^)]*\)$/u', '', self::normalize($cell));
            $name = preg_replace('~\s*/\s*~u', '/', $name);
            $field = match ($name) {
                'item', 'item description', 'description', 'description/particular', 'description/particulars', 'particular', 'particulars', 'input' => 'item',
                'quantity', 'qty', 'qty.' => 'quantity',
                'quantity per beneficiary', 'qty per beneficiary', 'qty. per beneficiary', 'quantity per association' => 'per_beneficiary',
                'unit', 'units', 'uom', 'unit of measure' => 'unit',
                'unit price' => 'unit_price',
                'total price', 'total amount', 'total cost' => 'total_price',
                'association', 'association name', 'beneficiary', 'beneficiary association' => 'beneficiary',
                'production units', 'production unit count', 'number of units', 'no. of units' => 'production_units',
                default => null,
            };
            if ($field !== null) {
                if (isset($columns[$field])) {
                    return [];
                }
                $columns[$field] = $index;
            }
        }

        return $columns;
    }

    public function input(array $cells, array $columns, string $component, int $page): ?array
    {
        $item = $cells[$columns['item']] ?? '';
        $unit = self::unit($cells[$columns['unit'] ?? 0] ?? '');
        if ($item === '' || mb_strlen($item) > 150 || self::total($item)
            || ! preg_match('/\pL/u', $item)
            || preg_match('/^(?:specifications?|notes?|remarks?|includes?|dimensions?|capacity)\b/i', $item)) {
            return null;
        }
        $column = $columns['per_beneficiary'] ?? $columns['quantity'] ?? 0;
        if ($unit === null && ($cells[$column] ?? '') === '') {
            return null;
        }

        return self::line($item, $cells[$column] ?? '', $unit, $component, $page) + [
            'unit_price' => self::decimal($cells[$columns['unit_price'] ?? 0] ?? '', 2, true),
            'total_price' => self::decimal($cells[$columns['total_price'] ?? 0] ?? '', 2, true),
        ];
    }

    public static function line(string $item, string $quantity, ?string $unit, string $component, int $page): array
    {
        $key = self::itemKey($item);
        $stock = match ($key) {
            'fingerlings' => StockingMaterial::Fingerlings,
            'seaweed propagules' => StockingMaterial::SeaweedPropagules,
            default => null,
        };
        $category = match (true) {
            $stock !== null => ProjectInputCategory::StockingMaterial,
            preg_match('/\b(?:feed|pellets?|starter|grower|finisher|fry booster)\b/i', $item) === 1 => ProjectInputCategory::Feed,
            preg_match('/\b(?:harvest|weighing scale|fish tubs?|insulated boxes?|plastic crates?)\b/i', $item) === 1 => ProjectInputCategory::HarvestMaterial,
            preg_match('/\b(?:installation|cages?|nets?|mooring|anchors?)\b/i', $item) === 1 => ProjectInputCategory::InstallationMaterial,
            default => ProjectInputCategory::Other,
        };

        return [
            'item' => StockingMaterial::deliveryLabel($item),
            'quantity' => self::decimal($quantity),
            'unit' => $unit,
            'category' => $category->value,
            'stock_type' => $stock?->value,
            'source_allocation' => "Schedule {$component}",
            'source_pages' => [$page],
        ];
    }

    public static function itemKey(string $item): string
    {
        $item = self::normalize(preg_replace('/\([^)]*\)/u', '', $item));

        return match (true) {
            preg_match('/\bfingerlings?\b/', $item) === 1 => 'fingerlings',
            preg_match('/\b(?:propagules?|seaweed seedlings?)\b/', $item) === 1 => 'seaweed propagules',
            preg_match('/^(?:pre[- ]starter )?zero$/D', $item) === 1 => 'pre-starter zero',
            preg_match('/^(?:pre[- ]starter )?one$/D', $item) === 1 => 'pre-starter one',
            preg_match('/^starter(?: pellets?)?$/', $item) === 1 => 'starter pellets',
            preg_match('/^grower(?: pellets?)?$/', $item) === 1 => 'grower pellets',
            preg_match('/^finisher(?: pellets?)?$/', $item) === 1 => 'finisher pellets',
            str_contains($item, 'fish tubs') && ! str_contains($item, 'insulated') => 'hdpe fish tubs',
            str_contains($item, 'insulated box') => 'insulated boxes',
            str_contains($item, 'weighing scale') => 'weighing scale',
            str_contains($item, 'plastic crate') => 'plastic crates',
            preg_match('/\b(?:feed package|package of feed)\b/', $item) === 1 => 'feed package',
            $item === 'kit' || str_contains($item, 'installation kit') => 'installation kit',
            default => $item,
        };
    }

    public static function unit(string $value): ?string
    {
        $unit = self::normalize(rtrim($value, '. '));

        return match ($unit) {
            'pc', 'pcs', 'piece', 'pieces' => 'pcs',
            'bag', 'bags' => 'bags',
            'box', 'boxes' => 'boxes',
            'set', 'sets' => 'sets',
            'unit', 'units' => 'unit',
            'kilogram', 'kilograms', 'kgs', 'kg' => 'kg',
            'liter', 'liters', 'litre', 'litres', 'l' => 'L',
            default => preg_match('/^[\pL][\pL\d .\/-]{0,49}$/u', $unit) ? $unit : null,
        };
    }

    public static function decimal(string $value, int $scale = 3, bool $allowZero = false): ?string
    {
        $value = trim(preg_replace('/^(?:php|₱)\s*/iu', '', trim($value)));
        if (! preg_match('/\A(?:[0-9]{1,13}|[0-9]{1,3}(?:,[0-9]{3}){1,4})(?:\.[0-9]{1,'.$scale.'})?\z/', $value)) {
            return null;
        }
        $number = BigDecimal::of(str_replace(',', '', $value))->toScale($scale);

        return $number->isZero() && ! $allowZero ? null : (string) $number;
    }

    public static function normalize(string $value): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $value)));
    }

    public static function total(string $value): bool
    {
        return preg_match('/^(?:grand[\s-]+)?(?:sub[\s-]*)?total\b/i', $value) === 1;
    }
}
