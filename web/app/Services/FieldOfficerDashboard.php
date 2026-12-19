<?php

namespace App\Services;

use App\Models\Association;
use App\Models\Membership;
use App\Models\Project;
use App\Models\User;
use App\Support\ProjectSchema;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Carbon\WeekDay;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use stdClass;

class FieldOfficerDashboard
{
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
        $activeCount = 0;
        $progress = null;
        $upcoming = collect();

        if ($associations->isNotEmpty() && ProjectSchema::available()) {
            $projects = Project::query()->whereIn('projects.association_id', $associationIds)
                ->whereNull('projects.archived_at')->whereNotIn('projects.implementation_status', ['Completed', 'Cancelled']);
            $activeCount = (clone $projects)->count();
            if ($activeCount > 0) {
                $this->addProjectAttention($attentionQuery, $projects);
                $progress = $this->deliveryProgress($projects, $today);
                $upcoming = $this->upcoming($projects, $today);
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
        if (Schema::hasTable('project_receipt_submissions')) {
            $attention->unionAll($this->projectRows('project_receipt_submissions as receipt', 'receipt.project_id', $projects)
                ->join('project_deliveries as plan', 'plan.id', '=', 'receipt.planned_delivery_id')
                ->whereNull('receipt.confirmed_delivery_id')->where('plan.status', 'scheduled')
                ->select('receipt.id', 'plan.id as parent_id', 'receipt.project_id', 'plan.item as detail')
                ->selectRaw("cast(receipt.submitted_at as text) as queued_at, 'receipt' as kind"));
        }
        if (Schema::hasTable('project_batch_receipts')) {
            $attention->unionAll(DB::table('project_batch_receipts as receipt')
                ->join('project_input_batches as batch', 'batch.id', '=', 'receipt.batch_id')
                ->joinSub((clone $projects)->select('id', 'project_name'), 'project', 'project.id', '=', 'batch.project_id')
                ->whereNull('receipt.confirmed_at')
                ->select('receipt.id', 'batch.id as parent_id', 'batch.project_id', 'project.project_name as detail')
                ->selectRaw("cast(receipt.delivered_on as text) as queued_at, 'batch_receipt' as kind"));
        }
        if (Schema::hasColumns('project_sites', ['readiness', 'installation_completed_on'])) {
            $attention->unionAll($this->projectRows('project_sites as site', 'site.project_id', $projects)
                ->whereNull('site.archived_at')->whereIn('site.readiness', ['pending', 'unverified'])
                ->whereNotNull('site.installation_completed_on')
                ->select('site.id', 'site.id as parent_id', 'site.project_id', 'site.name as detail')
                ->selectRaw("cast(site.installation_completed_on as text) as queued_at, 'site' as kind"));
        }
    }

    private function attentionItem(stdClass $row): array
    {
        [$task, $status, $action, $url] = match ($row->kind) {
            'roster' => ['Roster import awaiting review', 'Pending', 'Review', route('field-officer.associations.roster.create', $row->id)],
            'receipt' => ['Delivery receipt to confirm', 'For Review', 'Confirm', route('field-officer.projects.schedule', [
                'project' => $row->project_id, 'activity' => $row->parent_id, 'submission' => $row->id,
            ])],
            'batch_receipt' => ['Delivery receipt to confirm', 'For Review', 'Confirm', route('projects.inputs', [
                'project' => $row->project_id, 'batch' => $row->parent_id,
            ])],
            'site' => ['Site awaiting verification', 'Pending Ready', 'Verify', route('projects.site-readiness', $row->project_id)],
        };

        return compact('task', 'status', 'action', 'url') + ['detail' => $row->detail];
    }

    private function deliveryProgress(EloquentBuilder $projects, CarbonImmutable $today): ?array
    {
        if (! Schema::hasColumn('project_deliveries', 'is_input_plan')) {
            return null;
        }

        $plans = $this->projectRows('project_deliveries as plan', 'plan.project_id', $projects)
            ->where('plan.is_input_plan', true)->whereNull('plan.planned_delivery_id')
            ->where('plan.status', '<>', 'cancelled');
        if (Schema::hasColumn('project_deliveries', 'input_batch_id')) {
            $plans->whereNull('plan.input_batch_id');
        }
        $plan = $plans->orderBy('project.project_name')->orderBy('project.id')->orderBy('plan.id')
            ->first(['plan.id', 'plan.project_id', 'plan.item', 'plan.unit', 'plan.quantity']);
        if ($plan === null) {
            return null;
        }

        $planIds = DB::table('project_deliveries')->where('project_id', $plan->project_id)->where('id', $plan->id)->select('id');
        $hasBatches = Schema::hasColumn('project_deliveries', 'approval_input_id');
        if ($hasBatches) {
            $planIds->orWhere(fn (Builder $rows) => $rows->where('project_id', $plan->project_id)->where('approval_input_id', $plan->id));
        }
        $receipts = ProjectInputs::confirmed(DB::table('project_deliveries'))->where('project_id', $plan->project_id)
            ->whereIn('planned_delivery_id', $planIds)->where('delivered_on', '<=', $today->toDateString());
        $start = $today->startOfWeek(WeekDay::Monday)->subWeeks(2);
        $received = BigDecimal::of((clone $receipts)->where('delivered_on', '<', $start->toDateString())->sum('quantity'));
        $weeklyReceipts = $receipts->where('delivered_on', '>=', $start->toDateString())
            ->selectRaw('delivered_on, sum(quantity) as total')->groupBy('delivered_on')->pluck('total', 'delivered_on');
        $planned = BigDecimal::of($plan->quantity);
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
            'url' => $hasBatches
                ? route('projects.inputs', $plan->project_id)
                : route('field-officer.projects.schedule', ['project' => $plan->project_id, 'activity' => $plan->id]),
        ];
    }

    private function upcoming(EloquentBuilder $projects, CarbonImmutable $today): Collection
    {
        $bounds = [$today->toDateString(), $today->addDays(6)->toDateString()];
        $events = $this->projectRows('project_trainings as training', 'training.project_id', $projects)
            ->where('training.status', 'scheduled')->whereBetween('training.scheduled_on', $bounds)
            ->select('training.id', 'training.project_id', 'training.scheduled_on as activity_date', 'training.title')
            ->selectRaw("'training' as kind");

        if (Schema::hasColumn('project_deliveries', 'deferred_reason')) {
            $deliveries = $this->projectRows('project_deliveries as plan', 'plan.project_id', $projects)
                ->where('plan.status', 'scheduled')->whereNull('plan.planned_delivery_id')->whereNull('plan.deferred_reason')
                ->whereBetween('plan.scheduled_on', $bounds);
            if (Schema::hasColumn('project_deliveries', 'input_batch_id')) {
                $deliveries->whereNull('plan.input_batch_id');
            }
            $events->unionAll($deliveries->select('plan.id', 'plan.project_id', 'plan.scheduled_on as activity_date', 'plan.item as title')
                ->selectRaw("'delivery' as kind"));
        }
        if (Schema::hasTable('project_input_batches')) {
            $batches = $this->projectRows('project_input_batches as batch', 'batch.project_id', $projects)
                ->whereBetween('batch.scheduled_on', $bounds)
                ->whereExists(fn (Builder $lines) => $lines->from('project_deliveries')->whereColumn('input_batch_id', 'batch.id')
                    ->where('status', 'scheduled')->selectRaw('1'));
            $events->unionAll((clone $batches)->whereNull('batch.deferred_reason')
                ->select('batch.id', 'batch.project_id', 'batch.scheduled_on as activity_date', 'project.project_name as title')
                ->selectRaw("'batch' as kind"));
            if (Schema::hasColumn('project_sites', 'readiness')) {
                $events->unionAll($batches->join('project_sites as site', 'site.id', '=', 'batch.site_id')
                    ->whereNull('site.archived_at')->whereIn('site.readiness', ['pending', 'unverified', 'returned'])
                    ->select('site.id', 'site.project_id')->selectRaw("min(batch.scheduled_on) as activity_date, site.name as title, 'readiness' as kind")
                    ->groupBy('site.id', 'site.project_id', 'site.name'));
            }
        }

        return DB::query()->fromSub($events, 'upcoming')->orderBy('activity_date')->orderBy('kind')->orderBy('id')->get();
    }

    private function projectRows(string $table, string $foreignKey, EloquentBuilder $projects): Builder
    {
        return DB::table($table)->joinSub((clone $projects)->select('id', 'project_name'), 'project', 'project.id', '=', $foreignKey);
    }
}
