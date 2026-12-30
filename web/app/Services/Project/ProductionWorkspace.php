<?php

namespace App\Services\Project;

use App\Http\Middleware\DevelopmentPreview;
use App\Models\AccountRole;
use App\Models\AssociationPosition;
use App\Models\ProductionCycleStatus;
use App\Models\Project;
use App\Models\ProjectExpense;
use App\Models\ProjectFundingSource;
use App\Models\ProjectHarvestKind;
use App\Models\ProjectInput;
use App\Models\ProjectInvestmentPlan;
use App\Models\ProjectProductionCycle;
use App\Models\ProjectStatus;
use App\Models\ProjectStocking;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class ProductionWorkspace
{
    public function __construct(private Stocking $stocking, private ProductionCycles $cycles, private ProjectStatusGuard $status, private Harvests $harvests, private ProductionLosses $losses) {}

    public function data(User $actor, Project $project, bool $archived, Request $request): array
    {
        $canWrite = ! $archived && ! DevelopmentPreview::enabled($request);
        $canRecord = $canWrite && ! FallbackContext::fieldOfficerBlocked($actor, $project, AssociationPosition::Treasurer);
        $stock = $canRecord && $actor->can('recordStocking', $project) && $this->status->allowsSiteAction($project, 'stocking');
        $register = $canWrite && $actor->can('registerExistingCycle', $project) && $this->status->allowsSiteAction($project, 'register_cycle');
        $admin = $canWrite && $actor->can('correctEntry', $project);
        $defaults = $admin && $this->status->allowsSiteAction($project, 'stocking');
        $monitor = ! $archived && $actor->can('monitorProduction', $project);
        $defaultSection = match (true) {
            $request->query('tab') === 'harvests' => 'harvests',
            in_array($request->query('cycle_status'), ['completed', 'lost'], true) => 'cycles',
            default => 'active',
        };
        $section = $request->query('production_view', $defaultSection);
        abort_unless(in_array($section, ['active', 'harvests', 'cycles'], true), 404);
        $canHistory = ! $archived && $actor->can('view', $project);
        $permissions = compact('stock', 'register', 'defaults', 'monitor', 'section', 'canHistory', 'admin');

        if ($request->has('cycle')) {
            return $permissions + $this->detail($actor, $project, $request, $admin, $canWrite, $archived);
        }

        $group = $request->query('cycle_status');
        $funding = $request->query('funding');
        $search = $request->query('unit_search');
        $search = is_string($search) ? Str::limit(trim($search), 100, '') : '';
        $funding = is_string($funding) ? ProjectFundingSource::tryFrom($funding)?->value : null;
        $cycleStatuses = [ProductionCycleStatus::Completed, ProductionCycleStatus::Lost];
        if ($actor->can('viewAuditHistory', $project)) {
            $cycleStatuses[] = ProductionCycleStatus::Voided;
        }
        $group = is_string($group) ? ProductionCycleStatus::tryFrom($group) : null;
        $group = in_array($group, $cycleStatuses, true) ? $group : null;
        $counts = $project->cycles()->where('status', '<>', ProductionCycleStatus::Voided)
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $totals = $project->harvests()->effective()->selectRaw('weight_basis, sum(quantity) as total')
            ->groupBy('weight_basis')->orderBy('weight_basis')->pluck('total', 'weight_basis');
        $filters = ['search' => $search, 'funding' => $funding, 'group' => $group?->value];
        $result = $permissions + [
            'summary' => ['Growing Cycles' => $counts['growing'] ?? 0, 'Completed Cycles' => $counts['completed'] ?? 0, 'Lost Cycles' => $counts['lost'] ?? 0],
            'totals' => $totals, 'filters' => $filters, 'cycleStatuses' => $cycleStatuses,
        ];
        if ($section === 'harvests') {
            return $result + $this->projectHistory($project, $request, $search, $canHistory);
        }

        $query = $this->withPlantedWeight($project)->with('unit.site:id,name')
            ->when($funding, fn (Builder $cycles) => $cycles->where('funding_source', $funding))
            ->when($search !== '', fn (Builder $cycles) => $cycles->whereHas('unit', fn (Builder $units) => $this->matchUnit($units, $search)))
            ->withExists(['issues as pending_loss' => fn ($issues) => $issues->unresolvedLoss()])
            ->withSum(['harvests as harvested_kg' => fn (Builder $rows) => $rows->whereNull('voided_at')], 'quantity')
            ->withMax(['harvests as final_on' => fn (Builder $rows) => $rows->whereNull('voided_at')->where('kind', ProjectHarvestKind::Final)], 'harvest_date')
            ->orderByDesc('started_on')->orderByDesc('id');

        if ($section === 'cycles') {
            return $result + ['history' => $this->page($query->whereIn('status', $group ? [$group] : $cycleStatuses), 'history_page')];
        }

        return $result + [
            'active' => $this->page($query->where('status', ProductionCycleStatus::Growing), 'growing_page'),
            'startOptions' => $stock || $register ? $this->startOptions($actor, $project) : [],
            'readyCount' => $stock || $register ? $this->stocking->availableUnits($project)->count() : null,
            'recordHarvest' => $canRecord && $actor->can('recordHarvest', $project) && in_array($project->workflow_status, [ProjectStatus::Ongoing, ProjectStatus::Suspended], true),
        ];
    }

    private function projectHistory(Project $project, Request $request, string $search, bool $allowed): array
    {
        $kind = $request->query('harvest_kind');
        $kind = is_string($kind) ? ProjectHarvestKind::tryFrom($kind) : null;
        $from = $this->filterDate($request->query('harvest_from'));
        $to = $this->filterDate($request->query('harvest_to'));

        return [
            'harvestFilters' => ['kind' => $kind?->value, 'from' => $from, 'to' => $to],
            'harvestHistory' => $allowed ? $project->harvests()->effective()->with('cycle.unit.site:id,name')
                ->when($search !== '', fn (Builder $rows) => $rows->whereHas('cycle.unit', fn (Builder $units) => $this->matchUnit($units, $search)))
                ->when($kind, fn (Builder $rows) => $rows->where('kind', $kind))
                ->when($from, fn (Builder $rows) => $rows->where('harvest_date', '>=', $from))
                ->when($to, fn (Builder $rows) => $rows->where('harvest_date', '<=', $to))
                ->orderByDesc('harvest_date')->orderByDesc('id')->paginate(15)->withQueryString() : null,
        ];
    }

    private function matchUnit(Builder $units, string $search): void
    {
        $units->where(fn (Builder $query) => $query->whereLike('label', '%'.$search.'%')
            ->orWhereHas('site', fn (Builder $sites) => $sites->whereLike('name', '%'.$search.'%')));
    }

    private function filterDate(mixed $value): ?string
    {
        return is_string($value) && preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $value, $date)
            && checkdate((int) $date[2], (int) $date[3], (int) $date[1]) ? $value : null;
    }

    private function withPlantedWeight(Project $project): Builder
    {
        return $project->cycles()->getQuery()->select('project_production_cycles.*')->addSelect([
            'planted_kg' => ProjectStocking::query()->select('quantity_used')
                ->whereColumn('cycle_id', 'project_production_cycles.id')
                ->whereHas('input', fn ($query) => $query->whereRaw("lower(unit) = 'kg'"))->limit(1),
        ]);
    }

    private function page(Builder $query, string $page): LengthAwarePaginator
    {
        return $query->paginate(15, pageName: $page)->withQueryString()->through(fn (ProjectProductionCycle $cycle) => [
            'cycle' => $cycle, 'density' => UnitDimensions::density($cycle, $cycle->stocked_count, $cycle->planted_kg), 'date' => $this->cycles->forecast($cycle)['expected_harvest_on'],
            'performance' => $cycle->status === ProductionCycleStatus::Voided ? null
                : $this->harvests->comparison($cycle, (string) ($cycle->harvested_kg ?? 0), $cycle->final_on),
        ]);
    }

    private function detail(User $actor, Project $project, Request $request, bool $admin, bool $canWrite, bool $archived): array
    {
        $id = $request->query('cycle');
        abort_unless(is_string($id) && Str::isUuid($id), 404);
        $cycle = $this->withPlantedWeight($project)->with('unit.site:id,name', 'commodity:id,name')->findOrFail($id);
        $stocking = $admin ? $cycle->stocking()->whereNull('voided_at')->with('input:id,unit,voided_at')->first() : null;
        $block = $admin ? $this->stocking->correctionBlock($cycle, $stocking) : null;
        if ($stocking?->input && $stocking->input->voided_at !== null) {
            $block ??= 'The linked stocking input is unavailable.';
        }
        $voidBlock = $admin && $block === null && $this->stocking->voidBlocked($cycle)
            ? 'This cycle has a forecast adjustment, issue, or financial record linked to it.' : $block;
        $growing = $cycle->status === ProductionCycleStatus::Growing;

        return [
            'cycle' => $cycle,
            'dimensions' => UnitDimensions::summary($cycle),
            'density' => UnitDimensions::density($cycle, $cycle->stocked_count, $cycle->planted_kg),
            'dimensionMethods' => $canWrite && $growing && ! $cycle->dimension_kind && $actor->can('inspectUnit', $project)
                && $this->status->allowsSiteAction($project, 'unit_or_damage')
                ? UnitDimensions::methods($cycle->commodity->name, $cycle->production_system) : [],
            'current' => $this->cycles->forecast($cycle),
            'adjust' => $canWrite && $growing && $actor->can('adjustCycle', $project)
                && in_array($project->workflow_status, [ProjectStatus::Ongoing, ProjectStatus::Suspended], true),
            'correct' => $admin && $block === null && $this->status->allowsSiteAction($project, 'stocking'),
            'void' => $admin && $voidBlock === null && $this->status->allowsSiteAction($project, 'void_stocking'),
            'blocked' => $admin && $growing ? array_unique(array_filter([$block, $voidBlock])) : [],
            'allocatedKg' => mb_strtolower($stocking?->input?->unit ?? '') === 'kg' ? $stocking->quantity_used : null,
            'harvest' => $archived || $cycle->status === ProductionCycleStatus::Voided
                ? null : $this->harvestWorkspace($actor, $project, $cycle, $request, $canWrite),
        ];
    }

    private function harvestWorkspace(User $actor, Project $project, ProjectProductionCycle $cycle, Request $request, bool $canWrite): array
    {
        $view = $request->query('harvest_view', 'summary');
        abort_unless(in_array($view, ['summary', 'harvests', 'history', 'performance'], true), 404);
        $history = $actor->can('view', $project);
        abort_if($view === 'history' && ! $history, 403);

        $growing = $cycle->status === ProductionCycleStatus::Growing;
        $mayOperate = $canWrite && $this->status->allowsHarvestOperation($project, $cycle);
        $loss = $cycle->issues()->where('category', 'production_loss')
            ->with('recordedBy:id,first_name,last_name')
            ->orderByRaw("case when loss_state in ('pending', 'returned') then 0 else 1 end")
            ->latest('submitted_at')->latest('id')->first();
        $pending = $loss && in_array($loss->loss_state, ['pending', 'returned'], true) ? $loss : null;
        $actions = $canWrite ? $this->losses->actions($actor, $project, $cycle, $pending) : [];
        $commands = [];
        foreach ($actions as $action => $label) {
            $commands[$action === 'report' ? 'loss' : 'loss-'.$action] = $label;
        }
        $role = $actor->recognizedRole();

        return [
            'view' => $view, 'history' => $history, 'record' => $mayOperate && $growing && $actor->can('recordHarvest', $project)
                && ! FallbackContext::fieldOfficerBlocked($actor, $project, AssociationPosition::Treasurer),
            'loss' => $loss, 'pendingLoss' => $pending, 'lossActions' => $commands,
            'yieldKg' => isset($actions['confirm']) || isset($actions['direct']) ? (string) $this->losses->yieldKg($cycle) : null,
            'admin' => $role === AccountRole::Admin,
            'correct' => $canWrite && $actor->can('correctEntry', $project),
            'fallback' => FinanceWorkspace::recorder($actor, $project)['fallback'],
            'foReason' => $role === AccountRole::Admin && $project->association->currentFieldAssignment !== null,
            'seaweed' => mb_strtolower($project->commodity?->name ?? '') === 'seaweed',
        ];
    }

    private function startOptions(User $actor, Project $project): array
    {
        return [
            'sites' => $project->sites()->whereNull('archived_at')->select(['id', 'name', 'production_ready'])->withExists(['damageReports as damaged' => fn (Builder $query) => $query->whereNull('cleared_at')])
                ->orderBy('name')->get(),
            'restockedUnits' => $project->cycles()->whereIn('status', [ProductionCycleStatus::Completed, ProductionCycleStatus::Lost])
                ->whereNotNull('unit_id')->distinct()->pluck('unit_id'),
            'investments' => ProjectInvestmentPlan::query()->visibleTo($actor)->where('project_id', $project->id)->whereNull('cycle_id')
                ->where(fn (Builder $plans) => $plans->whereNull('expense_id')->orWhereHas('expense', fn (Builder $expenses) => $expenses
                    ->where('project_id', $project->id)->whereNull('cycle_id')
                    ->whereIn('input_id', ProjectExpense::query()->from('project_expenses AS active_expense')
                        ->where('active_expense.project_id', $project->id)->whereNull('active_expense.cycle_id')
                        ->whereIn('active_expense.input_id', ProjectInput::query()->where('project_id', $project->id)->whereNull('voided_at')->select('id'))
                        ->whereIn('active_expense.status', Finances::RESERVED)->select('active_expense.input_id'))))
                ->with('expense:id,input_id')->orderByDesc('planned_on')->orderBy('id')->get(['id', 'planned_on', 'expense_id'])
                ->map(fn (ProjectInvestmentPlan $plan) => [
                    'id' => $plan->id, 'date' => $plan->planned_on->toDateString(), 'input' => $plan->expense?->input_id, 'linked' => $plan->expense_id !== null,
                ]),
            'fallback' => FinanceWorkspace::recorder($actor, $project)['fallback'],
            'foReason' => $actor->recognizedRole() === AccountRole::Admin && $project->association->currentFieldAssignment !== null,
        ];
    }
}
