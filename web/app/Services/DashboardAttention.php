<?php

namespace App\Services;

use App\Models\AssociationPosition;
use App\Models\FinanceEntryType;
use App\Models\ProductionCycleStatus;
use App\Models\Project;
use App\Models\ProjectAuditLog;
use App\Models\ProjectInput;
use App\Models\ProjectInputReceipt;
use App\Models\ProjectStatus;
use App\Models\ReceiptExcessStatus;
use App\Models\User;
use App\Services\Project\Finances;
use App\Support\ProjectSchema;
use Illuminate\Database\Eloquent\Builder as Records;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use stdClass;

final class DashboardAttention
{
    public function __construct(private Finances $finances, private AssociationAccountAccess $access) {}

    public function forMember(User $actor, string $association): ?LengthAwarePaginator
    {
        $secretary = $this->access->projectDutyMemberships($actor, AssociationPosition::Secretary)
            ->where('association_id', $association)->exists();
        $treasurer = $this->access->projectDutyMemberships($actor, AssociationPosition::Treasurer)
            ->where('association_id', $association)->exists();
        $queries = [];
        if ($secretary && ProjectSchema::meetingsAvailable()) {
            $queries[] = DB::table('association_meetings')->where('association_id', $association)
                ->where('status', 'scheduled')->where('starts_at', '<=', AssociationMeetings::databaseInstant(now()))
                ->whereExists(AssociationMeetings::eligibleApplicants()->selectRaw('1'))
                ->select('id', 'association_id as parent_id', 'id as project_id', 'title as detail')
                ->selectRaw("cast(starts_at as text) as queued_at, 'attendance' as kind");
        }
        if (ProjectSchema::available()) {
            $projects = Project::query()->visibleTo($actor)->where('association_id', $association)->activeForMonitoring();
            if (ProjectSchema::lossReviewAvailable()) {
                $queries[] = DB::table('project_issues as issue')
                    ->join('project_production_cycles as cycle', 'cycle.id', '=', 'issue.cycle_id')
                    ->whereColumn('issue.project_id', 'cycle.project_id')
                    ->whereIn('issue.project_id', (clone $projects)->whereIn('implementation_status', [ProjectStatus::Ongoing, ProjectStatus::Suspended])->select('id'))
                    ->where('cycle.status', ProductionCycleStatus::Growing)->where('issue.recorded_by', $actor->id)
                    ->where('issue.category', 'production_loss')->where('issue.loss_state', 'returned')
                    ->select('issue.id', 'issue.cycle_id as parent_id', 'issue.project_id', 'issue.title as detail')
                    ->selectRaw("cast(issue.submitted_at as text) as queued_at, 'loss' as kind");
            }
            array_push($queries, ...$this->projectTasks($actor, $projects, false, $secretary, $treasurer));
        }
        $queue = array_shift($queries);
        if (! $queue) {
            return null;
        }
        foreach ($queries as $query) {
            $queue->unionAll($query);
        }

        return DB::query()->fromSub($queue, 'attention')->orderBy('queued_at')->orderBy('kind')->orderBy('id')
            ->paginate(5, pageName: 'attention_page')->fragment('needs-attention')
            ->through(fn (stdClass $row) => $this->item($row, false));
    }

    public function addReviews(Builder $queue, User $actor, Records $projects): void
    {
        foreach ($this->projectTasks($actor, $projects, true, true, true) as $query) {
            $queue->unionAll($query);
        }
    }

    // Group by destination so each project tab appears once, ordered by its oldest outstanding record.
    private function projectTasks(User $actor, Records $projects, bool $review, bool $inputs, bool $finance): array
    {
        $tasks = [];
        if ($inputs && ProjectSchema::inventoryReviewAvailable()) {
            $tasks['excess'] = $this->excess($actor, $review);
            if (! $review) {
                $received = ProjectInputReceipt::query()->effective()->whereColumn('input_id', 'project_inputs.id')
                    ->selectRaw('coalesce(sum(quantity), 0)');
                $tasks['delivery'] = ProjectInput::query()->whereColumn('project_id', 'projects.id')
                    ->where('projects.implementation_status', '<>', ProjectStatus::Suspended)
                    ->whereNull('voided_at')->where('approved_quantity', '>', $received);
            }
        }
        if ($finance && ProjectSchema::financeReviewAvailable()) {
            foreach ([FinanceEntryType::Sales, FinanceEntryType::Expenses, FinanceEntryType::Uses] as $type) {
                $tasks[$type->value] = $this->finances->dashboardEntries($actor, $type, $review);
            }
        }

        $queries = [];
        foreach ($tasks as $kind => $records) {
            $rows = (clone $projects)->select('projects.id', 'projects.association_id as parent_id',
                'projects.id as project_id', 'projects.project_name as detail')
                ->selectSub($records->selectRaw('cast(min(submitted_at) as text)'), 'queued_at')
                ->selectRaw('cast(? as text) as kind', [$kind]);
            $queries[] = DB::query()->fromSub($rows, 'tasks')->whereNotNull('queued_at');
        }

        return $queries;
    }

    private function excess(User $actor, bool $review): Records
    {
        $receipts = ProjectInputReceipt::query()->whereDoesntHave('replacement')
            ->whereHas('input', fn (Records $input) => $input->whereColumn('project_id', 'projects.id')->whereNull('voided_at'))
            ->where('excess_status', $review ? ReceiptExcessStatus::Pending : ReceiptExcessStatus::Returned);
        if (! $review) {
            return $receipts;
        }

        // A correction made during this suspension can only be reviewed after resumption.
        $suspensions = ProjectAuditLog::query()->whereColumn('project_id', 'projects.id')
            ->where('action', 'project_suspend')->selectRaw('cast(count(*) as text)');
        $deferred = ProjectAuditLog::query()->whereColumn('project_id', 'projects.id')
            ->whereColumn('record_id', 'project_input_receipts.id')->where('action', 'receipt_corrected')
            ->where('new_values->defer_until_resume', $suspensions);

        return $receipts->where('recorded_by', '<>', $actor->id)->where(fn (Records $query) => $query
            ->where('projects.implementation_status', '<>', ProjectStatus::Suspended)->orWhereNotExists($deferred->toBase()));
    }

    public function item(stdClass $row, bool $review): array
    {
        $detail = $row->detail;
        if ($row->kind === 'loss') {
            return ['task' => 'Production loss report', 'detail' => $detail, 'status' => 'Returned', 'action' => 'Correct report',
                'url' => route('member.projects.show', ['project' => $row->project_id, 'tab' => 'production',
                    'cycle' => $row->parent_id, 'harvest_view' => 'harvests']).'#cycle-harvests'];
        }
        if ($row->kind === 'attendance') {
            return ['task' => 'Meeting attendance', 'detail' => $detail, 'status' => 'To finalize', 'action' => 'View meeting',
                'url' => route('member.meetings', ['association' => $row->parent_id, 'meeting' => $row->id])];
        }
        $task = match ($row->kind) {
            'delivery' => 'Outstanding delivery receipts',
            'excess' => 'Excess delivery',
            'sales' => 'Harvest sales',
            'uses' => 'Non-sale uses',
            'expenses' => 'Expenses',
        };
        $finance = FinanceEntryType::tryFrom($row->kind);
        $params = ['project' => $row->project_id, 'tab' => $finance ? 'finance' : 'inputs'];
        if ($finance) {
            $params['finance_type'] = $finance->value;
            if ($review) {
                $params['finance_view'] = 'pending';
            }
        }
        $url = route($review ? 'field-officer.projects.show' : 'member.projects.show', $params);
        $status = $review ? 'For Review' : ($row->kind === 'delivery' ? 'Incomplete' : 'Returned');
        $action = $review ? 'Review' : ($finance ? 'View records' : 'View inputs');

        return compact('task', 'detail', 'status', 'action', 'url');
    }
}
