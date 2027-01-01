<?php

namespace App\Services\Project;

use App\Http\Middleware\DevelopmentPreview;
use App\Http\Requests\ProjectTrainingListRequest;
use App\Models\AccountRole;
use App\Models\ProductionCycleStatus;
use App\Models\Project;
use App\Models\ProjectFundingSource;
use App\Models\ProjectInput;
use App\Models\ProjectSiteDamage;
use App\Models\ProjectUnitStatus;
use App\Models\User;
use App\Services\ProjectInputs;
use App\Services\TrainingCalendar;
use App\Support\ProjectSchema;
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
        private ProjectStatusTransitions $status,
        private ProjectStatusGuard $statusGuard,
        private TrainingCalendar $training,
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
            $issue = $this->issues->details($actor, $project, $issueId, workspace: true);
        }

        $records = match ($tab) {
            'overview' => $this->summary($project, $tabs),
            'inputs' => $this->inputs->inventory($actor, $project, workspace: true)->withQueryString(),
            'sites' => $this->sites($project, $staff),
            'production' => $this->production->data($actor, $project, $archived, request()),
            'finance' => $this->finance->data($actor, $project, request()),
            'trainings' => $this->training->projectList(app(ProjectTrainingListRequest::class), $actor, $project),
            'issues' => $this->issues->history($actor, $project)->appends(['tab' => 'issues']),
            'history' => $project->auditLogs()->with('actor:id,first_name,last_name')
                ->orderByDesc('submitted_at')->orderByDesc('id')
                ->paginate(15, ['id', 'actor_id', 'action', 'effective_on', 'submitted_at'])->withQueryString(),
            'visits' => $this->visits($actor, $project),
        };

        if ($tab === 'production' && request()->boolean('cycle_finance')) {
            $cycle = $records['cycle'] ?? null;
            abort_unless(isset($tabs['finance']) && $cycle && $cycle->status !== ProductionCycleStatus::Voided, 404);
            $records['finance'] = $this->finance->data($actor, $project, request(), $cycle);
        }

        $continuation = [];
        if (isset($tabs['issues']) && in_array($tab, ['issues', 'overview'], true)) {
            $canChangeIssue = ! DevelopmentPreview::enabled(request()) && $this->statusGuard->allows($project, 'issue');
            $continuation = [
                'flags' => $this->issues->flags($actor, $project),
                'canReport' => $canChangeIssue && $actor->can('reportIssue', $project),
                'canAssess' => $canChangeIssue && $actor->can('assessIssue', $project),
            ];
        }
        if ($tab === 'overview' && ! $archived && isset($tabs['production'], $tabs['issues'])) {
            $canTransition = $actor->can('transitionStatus', $project);
            $review = $staff ? $this->status->review($actor, $project) : [];
            $actions = DevelopmentPreview::enabled(request()) ? [] : ($review['actions'] ?? []);
            $showAudit = request()->boolean('audit');
            abort_if($showAudit && ! $actor->can('viewAuditHistory', $project), 403);
            $continuation += [
                'eligibility' => $this->status->eligibility($actor, $project),
                'actions' => $actions, 'review' => $review,
                'blockers' => $canTransition && $this->statusGuard->allows($project, 'complete') ? $this->status->completionBlockers($project) : [],
                'audit' => $showAudit && isset($tabs['history']) ? $this->status->auditHistory($actor, $project, workspace: true)->appends(['audit' => 1]) : null,
            ];
        }

        $hasNoSites = match ($tab) {
            'overview' => $records['sites'] === 0,
            'sites' => $records['sites']->total() === 0,
            default => false,
        };

        return compact('project', 'staff', 'archived', 'tabs', 'tab', 'years', 'records', 'issue', 'continuation') + [
            'canAddFirstSite' => $hasNoSites && $staff && ! $archived && isset($tabs['inputs'])
                && ! DevelopmentPreview::enabled(request()) && $this->statusGuard->allowsSiteAction($project, 'site')
                && $actor->can('manageSite', $project) && Project::query()->withLiveApproval()->whereKey($project->id)->exists(),
            'canRecordVisit' => $tab === 'visits' && $project->acceptsMonitoring() && $actor->can('recordVisit', $project)
                && ! DevelopmentPreview::enabled(request()) && ProjectSchema::visitSharingAvailable(),
        ];
    }

    private function tabs(User $actor, Project $project, bool $archived): array
    {
        return array_filter([
            'overview' => 'Overview',
            'inputs' => ! $archived && Schema::hasTable('project_inputs') && $actor->can('viewInputInventory', $project) ? 'Inputs & Receipts' : null,
            'sites' => Schema::hasTable('project_sites') && Schema::hasTable('project_units') ? 'Sites & Units' : null,
            'production' => Schema::hasTable('project_production_cycles') ? 'Production' : null,
            'finance' => ! $archived && Schema::hasTable('project_expenses') && Schema::hasTable('project_harvest_sales') ? 'Financial Records' : null,
            'trainings' => ! $archived && Schema::hasTable('project_trainings') ? 'Training schedules' : null,
            'issues' => ! $archived && Schema::hasTable('project_issues') ? 'Issues' : null,
            'history' => Schema::hasTable('project_audit_logs') && $actor->can('viewAuditHistory', $project) ? 'History' : null,
            'visits' => ! $archived && Schema::hasTable('project_visits') && $actor->can('viewVisitReports', $project) ? 'Visit Reports' : null,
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
            'openIssues' => isset($tabs['issues']) ? $project->issues()->openForReview()->count() : null,
        ];
    }

    private function visits(User $actor, Project $project): array
    {
        $request = request();
        $dateRules = ['nullable', 'date_format:Y-m-d', 'after_or_equal:0001-01-01', 'before_or_equal:9999-12-31'];
        $filters = $request->validate([
            'visit_from' => $dateRules,
            'visit_to' => $request->filled('visit_from') ? [...$dateRules, 'after_or_equal:visit_from'] : $dateRules,
        ]);
        $filters = array_filter($filters);

        $id = $request->query('visit');
        abort_unless($id === null || (is_string($id) && Str::isUuid($id)), 404);
        $authorized = $project->visits()->visibleTo($actor);
        $today = now('Asia/Manila')->toDateString();
        $summary = (clone $authorized)->toBase()->selectRaw(
            'count(*) as total, max(visit_date) as latest, min(case when follow_up_date >= ? then follow_up_date end) as next_follow_up',
            [$today],
        )->first();
        $detail = $id === null ? null : (clone $authorized)->with('fieldOfficer:id,first_name,last_name')->findOrFail($id);
        $rows = $authorized->with('fieldOfficer:id,first_name,last_name')
            ->when(isset($filters['visit_from']), fn ($query) => $query->where('visit_date', '>=', $filters['visit_from']))
            ->when(isset($filters['visit_to']), fn ($query) => $query->where('visit_date', '<=', $filters['visit_to']))
            ->orderByDesc('visit_date')->orderByDesc('id')->paginate(15)
            ->appends(['tab' => 'visits'] + $filters);

        return compact('rows', 'summary', 'filters', 'detail');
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
