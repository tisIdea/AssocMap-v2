<?php

namespace App\Services\ReportingPreview;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DateTimeImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use InvalidArgumentException;
use PDO;

/** Read-only projections over the bounded synthetic fixture. */
final class Analytics
{
    public const AS_OF = '2026-12-27';

    public function data(array $filters, bool $evaluatePredictions = false): array
    {
        $filters = $this->filters($filters);

        return $this->build($filters, $evaluatePredictions, Fixture::read());
    }

    private function build(array $filters, bool $evaluatePredictions, PDO $db): array
    {
        // Use one SQLite snapshot so a concurrent reseed cannot mix old and new report records.
        $db->beginTransaction();
        $tables = [];
        foreach (['associations', 'commodities', 'field_assignments', 'memberships', 'projects', 'project_sites', 'project_inputs', 'project_input_receipts', 'project_production_cycles', 'project_harvests', 'project_harvest_sales', 'project_expenses', 'project_investment_plans', 'project_visits', 'project_issues', 'project_trainings'] as $table) {
            $tables[$table] = $db->query('SELECT * FROM '.$table)->fetchAll(PDO::FETCH_ASSOC);
        }

        $db->commit();
        $associations = array_column($tables['associations'], null, 'id');
        $commodities = array_column($tables['commodities'], 'name', 'id');
        $scope = $this->scope($tables, $filters['role']);
        $scopedProjects = array_filter($tables['projects'], fn ($project) => isset($scope[$project['association_id']]) && $project['archived_at'] === null);
        $options = $this->options($scope, $scopedProjects, $commodities, $tables['project_sites']);
        foreach (['association', 'project', 'municipality', 'commodity', 'type'] as $key) {
            if ($filters[$key] === '' || array_key_exists($filters[$key], $options[$key])) {
                continue;
            }
            if ($filters['role'] !== 'admin' && in_array($key, ['association', 'project'], true)) {
                throw new AuthorizationException('The selected record is outside the preview role scope.');
            }
            throw new InvalidArgumentException('Invalid '.$key.' filter.');
        }
        $projects = array_values(array_filter($scopedProjects, function ($project) use ($filters, $associations, $tables) {
            $municipalities = array_column(array_filter($tables['project_sites'], fn ($site) => $site['project_id'] === $project['id'] && $site['archived_at'] === null), 'municipality');
            if ($municipalities === []) {
                $municipalities = [$associations[$project['association_id']]['municipality']];
            }

            return ($filters['association'] === '' || $filters['association'] === $project['association_id'])
                && ($filters['project'] === '' || $filters['project'] === $project['id'])
                && ($filters['commodity'] === '' || $filters['commodity'] === (string) $project['commodity_id'])
                && ($filters['municipality'] === '' || in_array($filters['municipality'], $municipalities, true));
        }));
        $projectMap = array_column($projects, null, 'id');
        $projectRows = fn ($table) => array_values(array_filter($tables[$table], fn ($row) => isset($projectMap[$row['project_id']])));
        $cycles = array_values(array_filter($projectRows('project_production_cycles'), fn ($row) => $row['status'] !== 'voided'));
        $cycleMap = array_column($cycles, null, 'id');
        $effectiveHarvests = array_values(array_filter($projectRows('project_harvests'), fn ($row) => $row['voided_at'] === null && isset($cycleMap[$row['cycle_id']])));
        $harvestMap = array_column($effectiveHarvests, null, 'id');
        $harvests = array_values(array_filter($effectiveHarvests, fn ($row) => $this->within($row['harvest_date'], $filters)));
        // Report by event date using the current verified or corrected record state.
        $sales = array_values(array_filter($tables['project_harvest_sales'], fn ($row) => $row['status'] === 'verified' && isset($harvestMap[$row['harvest_id']]) && $this->within($row['sale_date'], $filters)));
        $expenses = array_values(array_filter($projectRows('project_expenses'), fn ($row) => $row['status'] === 'verified' && ($row['cycle_id'] === null || isset($cycleMap[$row['cycle_id']])) && $this->within($row['incurred_on'], $filters)));
        $visits = array_values(array_filter($projectRows('project_visits'), fn ($row) => $this->within($row['visit_date'], $filters)));
        $allIssues = $projectRows('project_issues');
        $issues = array_values(array_filter($allIssues, fn ($row) => $this->within($row['submitted_at'], $filters)));
        $inputs = array_values(array_filter($projectRows('project_inputs'), fn ($row) => $row['voided_at'] === null && $row['recorded_on'] <= $filters['to']));
        $inputMap = array_column($inputs, null, 'id');
        // A correction supersedes the original receipt rather than adding another delivery.
        $effectiveReceipts = ReceiptAccounting::effective($tables['project_input_receipts'], $inputMap, $filters['to']);
        $receipts = array_values(array_filter($effectiveReceipts, fn ($row) => $this->within($row['received_on'], $filters)));
        $sites = array_values(array_filter($projectRows('project_sites'), fn ($row) => $row['archived_at'] === null
            && ($filters['municipality'] === '' || $row['municipality'] === $filters['municipality'])));
        foreach ($sites as &$site) {
            $site['project'] = $projectMap[$site['project_id']]['project_name'];
        }
        unset($site);

        $targets = array_values(array_filter($cycles, fn ($cycle) => $cycle['expected_harvest_on'] !== null && $this->within($cycle['expected_harvest_on'], $filters)));
        $kilogramHarvests = array_values(array_filter($harvests, fn ($row) => $row['unit'] === 'kg'));
        $harvestByBasis = $this->totals($kilogramHarvests, 'weight_basis', 'quantity');
        // Phase 7D records no weight basis for an original cycle estimate.
        $targetByBasis = [];
        $metrics = [
            'projects' => count($projects),
            'active_projects' => count(array_filter($projects, fn ($row) => $row['implementation_status'] === 'Ongoing')),
            'completed_projects' => count(array_filter($projects, fn ($row) => $row['implementation_status'] === 'Completed')),
            'open_issues' => count(array_filter($issues, fn ($row) => $row['resolved_on'] === null || $row['resolved_on'] > $filters['to'])),
            'visits' => count($visits),
            'harvested_kg' => $harvestByBasis['fresh'] ?? null,
            'target_kg' => null,
            'harvest_by_basis' => $harvestByBasis,
            'target_by_basis' => $targetByBasis,
            'gross_revenue' => $this->sum($sales, 'gross_revenue'),
            'expenses' => $this->sum($expenses, 'amount'),
        ];
        $production = $this->production($kilogramHarvests, $targets, $filters);
        $revenue = $this->revenue($sales, $expenses, $filters);
        $statuses = [];
        foreach (array_count_values(array_column($projects, 'implementation_status')) as $status => $count) {
            $statuses[] = compact('status', 'count');
        }
        $commodityRows = $this->commodityRows($kilogramHarvests, $targets, $cycleMap, $commodities);
        $deliveries = $this->deliveries($inputs, $receipts, $effectiveReceipts, $projectMap, $filters);
        $issueRows = $this->issues($issues, $projectMap, $filters);
        $geography = [];
        foreach (array_count_values(array_column($sites, 'municipality')) as $municipality => $count) {
            $geography[] = ['municipality' => $municipality, 'sites' => $count];
        }

        $timeline = $this->timeline($filters, $projectMap, $associations, $cycles, $harvests, $sales, $harvestMap, $receipts, $inputMap, $visits, $allIssues, $projectRows('project_trainings'));
        $reports = $this->reports($metrics, $projects, $projectMap, $associations, $commodities, $cycles, $harvests, $sales, $harvestMap, $expenses, $visits, $issueRows, $commodityRows, $deliveries, $geography, $filters);
        // A final harvest selects the reporting period; earlier partial harvests still count toward its cycle total.
        $performance = $this->cyclePerformance($cycles, $effectiveHarvests, $projectMap, $filters);
        $reports['production']['sections'][] = ['title' => 'Finalized cycle performance', 'columns' => [
            'project' => 'Project', 'started' => 'Cycle start', 'final' => 'Final harvest', 'basis' => 'Weight basis',
            'expected' => 'Original expected kg', 'actual' => 'Total cycle kg', 'variance' => 'Variance kg',
            'achievement' => 'Achievement (%)', 'result' => 'Result', 'timing' => 'Final timing',
        ], 'rows' => $performance];
        $reports['production']['sections'][] = ['title' => 'Performance by comparable cycle group', 'columns' => [
            'commodity' => 'Commodity', 'system' => 'Production system', 'basis' => 'Weight basis',
            'cycles' => 'Comparable cycles', 'expected' => 'Original expected kg', 'actual' => 'Actual kg',
            'variance' => 'Variance kg', 'below' => 'Below original estimate',
        ], 'rows' => $this->performanceGroups($performance, $commodities)];
        $reports['issues']['sections'][] = ['title' => 'Issue resolution by severity', 'columns' => [
            'severity' => 'Severity', 'open' => 'Open issues', 'resolved' => 'Resolved issues', 'median' => 'Median days to resolve',
        ], 'rows' => $this->issueResolutionGroups($issueRows)];
        $asOf = min($filters['to'], self::AS_OF);
        // Outstanding work can predate the period start, even when no new receipt occurred in the period.
        $receiptsThroughCutoff = array_filter($effectiveReceipts, fn ($row) => $row['received_on'] <= $asOf);
        $balances = $this->deliveries($inputs, $receiptsThroughCutoff, $receiptsThroughCutoff, $projectMap,
            ['from' => '0001-01-01', 'to' => $asOf]);
        $followUps = FollowUps::rows($projectRows('project_visits'), $allIssues, $balances, $performance, $projectMap, $asOf);
        $reports['follow-ups'] = ['title' => 'Needs follow-up', 'columns' => [
            'priority' => 'Rule priority', 'project' => 'Project', 'title' => 'Item', 'reason' => 'Why flagged', 'action' => 'Suggested next step',
        ], 'rows' => $followUps];
        $reports['revenue']['sections'][] = ['title' => 'Association-funded cycle financial results', 'columns' => [
            'project' => 'Project', 'started' => 'Cycle start', 'gross' => 'Verified gross (PHP)',
            'expenses' => 'Verified expenses (PHP)', 'net' => 'Recorded net (PHP)',
        ], 'rows' => CycleFinances::rows($cycles, $projectMap, $sales, $harvestMap, $expenses,
            $tables['project_investment_plans'])];
        $readiness = $this->readiness();
        $rows = PredictionDataset::build($cycles, $effectiveHarvests, $tables['project_harvest_sales'], $allIssues, $asOf);
        foreach ($readiness as $key => &$model) {
            $model['eligible'] = count($rows[$key]);
        }
        unset($model);
        if ($evaluatePredictions) {
            $evaluation = (new PredictionEvaluation)->run($rows);
            foreach ($readiness as $key => &$model) {
                $model['evaluation'] = $evaluation[$key] ?? null;
            }
            unset($model);
        }

        return compact('filters', 'options', 'metrics', 'production', 'revenue', 'statuses', 'deliveries', 'geography', 'sites', 'timeline', 'reports', 'readiness', 'followUps', 'asOf') + ['commodities' => $commodityRows, 'issues' => $issueRows];
    }

    private function filters(array $input): array
    {
        $defaults = ['role' => 'admin', 'from' => '2026-01-01', 'to' => self::AS_OF, 'period' => 'month', 'association' => '', 'project' => '', 'municipality' => '', 'commodity' => '', 'type' => '', 'q' => ''];
        $filters = array_replace($defaults, array_intersect_key($input, $defaults));
        foreach ($filters as $key => $value) {
            if (! is_scalar($value)) {
                throw new InvalidArgumentException('Invalid preview filter.');
            }
            $filters[$key] = (string) $value;
        }
        if (! in_array($filters['role'], ['admin', 'field-officer', 'member'], true) || ! in_array($filters['period'], ['month', 'quarter', 'year', 'custom', 'monthly', 'quarterly', 'yearly'], true)) {
            throw new InvalidArgumentException('Invalid preview role or period.');
        }
        $filters['period'] = ['monthly' => 'month', 'quarterly' => 'quarter', 'yearly' => 'year'][$filters['period']] ?? $filters['period'];
        foreach (['from', 'to'] as $key) {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $filters[$key]);
            if ($date === false || $date->format('Y-m-d') !== $filters[$key]) {
                throw new InvalidArgumentException('Choose valid start and end dates.');
            }
        }
        if ($filters['from'] > $filters['to']) {
            throw new InvalidArgumentException('The start date must be before or equal to the end date.');
        }
        if (mb_strlen($filters['q']) > 100) {
            throw new InvalidArgumentException('Search must be 100 characters or fewer.');
        }
        if (new DateTimeImmutable($filters['to']) > (new DateTimeImmutable($filters['from']))->modify('+9 years')) {
            throw new InvalidArgumentException('Select a reporting range of nine years or less.');
        }

        return $filters;
    }

    private function scope(array $tables, string $role): array
    {
        $scope = array_column($tables['associations'], null, 'id');
        if ($role === 'admin') {
            return $scope;
        }
        $officer = $role === 'field-officer';
        $rows = $tables[$officer ? 'field_assignments' : 'memberships'];
        $allowed = array_filter($rows, fn ($row) => $row[$officer ? 'field_officer_id' : 'user_id'] === Fixture::id($officer ? 10 : 11)
            && $row[$officer ? 'starts_on' : 'joined_on'] <= self::AS_OF
            && ($row[$officer ? 'ends_on' : 'ended_on'] === null || $row[$officer ? 'ends_on' : 'ended_on'] >= self::AS_OF));

        return array_intersect_key($scope, array_fill_keys(array_column($allowed, 'association_id'), true));
    }

    private function options(array $scope, array $projects, array $commodities, array $sites): array
    {
        $projectIds = array_fill_keys(array_column($projects, 'id'), true);
        $municipalities = array_unique(array_merge(array_column($scope, 'municipality'), array_column(array_filter($sites, fn ($row) => isset($projectIds[$row['project_id']]) && $row['archived_at'] === null), 'municipality')));

        return ['association' => array_column($scope, 'name', 'id'), 'project' => array_column($projects, 'project_name', 'id'), 'commodity' => array_intersect_key($commodities, array_fill_keys(array_column($projects, 'commodity_id'), true)), 'municipality' => array_combine($municipalities, $municipalities), 'type' => ['deliveries' => 'Input receipt', 'trainings' => 'Training', 'cycle' => 'Production cycle', 'harvest' => 'Harvest', 'visits' => 'Monitoring visit', 'issues' => 'Issue reported', 'resolution' => 'Issue resolved', 'sales' => 'Verified sale']];
    }

    private function within(string $date, array $filters): bool
    {
        $date = ReportingDate::localDay($date);

        return $date >= $filters['from'] && $date <= $filters['to'];
    }

    private function totals(array $rows, string $group, string $amount): array
    {
        $totals = [];
        foreach ($rows as $row) {
            if ($row[$amount] !== null) {
                $key = $row[$group] ?? 'unknown';
                $totals[$key] = $this->add($totals[$key] ?? 0, $row[$amount]);
            }
        }

        return $totals;
    }

    private function add(int|float|string $left, int|float|string $right): string
    {
        return (string) BigDecimal::of((string) $left)->plus((string) $right);
    }

    private function sum(array $rows, string $column): string
    {
        return array_reduce(array_column($rows, $column), $this->add(...), '0');
    }

    private function cyclePerformance(array $cycles, array $harvests, array $projects, array $filters): array
    {
        $byCycle = [];
        foreach ($harvests as $harvest) {
            $byCycle[$harvest['cycle_id']][] = $harvest;
        }
        $rows = [];
        foreach ($cycles as $cycle) {
            $records = $byCycle[$cycle['id']] ?? [];
            $finals = array_filter($records, fn ($row) => $row['kind'] === 'final');
            if (count($finals) !== 1 || ! in_array($cycle['status'], ['completed', 'lost'], true)) {
                continue;
            }
            $final = reset($finals)['harvest_date'];
            if (! $this->within($final, $filters)) {
                continue;
            }
            [$basis, $actual] = $this->cycleActual($records);
            $expected = $cycle['expected_kg'];
            $loss = $cycle['status'] === 'lost' && $actual !== null && BigDecimal::of((string) $actual)->isZero();
            // Comparing with an estimate requires its basis, which Phase 7D does not record.
            $result = $loss ? 'Total Production Loss' : null;
            $due = $cycle['expected_harvest_on'];
            $rows[] = ['project' => $projects[$cycle['project_id']]['project_name'], 'started' => $cycle['started_on'],
                'commodity_id' => $cycle['commodity_id'], 'system' => $cycle['production_system'],
                'final' => $final, 'basis' => $basis, 'expected' => $expected, 'actual' => $actual,
                'variance' => null,
                'achievement' => null,
                'result' => $result, 'timing' => $loss || ! $due ? null : match ($final <=> $due) {
                    -1 => 'Early', 0 => 'On time', 1 => 'Late'
                }];
        }

        return $rows;
    }

    /** Only sum positive harvests when all share a known basis; zero harvests add no weight. */
    private function cycleActual(array $records): array
    {
        if ($records === [] || array_filter($records, fn ($row) => $row['unit'] !== 'kg')) {
            return ['unknown', null];
        }
        $positive = array_filter($records, fn ($row) => $row['quantity'] > 0);
        if ($positive === []) {
            return ['unknown', 0];
        }
        $bases = array_unique(array_map(fn ($row) => $row['weight_basis'] ?? 'unknown', $positive));
        if (count($bases) !== 1 || ! in_array(reset($bases), ['fresh', 'dry'], true)) {
            return [count($bases) > 1 ? 'mixed' : 'unknown', null];
        }

        return [reset($bases), $this->sum($records, 'quantity')];
    }

    private function performanceGroups(array $performance, array $commodities): array
    {
        $groups = [];
        foreach ($performance as $row) {
            if ($row['variance'] === null) {
                continue;
            }
            $key = json_encode([$row['commodity_id'], $row['system'], $row['basis']], JSON_THROW_ON_ERROR);
            $groups[$key][] = $row;
        }

        return array_values(array_map(function (array $rows) use ($commodities): array {
            $first = $rows[0];

            return ['commodity' => $commodities[$first['commodity_id']], 'system' => $first['system'], 'basis' => $first['basis'],
                'cycles' => count($rows), 'expected' => $this->sum($rows, 'expected'), 'actual' => $this->sum($rows, 'actual'),
                'variance' => $this->sum($rows, 'variance'), 'below' => count(array_filter($rows, fn ($row) => $row['variance'] < 0))];
        }, $groups));
    }

    private function issueResolutionGroups(array $issues): array
    {
        return collect($issues)->groupBy('severity')->map(function ($group, $severity): array {
            $resolved = $group->where('status', 'resolved');

            return ['severity' => ucfirst($severity), 'open' => $group->count() - $resolved->count(),
                'resolved' => $resolved->count(), 'median' => $resolved->pluck('days')->median()];
        })->values()->all();
    }

    private function period(string $date, array $filters): string
    {
        return match ($filters['period']) {
            'year' => substr($date, 0, 4),
            'quarter' => substr($date, 0, 4).'-Q'.(int) ceil((int) substr($date, 5, 2) / 3),
            default => substr($date, 0, 7),
        };
    }

    private function periods(array $filters): array
    {
        $date = new DateTimeImmutable(substr($filters['from'], 0, 7).'-01');
        $end = new DateTimeImmutable($filters['to']);
        $periods = [];
        while ($date <= $end) {
            $periods[$this->period($date->format('Y-m-d'), $filters)] = true;
            $date = $date->modify('+1 month');
        }

        return array_map('strval', array_keys($periods));
    }

    private function production(array $harvests, array $targets, array $filters): array
    {
        $rows = [];
        $bases = array_unique(array_merge(['fresh', 'unspecified'], array_map(fn ($row) => $row['weight_basis'] ?? 'unknown', $harvests)));
        foreach ($bases as $basis) {
            foreach ($this->periods($filters) as $period) {
                $rows[$basis][$period] = ['period' => $period, 'weight_basis' => $basis, 'actual' => null, 'target' => null];
            }
        }
        foreach ($harvests as $row) {
            $period = $this->period($row['harvest_date'], $filters);
            $basis = $row['weight_basis'] ?? 'unknown';
            $rows[$basis][$period]['actual'] = $this->add($rows[$basis][$period]['actual'] ?? 0, $row['quantity']);
        }
        return array_merge(...array_map('array_values', array_values($rows)));
    }

    private function revenue(array $sales, array $expenses, array $filters): array
    {
        $rows = [];
        foreach ($this->periods($filters) as $period) {
            $rows[$period] = ['period' => $period, 'gross' => null, 'expenses' => null];
        }
        foreach ($sales as $row) {
            $period = $this->period($row['sale_date'], $filters);
            $rows[$period]['gross'] = $this->add($rows[$period]['gross'] ?? 0, $row['gross_revenue']);
        }
        foreach ($expenses as $row) {
            $period = $this->period($row['incurred_on'], $filters);
            $rows[$period]['expenses'] = $this->add($rows[$period]['expenses'] ?? 0, $row['amount']);
        }

        return array_values($rows);
    }

    private function commodityRows(array $harvests, array $targets, array $cycles, array $commodities): array
    {
        $rows = [];
        foreach ($harvests as $row) {
            $commodity = $cycles[$row['cycle_id']]['commodity_id'];
            $basis = $row['weight_basis'] ?? 'unknown';
            $key = $commodity.'-'.$basis;
            $rows[$key] ??= ['name' => $commodities[$commodity], 'weight_basis' => $basis, 'actual' => null, 'target' => null];
            $rows[$key]['actual'] = $this->add($rows[$key]['actual'] ?? 0, $row['quantity']);
        }
        return array_values($rows);
    }

    private function deliveries(array $inputs, array $receipts, array $effectiveReceipts, array $projectMap, array $filters): array
    {
        $rows = [];
        foreach ($inputs as $input) {
            $matches = array_filter($receipts, fn ($receipt) => $receipt['input_id'] === $input['id']);
            if ($matches === [] && ! $this->within($input['recorded_on'], $filters)) {
                continue;
            }
            $received = $this->sum($matches, 'quantity');
            $cumulative = $this->sum(array_filter($effectiveReceipts, fn ($receipt) => $receipt['input_id'] === $input['id']), 'quantity');
            $balance = ReceiptAccounting::balance($input['approved_quantity'], $cumulative);
            $remaining = $balance['remaining'];
            $progress = $balance['progress'];
            $dates = array_column($matches, 'received_on');
            $rows[] = ['project' => $projectMap[$input['project_id']]['project_name'], 'item' => $input['item'], 'unit' => $input['unit'], 'approved' => $input['approved_quantity'], 'received' => $received, 'cumulative_received' => $cumulative, 'remaining' => $remaining, 'last_received_on' => $dates === [] ? null : max($dates), 'progress' => $progress, 'recorded_on' => $input['recorded_on'], 'status' => 'Schedule unavailable'];
        }

        return $rows;
    }

    private function issues(array $issues, array $projectMap, array $filters): array
    {
        $rows = [];
        foreach ($issues as $issue) {
            $resolved = $issue['resolved_on'] !== null && $issue['resolved_on'] <= $filters['to'];
            $end = $resolved ? $issue['resolved_on'] : min($filters['to'], self::AS_OF);
            $submittedDay = ReportingDate::localDay($issue['submitted_at']);
            $days = (new DateTimeImmutable($submittedDay))->diff(new DateTimeImmutable($end))->days;
            $rows[] = ['project' => $projectMap[$issue['project_id']]['project_name'], 'title' => $issue['title'], 'category' => $issue['category'], 'severity' => $issue['severity'], 'status' => $resolved ? 'resolved' : 'open', 'submitted_at' => $submittedDay, 'resolved_on' => $resolved ? $issue['resolved_on'] : null, 'days' => $days, 'corrective_action' => $issue['corrective_action'], 'resolution' => $resolved ? $issue['resolution'] : null];
        }

        return $rows;
    }

    private function timeline(array $filters, array $projects, array $associations, array $cycles, array $harvests, array $sales, array $harvestMap, array $receipts, array $inputMap, array $visits, array $issues, array $trainings): array
    {
        $events = [];
        $add = function (string $date, string $type, string $title, string $projectId, string $detail, string $id) use (&$events, $projects, $associations, $filters): void {
            if (! $this->within($date, $filters) || ($filters['type'] !== '' && $filters['type'] !== $type)) {
                return;
            }
            $project = $projects[$projectId];
            $event = ['id' => $id, 'date' => ReportingDate::localDay($date), 'type' => $type, 'title' => $title, 'project' => $project['project_name'], 'association' => $associations[$project['association_id']]['name'], 'detail' => $detail];
            if ($filters['q'] === '' || stripos(implode(' ', $event), $filters['q']) !== false) {
                $events[] = $event;
            }
        };
        foreach ($receipts as $row) {
            $input = $inputMap[$row['input_id']];
            $add($row['received_on'], 'deliveries', 'Input receipt confirmed', $input['project_id'], $input['item'].' · '.$row['quantity'].' '.$input['unit'], $row['id']);
        }
        foreach ($trainings as $row) {
            $add($row['held_on'] ?? $row['scheduled_on'], 'trainings', $row['title'], $row['project_id'], ucfirst($row['status']), $row['id']);
        }
        foreach ($cycles as $row) {
            $add($row['started_on'], 'cycle', 'Production cycle started', $row['project_id'], $row['stocked_count'].' stocked', $row['id']);
        }
        foreach ($harvests as $row) {
            $add($row['harvest_date'], 'harvest', 'Harvest recorded', $row['project_id'], $row['quantity'].' '.$row['unit'].' '.($row['weight_basis'] ?? 'unknown').' · '.$row['kind'], $row['id']);
        }
        foreach ($sales as $row) {
            $add($row['sale_date'], 'sales', 'Verified sale', $harvestMap[$row['harvest_id']]['project_id'], 'PHP '.DecimalDisplay::format($row['gross_revenue'], 2), $row['id']);
        }
        foreach ($visits as $row) {
            $add($row['visit_date'], 'visits', 'Monitoring visit', $row['project_id'], $row['observations'].' · '.$row['recommendations'], $row['id']);
        }
        foreach ($issues as $row) {
            $add($row['submitted_at'], 'issues', $row['title'], $row['project_id'], ucfirst($row['severity']).' severity', $row['id']);
            if ($row['resolved_on'] !== null) {
                $add($row['resolved_on'], 'resolution', 'Issue resolved', $row['project_id'], $row['title'].' · '.$row['resolution'], $row['id'].'-resolved');
            }
        }
        usort($events, fn ($a, $b) => [$b['date'], $b['id']] <=> [$a['date'], $a['id']]);

        return $events;
    }

    private function reports(array $metrics, array $projects, array $projectMap, array $associations, array $commodities, array $cycles, array $harvests, array $sales, array $harvestMap, array $expenses, array $visits, array $issues, array $commodityRows, array $deliveries, array $geography, array $filters): array
    {
        $make = fn ($title, $columns, $rows) => compact('title', 'columns', 'rows');
        $cycleMap = array_column($cycles, null, 'id');
        $production = [];
        foreach ($harvests as $row) {
            $cycle = $cycleMap[$row['cycle_id']];
            $production[] = ['date' => $row['harvest_date'], 'project' => $projectMap[$row['project_id']]['project_name'], 'commodity' => $commodities[$cycle['commodity_id']], 'kind' => $row['kind'], 'basis' => $row['weight_basis'] ?? 'unknown', 'actual' => $row['unit'] === 'kg' ? $row['quantity'] : null];
        }
        $cycleSummary = [];
        foreach ($cycles as $cycle) {
            $cycleHarvests = array_filter($harvests, fn ($row) => $row['cycle_id'] === $cycle['id']);
            $dueInPeriod = $cycle['expected_harvest_on'] !== null && $this->within($cycle['expected_harvest_on'], $filters);
            if ($cycleHarvests === [] && ! $dueInPeriod) {
                continue;
            }
            $adjusted = $cycle['adjusted_at'] !== null;
            $survival = $cycle['adjusted_survival_fraction'] ?? $cycle['survival_fraction'];
            $weight = $cycle['adjusted_expected_kg_each'] ?? $cycle['expected_kg_each'];
            $adjustedKg = $adjusted && $survival !== null && $weight !== null
                ? (string) BigDecimal::of($cycle['stocked_count'])->multipliedBy((string) $survival)->multipliedBy((string) $weight)->toScale(3, RoundingMode::HalfUp) : null;
            $adjustedDate = $adjusted && ($cycle['adjusted_culture_duration_days'] ?? $cycle['culture_duration_days']) !== null ? (new DateTimeImmutable($cycle['started_on']))->modify('+'.($cycle['adjusted_culture_duration_days'] ?? $cycle['culture_duration_days']).' days')->format('Y-m-d') : null;
            [$actualBasis, $actualKg] = $this->cycleActual($cycleHarvests);
            $cycleSummary[] = ['project' => $projectMap[$cycle['project_id']]['project_name'], 'commodity' => $commodities[$cycle['commodity_id']], 'started' => $cycle['started_on'], 'basis' => $actualBasis, 'original_due' => $cycle['expected_harvest_on'], 'original_kg' => $dueInPeriod ? $cycle['expected_kg'] : null, 'adjusted_due' => $adjustedDate, 'adjusted_kg' => $adjustedKg, 'actual' => $actualKg, 'status' => $cycle['status']];
        }
        $revenue = [];
        foreach ($sales as $row) {
            $revenue[] = ['date' => $row['sale_date'], 'project' => $projectMap[$harvestMap[$row['harvest_id']]['project_id']]['project_name'], 'type' => 'Verified sale', 'amount' => $row['gross_revenue']];
        }
        foreach ($expenses as $row) {
            $revenue[] = ['date' => $row['incurred_on'], 'project' => $projectMap[$row['project_id']]['project_name'], 'type' => 'Verified expense', 'amount' => $row['amount']];
        }
        $portfolio = array_map(fn ($row) => ['project' => $row['project_name'], 'association' => $associations[$row['association_id']]['name'], 'commodity' => $commodities[$row['commodity_id']], 'system' => $row['production_system'], 'status' => $row['implementation_status'], 'started' => $row['actual_start_date']], $projects);
        $visitRows = array_map(fn ($row) => ['date' => $row['visit_date'], 'project' => $projectMap[$row['project_id']]['project_name'], 'observations' => $row['observations'], 'recommendations' => $row['recommendations'], 'follow_up' => $row['follow_up_date']], $visits);
        $comprehensive = [];
        foreach (['projects' => 'Projects in current scope', 'active_projects' => 'Ongoing projects', 'completed_projects' => 'Completed projects', 'open_issues' => 'Open issues reported in period', 'visits' => 'Monitoring visits', 'gross_revenue' => 'Verified gross revenue (PHP)', 'expenses' => 'Verified expenses (PHP)'] as $key => $label) {
            $comprehensive[] = ['metric' => $label, 'value' => $metrics[$key]];
        }
        foreach ($metrics['harvest_by_basis'] as $basis => $actual) {
            $comprehensive[] = ['metric' => 'Actual harvest (kg, '.$basis.')', 'value' => $actual];
        }
        foreach ($metrics['target_by_basis'] as $basis => $target) {
            $comprehensive[] = ['metric' => 'Original planned yield (kg, '.$basis.')', 'value' => $target];
        }

        return [
            'comprehensive' => $make('SAAD Report', ['metric' => 'Metric', 'value' => 'Value'], $comprehensive),
            'production' => $make('Production and Harvest', ['project' => 'Project', 'commodity' => 'Commodity', 'started' => 'Cycle start', 'basis' => 'Weight basis', 'original_due' => 'Original expected date', 'original_kg' => 'Original planned kg due in period', 'adjusted_due' => 'Adjusted expected date', 'adjusted_kg' => 'Adjusted estimate kg', 'actual' => 'Actual kg in period', 'status' => 'Current cycle status'], $cycleSummary) + ['sections' => [$make('Harvest records', ['date' => 'Harvest date', 'project' => 'Project', 'commodity' => 'Commodity', 'kind' => 'Harvest kind', 'basis' => 'Weight basis', 'actual' => 'Actual kg'], $production)]],
            'revenue' => $make('Sales and Revenue', ['date' => 'Date', 'project' => 'Project', 'type' => 'Record type', 'amount' => 'PHP'], $revenue),
            'projects' => $make('Project Portfolio', ['project' => 'Project', 'association' => 'Association', 'commodity' => 'Commodity', 'system' => 'System', 'status' => 'Current status', 'started' => 'Actual start'], $portfolio),
            'commodity' => $make('Commodity Performance', ['name' => 'Commodity', 'weight_basis' => 'Weight basis', 'actual' => 'Actual kg', 'target' => 'Original planned kg'], $commodityRows),
            'deliveries' => $make('Delivery Accomplishment', ['project' => 'Project', 'item' => 'Item', 'unit' => 'Unit', 'approved' => 'Approved quantity', 'received' => 'Received in period', 'cumulative_received' => 'Received through end date', 'remaining' => 'Balance through end date', 'last_received_on' => 'Last receipt in period', 'progress' => 'Accomplishment', 'status' => 'Schedule'], $deliveries),
            'visits' => $make('Monitoring Visits', ['date' => 'Visit date', 'project' => 'Project', 'observations' => 'Observations', 'recommendations' => 'Recommendations', 'follow_up' => 'Follow-up date'], $visitRows),
            'issues' => $make('Issues and Corrective Actions', ['project' => 'Project', 'title' => 'Issue', 'category' => 'Category', 'severity' => 'Severity', 'status' => 'Status as of end', 'submitted_at' => 'Reported', 'resolved_on' => 'Resolved', 'days' => 'Days', 'corrective_action' => 'Corrective action'], $issues),
            'geography' => $make('Geographic Coverage', ['municipality' => 'Municipality', 'sites' => 'Current project sites'], $geography),
        ];
    }

    private function readiness(): array
    {
        return [
            'yield' => ['label' => 'Harvest yield prediction', 'eligible' => 0, 'missing' => 'Representative real completed cycles with reliably recorded fresh harvests are required; dry, mixed and unknown basis records are excluded.'],
            'delay' => ['label' => 'Harvest delay prediction', 'eligible' => 0, 'missing' => 'Real completed cycles with original expected dates and final harvest dates are required.'],
            'revenue' => ['label' => 'Revenue forecasting', 'eligible' => 0, 'missing' => 'Repeated real verified sales and comparable historical periods.'],
            'issues' => ['label' => 'Issue resolution prediction', 'eligible' => 0, 'missing' => 'Real issue histories with a mature 14-day outcome and pre-prediction category/severity. Threshold is proposed.'],
        ];
    }
}
