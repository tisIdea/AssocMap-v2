<?php

namespace App\Services\Reporting;

use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class Analytics
{
    public function __construct(private ReportingAccess $access, private PhaseSevenData $data, private ReportTrends $trends) {}

    public function build(User $actor, array $filters): array
    {
        $filters = array_filter($filters, fn ($v) => $v !== null) + ['report' => 'comprehensive', 'tab' => 'overview', 'period' => 'monthly'];

        return DB::transaction(function () use ($actor, $filters) {
            // Scope, totals and report rows must see the same committed revision.
            if (DB::transactionLevel() === 1) {
                DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
            }
            $scope = $this->access->scope($actor, $filters);
            try {
                $records = $this->data->records($actor, $scope, $filters);
            } catch (\LengthException $limit) {
                // Keep authorized filter options accessible even if the initial scope is too large.
                return $scope + ['filters' => $filters, 'limitMessage' => $limit->getMessage()];
            }

            return $this->assemble($scope, $records, $filters);
        });
    }

    private function assemble(array $scope, array $records, array $filters): array
    {
        $projects = $scope['projects'];
        $period = $filters['period'];
        $portfolio = $projects->map(fn ($p) => ['project_id' => $p->id, 'registered' => $p->registered, 'start' => $p->actual_start_date, 'end' => $p->end_date,
            'state' => $p->status, 'system' => $p->production_system, 'commodity' => $p->commodity, 'municipality' => $p->municipality]);
        foreach ($records as $name => $rows) {
            $records[$name] = $rows->map(fn ($row) => (array) $row)->values();
        }
        $base = ['project' => 'Project', 'association' => 'Association'];
        $section = function ($title, $columns, $rows) use ($projects, $base) {
            return ['title' => $title, 'columns' => $base + $columns, 'rows' => $rows->map(function ($row) use ($projects) {
                $p = $projects[$row['project_id']];

                return ['project' => $p->project_code.' - '.$p->project_name, 'association' => $p->association] + $row;
            })->values()->all()];
        };
        $sections = [];
        $sections['portfolio'] = $section('Project Portfolio', ['municipality' => 'Municipality', 'commodity' => 'Commodity', 'system' => 'System', 'state' => 'Current status', 'registered' => 'Registered', 'start' => 'Actual start', 'end' => 'End'], $portfolio);
        $sections['cycles'] = $section('Production cycles', ['cycle' => 'Cycle', 'date' => 'Start', 'origin' => 'Entry', 'system' => 'System', 'state' => 'Current state', 'loss' => 'Loss closed', 'stocked' => 'Stocked count', 'dimensions' => 'Verified snapshot', 'density' => 'Stocking density'], $records['production']);
        $sections['harvest'] = $section('Harvests', ['cycle' => 'Cycle', 'date' => 'Harvest date', 'system' => 'System', 'kind' => 'Kind', 'quantity' => 'Harvest', 'unit' => 'Unit', 'weight_basis' => 'Weight basis', 'density' => 'Density at this harvest'], $records['harvest']);
        if ($scope['canFinance']) {
            $sections['sales'] = $section('Verified sales, uses and expenses', ['date' => 'Event date', 'kind' => 'Transaction', 'quantity' => 'Quantity', 'unit' => 'Unit', 'weight_basis' => 'Basis', 'revenue' => 'Revenue (PHP)', 'expense' => 'Expense (PHP)'], $records['finance']);
        }
        if ($scope['canInventory']) {
            $sections['delivery'] = $section('Delivery Accomplishment', ['item' => 'Input', 'unit' => 'Unit', 'approved' => 'Approved', 'period_received' => 'Period accepted', 'received' => 'Cumulative', 'remaining' => 'Remaining', 'held' => 'Held', 'accepted_excess' => 'Accepted excess', 'last_received_on' => 'Last entry'], $records['delivery']);
        }
        $sections['visits'] = $section('Monitoring Visits', ['date' => 'Visit date', 'follow_up' => 'Follow-up date'], $records['visits']);
        $sections['issues'] = $section('Issues and Corrective Actions', ['date' => 'Incident', 'category' => 'Category', 'severity' => 'Severity', 'state' => 'Current state', 'loss_state' => 'Loss review', 'corrective' => 'Corrective action', 'resolved_on' => 'Resolution date'], $records['issues']);
        if ($scope['staff']) {
            $sections['history'] = $section('Status history', ['date' => 'Effective date', 'previous' => 'Previous', 'current_status' => 'Changed to'], $records['history']);
        }
        $sections['commodity'] = $this->commodity($projects, $records['harvest'], $period);
        $sections['coverage'] = ['title' => 'Geographic Coverage', 'columns' => ['municipality' => 'Association municipality', 'association' => 'Association', 'count' => 'Projects'],
            'rows' => $projects->groupBy('association_id')->map(fn ($group) => ['municipality' => $group->first()->municipality, 'association' => $group->first()->association, 'count' => $group->count()])->values()->all()];
        if ($scope['canFinance']) {
            $byPeriod = $records['finance']->whereIn('kind', ['Sale', 'Expense'])->groupBy(fn ($row) => ReportTrends::label($row['date'], $period))
                ->map(fn ($group, $key) => ['period' => $key, 'revenue' => $this->sum($group, 'revenue'), 'expense' => $this->sum($group, 'expense')])->values()->all();
            $sections['amounts'] = ['title' => 'Verified amounts by period', 'columns' => ['period' => 'Period', 'revenue' => 'Revenue (PHP)', 'expense' => 'Expenses (PHP)'], 'rows' => $byPeriod];
        }
        $actions = $this->followUps($records);
        $sections['followup'] = $section('Needs Follow-up', ['date' => 'Relevant date', 'reason' => 'Flag', 'action' => 'Next action'], $actions);
        $timeline = $this->timeline($records, $filters);
        $events = $section('Timeline', ['date' => 'Event date', 'event' => 'Activity'], $timeline);
        $series = $timeline->countBy(fn ($row) => ReportTrends::label($row['date'], $period))->sortKeys()->map(fn ($n, $key) => ['period' => $key, 'actual' => $n])->values();
        $sections['activity'] = ['title' => 'Recorded activity by period', 'columns' => ['period' => 'Period', 'actual' => 'Events'], 'rows' => $series->all()];
        $summary = [['Projects in scope', $projects->count()], ['Associations', $projects->pluck('association_id')->unique()->count()],
            ['Harvest entries', $records['harvest']->count()], ['Visits', $records['visits']->count()], ['Follow-ups', $actions->count()]];
        if ($scope['canFinance']) {
            $summary[] = ['Verified revenue (PHP)', $this->sum($records['finance'], 'revenue')];
            $summary[] = ['Verified expenses (PHP)', $this->sum($records['finance'], 'expense')];
        }
        $notes = ['Portfolio and geography show current approved projects. Dates apply to events, including historical registrations. Status filters use current status.',
            'Cycles include starts, loss closures or harvests in the period. Receipt balances include effective entries through the end date. Held quantities are excluded from accepted stock.',
            'Summary figures cover the filtered scope.'.($scope['canFinance'] ? ' Verified expenses are presented separately. No SAAD net income is inferred from investment plans.' : ''),
            'Event counts include cycle starts, loss closures, harvests, verified transactions, visits, incidents, resolutions and authorized status changes.'];
        $keys = match ($filters['report']) {
            'comprehensive' => array_keys($sections),'production' => ['cycles', 'harvest', 'commodity'],'portfolio' => ['portfolio', 'history'],'sales' => ['sales', 'amounts'],
            default => [$filters['report']],
        };
        $selected = array_values(array_intersect_key($sections, array_flip($keys)));
        $report = array_shift($selected);
        $report['title'] = $scope['types'][$filters['report']].($filters['report'] === 'comprehensive' ? ' - Portfolio' : '');
        $report += ['sections' => $selected, 'summary' => $summary, 'notes' => $notes];
        $status = $projects->countBy('status')->map(fn ($n, $key) => ['period' => $key, 'actual' => $n])->values();

        $view = $scope + compact('filters', 'report', 'sections', 'events', 'series', 'status');
        if (in_array($filters['tab'], ['overview', 'diagnostics'], true)) {
            $view['charts'] = $this->trends->build($sections, $period);
            $view['issueCounts'] = $records['issues']->countBy('state');
        }

        return $view;
    }

    private function sum(Collection $rows, string $field): ?string
    {
        $values = $rows->pluck($field)->filter(fn ($value) => $value !== null);

        return $values->isEmpty() ? null : (string) $values->reduce(fn ($sum, $value) => $sum->plus((string) $value), BigDecimal::zero());
    }

    private function commodity(Collection $projects, Collection $harvest, string $period): array
    {
        $rows = $harvest->groupBy(fn ($r) => json_encode([ReportTrends::label($r['date'], $period), $projects[$r['project_id']]->commodity_id, $r['system'], $r['unit'], $r['weight_basis']], JSON_THROW_ON_ERROR))
            ->map(function ($group) use ($projects, $period) {
                $row = $group->first();

                return ['period' => ReportTrends::label($row['date'], $period), 'commodity' => $projects[$row['project_id']]->commodity, 'system' => $row['system'], 'unit' => $row['unit'],
                    'weight_basis' => $row['weight_basis'], 'count' => $group->count(), 'harvest' => $this->sum($group, 'quantity')];
            });

        return ['title' => 'Commodity Performance', 'columns' => ['period' => 'Period', 'commodity' => 'Commodity', 'system' => 'System', 'unit' => 'Unit', 'weight_basis' => 'Weight basis', 'count' => 'Harvest entries', 'harvest' => 'Harvest total'], 'rows' => $rows->values()->all()];
    }

    private function followUps(array $records): Collection
    {
        $actions = collect();
        $add = function ($row, $date, $reason, $action, $source, $severity = null) use ($actions) {
            $actions->push(['project_id' => $row['project_id'], 'date' => $date, 'reason' => $reason, 'action' => $action, 'source' => $source, 'severity' => $severity]);
        };
        foreach ($records['issues'] as $row) {
            if ($row['needs_reassessment']) {
                $add($row, $row['date'], 'Loss reassessment', 'Review the latest production loss.', 'issues', $row['severity']);
            } elseif ($row['state'] === 'open' && $row['loss_state'] !== 'legacy_closed') {
                $add($row, $row['date'], 'Open '.$row['category'].' issue', 'Review the issue and corrective action.', 'issues', $row['severity']);
            }
        }
        foreach ($records['delivery'] as $row) {
            if (BigDecimal::of($row['held'])->isPositive()) {
                $add($row, $row['last_received_on'], 'Held excess for '.$row['item'], 'Check the receipt and excess decision.', 'delivery');
            }
        }
        foreach ($records['visits'] as $row) {
            if ($row['follow_up'] && $row['follow_up'] >= now('Asia/Manila')->toDateString()) {
                $add($row, $row['follow_up'], 'Scheduled follow-up', 'Check the visit recommendations.', 'visits');
            }
        }

        return $actions->sortBy('date')->values();
    }

    private function timeline(array $records, array $filters): Collection
    {
        $events = collect();
        foreach (['production' => ['date' => 'Cycle started', 'loss' => 'Loss closed'], 'harvest' => ['date' => 'Harvest recorded'],
            'visits' => ['date' => 'Monitoring visit'], 'issues' => ['date' => 'Issue reported', 'resolved_on' => 'Issue resolved'],
            'finance' => ['date' => 'Verified transaction'], 'history' => ['date' => 'Status change']] as $source => $dates) {
            foreach ($records[$source] as $row) {
                foreach ($dates as $key => $event) {
                    $date = $row[$key];
                    if (! $date || $date < ($filters['from'] ?? '0001-01-01') || $date > ($filters['to'] ?? '9999-12-31')) {
                        continue;
                    }
                    $events->push(['project_id' => $row['project_id'], 'date' => $date, 'event' => $event]);
                }
            }
        }

        return $events->sortByDesc('date')->values();
    }
}
