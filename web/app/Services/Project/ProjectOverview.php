<?php

namespace App\Services\Project;

use App\Models\AccountRole;
use App\Models\ProductionCycleStatus;
use App\Models\Project;
use App\Models\ProjectFundingSource;
use App\Models\ProjectInput;
use App\Models\ProjectIssueStatus;
use App\Models\ProjectSiteDamage;
use App\Models\ProjectUnitStatus;
use App\Models\User;
use App\Services\ProjectInputs;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ProjectOverview
{
    public function __construct(
        private InputReceipts $inputs,
        private ProjectInputs $inputProgress,
        private Issues $issues,
        private ProductionWorkspace $production,
        private FinanceWorkspace $finance,
    ) {}

    public function data(User $actor, Project $project, mixed $requestedTab, mixed $issueId = null): array
    {
        abort_unless($actor->can('view', $project), 404);
        $project->loadMissing(['association.barangay.municipality', 'association.currentFieldAssignment.officer:id,first_name,last_name', 'commodity']);
        $staff = $actor->recognizedRole() !== AccountRole::AssociationMember;
        $archived = $project->archived_at !== null || $project->association->archived_at !== null;
        $tabs = $this->tabs($actor, $project, $archived);
        $tab = $requestedTab === 'harvests' ? 'production' : ($requestedTab ?? 'overview');
        abort_unless(is_string($tab) && isset($tabs[$tab]), 404);

        if ($project->approval_document_id && $actor->can('downloadApprovalSource', Project::class)) {
            $project->load('approvalDocument:id,reference_number,issue_date');
        }

        $years = Schema::hasTable('project_inputs')
            ? ProjectInput::query()->where('project_id', $project->id)->whereNull('voided_at')
                ->where('funding_source', ProjectFundingSource::Saad)->whereNotNull('program_year')
                ->distinct()->orderByDesc('program_year')->pluck('program_year')
            : collect();

        $issue = null;
        if ($tab === 'issues' && $issueId !== null) {
            abort_unless(is_string($issueId) && Str::isUuid($issueId), 404);
            $issue = $this->issues->details($actor, $project, $issueId);
        }

        $records = match ($tab) {
            'overview' => $this->summary($project, $tabs),
            'inputs' => $this->inputs->inventory($actor, $project, workspace: true)->withQueryString(),
            'sites' => $this->sites($project, $staff),
            'production' => $this->production->data($actor, $project, $archived, request()),
            'finance' => $this->finance->data($actor, $project, request()),
            'issues' => $issue === null ? $this->issues->history($actor, $project)->withQueryString() : null,
            'history' => $project->auditLogs()->with('actor:id,first_name,last_name')
                ->orderByDesc('submitted_at')->orderByDesc('id')
                ->paginate(15, ['id', 'actor_id', 'action', 'effective_on', 'submitted_at'])->withQueryString(),
            'visits' => $project->visits()->where('field_officer_id', $actor->id)
                ->orderByDesc('visit_date')->orderByDesc('id')->paginate(15)->withQueryString(),
        };

        if ($tab === 'production' && request()->boolean('cycle_finance')) {
            $cycle = $records['cycle'] ?? null;
            abort_unless(isset($tabs['finance']) && $cycle && $cycle->status !== ProductionCycleStatus::Voided, 404);
            $records['finance'] = $this->finance->data($actor, $project, request(), $cycle);
        }

        return compact('project', 'staff', 'archived', 'tabs', 'tab', 'years', 'records', 'issue') + [
            'canRecordVisit' => $tab === 'visits' && $project->acceptsMonitoring() && $actor->can('recordVisit', $project),
        ];
    }

    private function tabs(User $actor, Project $project, bool $archived): array
    {
        return array_filter([
            'overview' => 'Overview',
            'inputs' => ! $archived && Schema::hasTable('project_inputs') && $actor->can('viewInputInventory', $project) ? 'Inputs & Receipts' : null,
            'sites' => Schema::hasTable('project_sites') && Schema::hasTable('project_units') ? 'Sites & Units' : null,
            'production' => Schema::hasTable('project_production_cycles') ? 'Production' : null,
            'finance' => ! $archived && Schema::hasTable('project_expenses') && Schema::hasTable('project_harvest_sales')
                && ($actor->can('reviewFinance', $project) || $actor->can('recordFinance', $project)) ? 'Financial Records' : null,
            'issues' => ! $archived && Schema::hasTable('project_issues') ? 'Issues' : null,
            'history' => Schema::hasTable('project_audit_logs') && $actor->can('viewAuditHistory', $project) ? 'History' : null,
            'visits' => ! $archived && Schema::hasTable('project_visits') && $actor->can('recordVisit', $project) ? 'Visit Reports' : null,
        ]);
    }

    private function summary(Project $project, array $tabs): array
    {
        $receipts = isset($tabs['inputs'])
            ? DB::query()->fromSub($this->inputProgress->records($project), 'input_progress')
                ->whereNotNull('approved_quantity')
                ->selectRaw('count(*) as approved, count(case when received_quantity >= approved_quantity then 1 end) as received')
                ->first()
            : null;

        return [
            'receipts' => $receipts,
            'sites' => isset($tabs['sites']) ? $project->sites()->whereNull('archived_at')->count() : null,
            'readyUnits' => isset($tabs['sites']) ? $project->units()->where('status', ProjectUnitStatus::Ready)
                ->whereHas('site', fn (Builder $sites) => $sites->whereNull('archived_at'))->count() : null,
            'damagedSites' => isset($tabs['sites']) && Schema::hasTable('project_site_damage')
                ? ProjectSiteDamage::query()->where('project_id', $project->id)->whereNull('cleared_at')
                    ->whereHas('site', fn (Builder $sites) => $sites->whereNull('archived_at'))->count() : null,
            'growingCycles' => isset($tabs['production']) ? $project->cycles()->where('status', ProductionCycleStatus::Growing)->count() : null,
            'openIssues' => isset($tabs['issues']) ? $project->issues()->where('status', ProjectIssueStatus::Open)->count() : null,
        ];
    }

    private function sites(Project $project, bool $staff): array
    {
        $sites = $project->sites()->whereNull('archived_at')->select($staff ? ['id', 'name', 'verified_on'] : ['id', 'name']);
        if (Schema::hasTable('project_site_damage')) {
            $sites->addSelect(['damaged' => ProjectSiteDamage::query()->whereColumn('site_id', 'project_sites.id')
                ->whereNull('cleared_at')->selectRaw('1')->limit(1)]);
        }

        return [
            'sites' => $sites->orderBy('name')->orderBy('id')->paginate(10, pageName: 'sites_page')->withQueryString(),
            'units' => $project->units()->with('site:id,name')->whereHas('site', fn (Builder $sites) => $sites->whereNull('archived_at'))
                ->orderBy('label')->orderBy('id')->paginate(15, pageName: 'units_page')->withQueryString(),
        ];
    }
}
