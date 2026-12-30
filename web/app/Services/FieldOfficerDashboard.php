<?php

namespace App\Services;

use App\Models\Association;
use App\Models\Membership;
use App\Models\Project;
use App\Models\ProjectInputReceipt;
use App\Models\ProjectIssueStatus;
use App\Models\ProjectUnitStatus;
use App\Models\User;
use App\Support\ProjectSchema;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Carbon\WeekDay;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use stdClass;

class FieldOfficerDashboard
{
    public function __construct(private DashboardAttention $tasks) {}

    public function forOfficer(User $officer, bool $allAttention = false): array
    {
        $today = CarbonImmutable::now('Asia/Manila')->startOfDay();
        $date = $today->toDateString();
        $assigned = Association::query()->visibleTo($officer);
        $associationIds = (clone $assigned)->select('associations.id');
        $rosterCounts = Membership::query()->whereIn('association_id', $associationIds)->currentOn($date)
            ->selectRaw('association_id, count(*) as roster_count')->groupBy('association_id');
        $associations = $assigned->leftJoinSub($rosterCounts, 'roster', 'roster.association_id', '=', 'associations.id')
            ->with('barangay.municipality')->orderBy('associations.name')->orderBy('associations.id')
            ->get(['associations.*', 'roster.roster_count']);

        $attentionQuery = DB::table('associations')->whereIn('id', $associationIds)
            ->where('initial_roster_pending', true)
            ->select('id', 'id as parent_id', 'id as project_id', 'name as detail')
            ->selectRaw("cast(created_at as text) as queued_at, 'roster' as kind");
        if ($associations->isNotEmpty() && ProjectSchema::membershipAttendanceAvailable()) {
            $attentionQuery->unionAll(DB::table('membership_applications as application')
                ->join('associations as association', 'association.id', '=', 'application.association_id')
                ->whereIn('application.association_id', $associationIds)->where('application.status', 'submitted')
                ->groupBy('association.id', 'association.name')
                ->select('association.id', 'association.id as parent_id', 'association.id as project_id', 'association.name as detail')
                ->selectRaw("cast(min(application.submitted_at) as text) as queued_at, 'applications' as kind"));
        }
        $activeCount = 0;
        $progress = null;
        $upcoming = collect();

        if ($associations->isNotEmpty() && ProjectSchema::available()) {
            $projects = Project::query()->whereIn('projects.association_id', $associationIds)->activeForMonitoring();
            $activeCount = (clone $projects)->count();
            if ($activeCount > 0) {
                $this->addProjectAttention($attentionQuery, $projects);
                $this->tasks->addReviews($attentionQuery, $officer, $projects);
                $progress = $this->deliveryProgress($projects, $today);
                if (ProjectSchema::trainingSchedulingAvailable()) {
                    $upcoming = $this->projectRows('project_trainings as training', 'training.project_id', $projects)
                        ->where('training.status', 'Scheduled')
                        ->whereBetween('training.scheduled_on', [$date, $today->addDays(6)->toDateString()])
                        ->orderBy('training.scheduled_on')->orderBy('training.scheduled_time')->orderBy('training.id')
                        ->selectRaw("'training' as kind, training.title, training.scheduled_on as activity_date")
                        ->get();
                }
            }
        }

        $queue = DB::query()->fromSub($attentionQuery, 'attention')
            ->orderBy('queued_at')->orderBy('kind')->orderBy('id');
        $pendingCount = (clone $queue)->reorder()->count();
        $attentionPages = $allAttention
            ? $queue->paginate(25, pageName: 'review_page', total: $pendingCount)->appends('attention', 'all')
            : null;
        $attention = $attentionPages?->getCollection() ?? $queue->limit(3)->get();

        return [
            'assignedCount' => $associations->count(),
            'activeCount' => $activeCount,
            'rosterCount' => $associations->sum('roster_count'),
            'pendingCount' => $pendingCount,
            'associations' => $associations,
            'attention' => $attention->map($this->attentionItem(...)),
            'attentionPages' => $attentionPages,
            'progress' => $progress,
            'upcoming' => $upcoming,
        ];
    }

    private function addProjectAttention(Builder $attention, EloquentBuilder $projects): void
    {
        $attention->unionAll($this->projectRows('project_issues as issue', 'issue.project_id', $projects)
            ->where('issue.status', ProjectIssueStatus::Open->value)
            ->where(fn ($row) => $row->whereNull('issue.loss_state')->orWhere('issue.loss_state', '<>', 'legacy_closed'))
            ->select('issue.id', 'issue.id as parent_id', 'issue.project_id', 'issue.title as detail')
            ->selectRaw("cast(issue.submitted_at as text) as queued_at, 'issue' as kind"));
        if (Schema::hasTable('project_units')) {
            $attention->unionAll($this->projectRows('project_sites as site', 'site.project_id', $projects)
                ->whereNull('site.archived_at')
                ->whereExists(DB::table('project_units')->whereColumn('site_id', 'site.id')->where('status', ProjectUnitStatus::Planned))
                ->whereNotExists(DB::table('project_site_damage')->whereColumn('site_id', 'site.id')->whereNull('cleared_at'))
                ->select('site.id', 'site.id as parent_id', 'site.project_id', 'site.name as detail')
                ->selectRaw("cast(null as text) as queued_at, 'inspection' as kind"));
        }
        $attention->unionAll($this->projectRows('project_site_damage as damage', 'damage.project_id', $projects)
            ->join('project_sites as site', 'site.id', '=', 'damage.site_id')
            ->whereNull('damage.cleared_at')->whereNull('site.archived_at')
            ->select('damage.id', 'site.id as parent_id', 'damage.project_id', 'site.name as detail')
            ->selectRaw("cast(damage.incident_on as text) as queued_at, 'damage' as kind"));
    }

    private function attentionItem(stdClass $row): array
    {
        if (! in_array($row->kind, ['roster', 'issue', 'damage', 'inspection', 'applications'], true)) {
            return $this->tasks->item($row, true);
        }
        [$task, $status, $action, $url] = match ($row->kind) {
            'applications' => ['Membership applications', 'For Review', 'Verify', route('field-officer.workspace.member-applications', [
                'association' => $row->id, 'status' => 'submitted',
            ])],
            'roster' => ['Roster import awaiting review', 'Pending', 'Review', route('field-officer.associations.roster.create', $row->id)],
            'issue' => ['Open project issue', 'Open', 'Review', route('field-officer.projects.show', [
                'project' => $row->project_id, 'tab' => 'issues', 'issue' => $row->parent_id,
            ])],
            'inspection' => ['Production unit inspection', 'Planned', 'View units', route('field-officer.projects.show', [
                'project' => $row->project_id, 'tab' => 'sites', 'section' => 'units', 'site' => $row->id,
            ])],
            'damage' => ['Site damage', 'Damaged', 'View sites', route('field-officer.projects.show', [
                'project' => $row->project_id, 'tab' => 'sites',
            ])],
        };

        return compact('task', 'status', 'action', 'url') + ['detail' => $row->detail];
    }

    private function deliveryProgress(EloquentBuilder $projects, CarbonImmutable $today): ?array
    {
        $plan = $this->projectRows('project_inputs as input', 'input.project_id', $projects)
            ->whereNotNull('input.approved_quantity')->whereNull('input.voided_at')
            ->orderBy('project.project_name')->orderBy('project.id')->orderBy('input.id')
            ->first(['input.id', 'input.project_id', 'input.item', 'input.unit', 'input.approved_quantity']);
        if ($plan === null) {
            return null;
        }

        $receipts = ProjectInputReceipt::query()->effective()->where('input_id', $plan->id)
            ->where('received_on', '<=', $today->toDateString())->toBase();
        $start = $today->startOfWeek(WeekDay::Monday)->subWeeks(2);
        $received = BigDecimal::of((clone $receipts)->where('received_on', '<', $start->toDateString())->sum('quantity'));
        $weeklyReceipts = $receipts->where('received_on', '>=', $start->toDateString())
            ->selectRaw('received_on, sum(quantity) as total')->groupBy('received_on')->pluck('total', 'received_on');
        $planned = BigDecimal::of($plan->approved_quantity);
        $weeks = [];
        for ($index = 0; $index < 3; $index++) {
            $week = $start->addWeeks($index);
            $end = $week->addDays(6);
            foreach ($weeklyReceipts as $day => $quantity) {
                if ($day >= $week->toDateString() && $day <= $end->toDateString()) {
                    $received = $received->plus($quantity);
                }
            }
            $weeks[] = [
                'week' => $week->format('M j'),
                'percent' => $received->multipliedBy(100)->dividedBy($planned, 0, RoundingMode::HalfUp)->toInt(),
            ];
        }

        return [
            'item' => StockingMaterial::deliveryLabel($plan->item),
            'unit' => $plan->unit,
            'planned' => (string) $planned->stripTrailingZeros(),
            'received' => (string) $received->stripTrailingZeros(),
            'percent' => $weeks[2]['percent'],
            'weeks' => $weeks,
            'url' => route('field-officer.projects.schedule', ['project' => $plan->project_id, 'activity' => $plan->id]),
        ];
    }

    private function projectRows(string $table, string $foreignKey, EloquentBuilder $projects): Builder
    {
        return DB::table($table)->joinSub((clone $projects)->select('id', 'project_name'), 'project', 'project.id', '=', $foreignKey);
    }
}
