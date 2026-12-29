<?php

namespace App\Services\Project;

use App\Models\Project;
use App\Models\ProjectProductionCycle;
use App\Models\ProjectUnit;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Str;

final class UnitDimensions
{
    public const FIELDS = ['length_m', 'width_m', 'depth_m', 'diameter_m', 'area_m2', 'line_count', 'line_length_m', 'total_length_m'];

    public const COLUMNS = ['dimension_kind', ...self::FIELDS, 'dimensions_verified_by', 'dimensions_verified_at'];

    private const METHODS = [
        'rectangle' => ['length_m', 'width_m', 'depth_m'],
        'circle' => ['diameter_m', 'depth_m'],
        'pond' => ['length_m', 'width_m'],
        'measured_pond' => ['area_m2'],
        'lines' => ['line_count', 'line_length_m'],
        'measured_lines' => ['total_length_m'],
    ];

    public static function methods(string $commodity, string $system): array
    {
        $family = config('project-workflow.measurement_systems')[mb_strtolower(Str::squish($system))] ?? null;

        return match ([mb_strtolower(trim($commodity)), $family]) {
            ['milkfish', 'cage'], ['tilapia', 'cage'] => ['rectangle', 'circle'],
            ['milkfish', 'pond'], ['tilapia', 'pond'] => ['pond', 'measured_pond'],
            ['seaweed', 'lines'] => ['lines', 'measured_lines'],
            default => [],
        };
    }

    public static function rules(bool $required = false): array
    {
        $rules = ['dimension_kind' => [$required ? 'required' : 'required_with:'.implode(',', [...self::FIELDS, 'dimension_reason', 'dimension_confirmed']), 'string', 'in:'.implode(',', array_keys(self::METHODS))],
            'dimension_reason' => ['required_with:dimension_kind', 'string', 'max:2000', 'not_regex:/\x00/'],
            'dimension_confirmed' => ['required_with:dimension_kind', 'in:1,on,yes,true']];
        foreach (self::FIELDS as $field) {
            $rules[$field] = $field === 'line_count' ? ['integer', 'min:1', 'max:2147483647']
                : ['numeric', 'gt:0', 'regex:/\A\d{1,9}(?:\.\d{1,3})?\z/'];
        }

        return $rules;
    }

    public static function verified(User $actor, Project|ProjectProductionCycle $source, array $data): array
    {
        $kind = $data['dimension_kind'] ?? '';
        if (! in_array($kind, self::methods($source->commodity->name, $source->production_system), true)) {
            throw new DomainRuleException('Choose dimensions compatible with the approved commodity and production system.');
        }
        if (! in_array($data['dimension_confirmed'] ?? null, [true, 1, '1', 'yes', 'on', 'true'], true)
            || ! is_string($data['dimension_reason'] ?? null) || trim($data['dimension_reason']) === '') {
            throw new DomainRuleException('Confirm the measurements and explain the verification.');
        }
        $required = self::METHODS[$kind];
        $values = ['dimension_kind' => $kind, 'dimensions_verified_by' => $actor->id, 'dimensions_verified_at' => now('UTC')->format('Y-m-d H:i:s.uP')];
        foreach (self::FIELDS as $field) {
            $optional = $field === 'depth_m' && in_array($kind, ['pond', 'measured_pond'], true);
            $value = $data[$field] ?? null;
            if (! in_array($field, $required, true) && ! $optional) {
                if (array_key_exists($field, $data)) {
                    throw new DomainRuleException('Remove fields outside the selected measurement method.');
                }
                $values[$field] = null;

                continue;
            }
            if ($optional && $value === null) {
                $values[$field] = null;

                continue;
            }
            if ($field === 'line_count') {
                if ((! is_int($value) && ! is_string($value)) || ! preg_match('/\A[1-9]\d{0,9}\z/', (string) $value) || $value > 2147483647) {
                    throw new DomainRuleException('Enter a positive whole number of cultivation lines.');
                }
                $values[$field] = (int) $value;
            } else {
                if ((! is_string($value) && ! is_int($value)) || ! preg_match('/\A\d{1,9}(?:\.\d{1,3})?\z/', (string) $value) || ! BigDecimal::of($value)->isPositive()) {
                    throw new DomainRuleException('Complete the selected dimensions using positive measurements with up to three decimal places.');
                }
                $values[$field] = (string) BigDecimal::of($value)->toScale(3);
            }
        }

        return $values;
    }

    public static function snapshot(ProjectUnit|ProjectProductionCycle $record): array
    {
        return array_intersect_key($record->getAttributes(), array_flip(self::COLUMNS));
    }

    private static function measure(ProjectUnit|ProjectProductionCycle $record): ?BigDecimal
    {
        return match ($record->dimension_kind) {
            'rectangle' => BigDecimal::of($record->length_m)->multipliedBy($record->width_m)->multipliedBy($record->depth_m),
            'circle' => BigDecimal::of($record->diameter_m)->power(2)->multipliedBy('0.785398163397448309615660845819875721')->multipliedBy($record->depth_m),
            'pond' => BigDecimal::of($record->length_m)->multipliedBy($record->width_m),
            'measured_pond' => BigDecimal::of($record->area_m2),
            'lines' => BigDecimal::of($record->line_count)->multipliedBy($record->line_length_m),
            'measured_lines' => BigDecimal::of($record->total_length_m),
            default => null,
        };
    }

    public static function summary(ProjectUnit|ProjectProductionCycle $record): string
    {
        if (! $measure = self::measure($record)) {
            return 'Unavailable';
        }
        $depth = $record->depth_m ? " · effective depth {$record->depth_m} m" : '';
        $total = $measure->toScale(12, RoundingMode::HalfUp)->stripTrailingZeros();

        return match ($record->dimension_kind) {
            'rectangle' => "{$record->length_m} × {$record->width_m} m{$depth} · {$total} m³",
            'circle' => "Diameter {$record->diameter_m} m{$depth} · {$total} m³",
            'pond' => "{$record->length_m} × {$record->width_m} m · {$total} m²{$depth}",
            'measured_pond' => "Measured area {$total} m²{$depth}",
            'lines' => "{$record->line_count} lines × {$record->line_length_m} m · {$total} m",
            'measured_lines' => "Measured usable length {$total} m",
        };
    }

    public static function density(ProjectUnit|ProjectProductionCycle $record, ?int $count, ?string $kg = null): string
    {
        $measure = self::measure($record);
        if (! $measure || ! $count) {
            return 'Unavailable';
        }
        $ratio = fn ($value) => BigDecimal::of($value)->dividedBy($measure, 6, RoundingMode::HalfUp)->stripTrailingZeros();
        $density = $ratio($count);

        return match ($record->dimension_kind) {
            'rectangle','circle' => "{$density} fish/m³",
            'pond','measured_pond' => "{$density} fish/m²",
            default => "{$density} points/m".($kg !== null ? ' · '.$ratio($kg).' kg/m' : ''),
        };
    }
}
