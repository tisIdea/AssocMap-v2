<?php

namespace App\Services\Project;

use App\Http\Middleware\DevelopmentPreview;
use App\Models\AccountRole;
use App\Models\FinanceEntryType;
use App\Models\ProductionCycleStatus;
use App\Models\Project;
use App\Models\ProjectExpense;
use App\Models\ProjectFundingSource;
use App\Models\ProjectInput;
use App\Models\ProjectInvestmentPlan;
use App\Models\ProjectProductionCycle;
use App\Models\ProjectStatus;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class FinanceWorkspace
{
    public const PRODUCTION_CONTEXT = [
        'production_view', 'unit_search', 'cycle_status', 'funding', 'growing_page', 'history_page',
        'page', 'harvest_page', 'harvest_kind', 'harvest_from', 'harvest_to', 'harvest_view', 'selected_harvest',
    ];

    public function __construct(private Finances $finances, private ProjectStatusGuard $status) {}

    public function data(User $actor, Project $project, Request $request, ?ProjectProductionCycle $cycle = null): array
    {
        abort_unless($actor->can('recordFinance', $project) && ! $project->archived_at && ! $project->association->archived_at, 404);
        $pending = ! $cycle && $request->query('finance_view') === 'pending';
        $reviewer = $actor->can('reviewFinance', $project);
        abort_if($pending && ! $reviewer, 404);
        $types = FinanceEntryType::cases();
        if ($pending) {
            $types = array_filter($types, fn (FinanceEntryType $type) => $type !== FinanceEntryType::Investments);
        }
        $key = $request->query('finance_type', 'sales');
        $type = is_string($key) ? FinanceEntryType::tryFrom($key) : null;
        abort_unless(in_array($type, $types, true), 404);

        $id = $request->query('finance_entry');
        abort_unless($id === null || (is_string($id) && Str::isUuid($id)), 404);
        $entry = $id === null ? null : $this->finances->workspaceEntry($actor, $project, $type, $id, $cycle);
        $canWrite = ! DevelopmentPreview::enabled($request);
        $actions = $entry && $canWrite ? $this->finances->workspaceActions($actor, $project, $type, $entry) : [];
        $choices = $cycle || $pending || ! $canWrite ? [] : $this->choices($project);

        return compact('type', 'types', 'pending', 'reviewer', 'entry', 'actions', 'choices') + [
            'rows' => $this->finances->workspaceRecords($actor, $project, $type, $pending, $cycle)->withQueryString(),
            'summary' => $cycle ? $this->finances->summary($actor, $project, $cycle, workspace: true) : null,
        ] + self::recorder($actor, $project);
    }

    public static function recorder(User $actor, Project $project): array
    {
        $role = $actor->recognizedRole();

        return [
            'fallback' => $role !== AccountRole::AssociationMember,
            'foUnavailable' => $role === AccountRole::Admin && $project->association->currentFieldAssignment !== null,
        ];
    }

    private function choices(Project $project): array
    {
        $preparation = $project->workflow_status === ProjectStatus::NotStarted ? config('project-workflow.preparation_expenses') : [];
        $expense = $preparation !== [] || $this->status->allows($project, 'finance');
        $investment = $this->status->allows($project, 'stocking');

        return [
            'canExpense' => $expense,
            'canInvest' => $investment,
            'preparation' => $preparation,
            'purchases' => $expense ? ProjectInput::query()->where('project_id', $project->id)
                ->whereNull('voided_at')->where('funding_source', ProjectFundingSource::Association)
                ->whereNotIn('id', $project->expenses()->whereNotNull('input_id')->select('input_id'))
                ->when($preparation !== [], fn ($query) => $query->whereIn('category', array_values($preparation)))
                ->orderBy('item')->get(['id', 'item', 'category']) : collect(),
            'cycles' => $expense && $preparation === [] ? $project->cycles()->where('status', '<>', ProductionCycleStatus::Voided)
                ->with('unit.site')->orderByDesc('started_on')->orderByDesc('cycle_number')->get() : collect(),
            'expenses' => $investment ? ProjectExpense::query()->where('project_id', $project->id)->whereNull('cycle_id')
                ->whereIn('status', Finances::RESERVED)->where('incurred_on', '<=', now('Asia/Manila')->toDateString())
                ->whereNotIn('id', ProjectInvestmentPlan::query()->where('project_id', $project->id)->whereNotNull('expense_id')->select('expense_id'))
                ->orderByDesc('incurred_on')->get(['id', 'category', 'incurred_on', 'amount']) : collect(),
        ];
    }
}
