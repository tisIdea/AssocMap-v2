<?php

namespace App\Services\Reporting;

use App\Models\ProjectStatus;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** Display-only projections of the authorized report, kept out of exported sections. */
final class ReportDashboard
{
    public function present(array $data): array
    {
        $filters = $data['filters'];
        $sections = $data['sections'];
        $panel = ['completed' => $data['status']->firstWhere('period', ProjectStatus::Completed->value)['actual'] ?? 0];
        if ($filters['tab'] === 'timeline') {
            $events = $data['events'];
            $query = trim($filters['q'] ?? '');
            if ($query !== '') {
                $events['rows'] = array_values(array_filter($events['rows'], static fn ($row) => mb_stripos(
                    implode(' ', [$row['date'], $row['project'], $row['association'], $row['event']]), $query
                ) !== false));
            }
            $panel['timeline'] = $events;
        }
        if (! in_array($filters['tab'], ['overview', 'diagnostics'], true)) {
            return $panel;
        }

        $panel['attention'] = collect($sections['followup']['rows'])
            ->sortBy(fn ($row) => match ($row['severity']) {
                'critical' => 0, 'high' => 1, default => 2,
            })->take(5);
        $panel['visits'] = collect($sections['visits']['rows'])
            ->countBy(fn ($row) => ReportTrends::label($row['date'], $filters['period']))
            ->sortKeys()->map(fn ($count, $label) => ['period' => $label, 'actual' => $count])->values();
        $panel['severities'] = collect($sections['issues']['rows'])->countBy(fn ($row) => $row['severity'] ?? 'unrated');
        $panel['corrective'] = collect($sections['issues']['rows'])->where('corrective', 'Recorded')->count();
        $panel['commodities'] = $this->commodityGroups($sections['commodity']['rows']);
        if (isset($sections['delivery'])) {
            $panel['deliveries'] = collect($sections['delivery']['rows'])->take(5)->map(function ($row) {
                $approved = BigDecimal::of($row['approved'] ?? 0);

                return $row + ['percent' => $approved->isPositive()
                    ? (string) BigDecimal::of($row['received'])->multipliedBy(100)->dividedBy($approved, 2, RoundingMode::HalfUp)
                    : null];
            });
        }

        return $panel;
    }

    private function commodityGroups(array $rows): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $key = json_encode([$row['system'], $row['unit'], $row['weight_basis']], JSON_THROW_ON_ERROR);
            $groups[$key] ??= ['system' => $row['system'], 'unit' => $row['unit'], 'basis' => $row['weight_basis'], 'totals' => []];
            $name = $row['commodity'];
            $total = $groups[$key]['totals'][$name] ?? BigDecimal::zero();
            $groups[$key]['totals'][$name] = $total->plus($row['harvest']);
        }
        foreach ($groups as &$group) {
            uasort($group['totals'], fn ($a, $b) => $b->compareTo($a));
            $group['maximum'] = reset($group['totals']);
        }

        return array_values($groups);
    }
}
