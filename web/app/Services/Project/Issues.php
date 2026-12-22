<?php

namespace App\Services\Project;

use App\Models\ProductionCycleStatus;
use App\Models\Project;
use App\Models\ProjectExpense;
use App\Models\ProjectHarvest;
use App\Models\ProjectHarvestSale;
use App\Models\ProjectHarvestUse;
use App\Models\ProjectInput;
use App\Models\ProjectInputCategory;
use App\Models\ProjectInputReceipt;
use App\Models\ProjectInvestmentPlan;
use App\Models\ProjectIssue;
use App\Models\ProjectIssueSeverity;
use App\Models\ProjectIssueStatus;
use App\Models\ProjectPhoto;
use App\Models\ProjectProductionCycle;
use App\Models\ProjectSite;
use App\Models\ProjectSiteDamage;
use App\Models\ProjectStocking;
use App\Models\ProjectUnit;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class Issues
{
    use WorkflowContext;

    public function __construct(private ProjectStatusGuard $status, private AuditLogger $audit) {}

    public const CATEGORIES = ['inputs', 'installation', 'site', 'production', 'environment', 'harvest', 'finance', 'other'];

    public const LINKS = [
        'input_id' => [ProjectInput::class, null],
        'unit_id' => [ProjectUnit::class, null],
        'cycle_id' => [ProjectProductionCycle::class, 'started_on'],
        'harvest_id' => [ProjectHarvest::class, 'harvest_date'],
        'site_id' => [ProjectSite::class, null],
        'receipt_id' => [ProjectInputReceipt::class, 'received_on'],
        'expense_id' => [ProjectExpense::class, 'incurred_on'],
        'sale_id' => [ProjectHarvestSale::class, 'sale_date'],
        'harvest_use_id' => [ProjectHarvestUse::class, 'used_on'],
    ];

    private const PARENTS = [
        'sale_id' => ['harvest_id'],
        'harvest_use_id' => ['harvest_id'],
        'expense_id' => ['cycle_id', 'input_id'],
        'receipt_id' => ['input_id'],
        'harvest_id' => ['cycle_id'],
        'cycle_id' => ['unit_id'],
        'unit_id' => ['site_id'],
    ];

    public function history(User $actor, Project $project): LengthAwarePaginator
    {
        return DB::transaction(function () use ($actor, $project) {
            [$actor, $project] = $this->scoped($actor, $project);

            return $project->issues()->orderByDesc('submitted_at')->orderByDesc('id')
                ->paginate(25, ['id', 'category', 'title', 'incident_on', 'severity', 'status', 'submitted_at']);
        });
    }

    public function details(User $actor, Project $project, string $id): array
    {
        return DB::transaction(function () use ($actor, $project, $id) {
            [$actor, $project] = $this->scoped($actor, $project);
            $issue = $project->issues()->findOrFail($id);
            $details = $issue->only([
                'id', 'category', 'title', 'incident_on', 'description', 'severity', 'status', 'corrective_action',
                'follow_up', 'resolution', 'recorded_by', 'submitted_at', 'investigated_by', 'investigated_at',
                'resolved_by', 'resolved_at', 'resolved_on',
            ]);
            foreach (array_keys(self::LINKS) as $key) {
                if ($issue->$key && $this->referenceQuery($project, $key)->visibleTo($actor)->whereKey($issue->$key)->exists()) {
                    $details[$key] = $issue->$key;
                }
            }
            $details['photos'] = ProjectPhoto::query()->visibleTo($actor)->where('project_id', $project->id)
                ->where('issue_id', $issue->id)->whereNull('published_at')->orderBy('id')->get(['id', 'caption']);

            return $details;
        });
    }

    public function evidence(User $actor, Project $project, string $issueId, string $photoId): string
    {
        return DB::transaction(function () use ($actor, $project, $issueId, $photoId) {
            [$actor, $project] = $this->scoped($actor, $project);
            $issue = $project->issues()->findOrFail($issueId);

            return ProjectPhoto::query()->visibleTo($actor)->where('project_id', $project->id)
                ->where('issue_id', $issue->id)->whereNull('published_at')->findOrFail($photoId)->path;
        });
    }

    public function report(
        User $actor,
        Project $project,
        string $category,
        string $title,
        string $date,
        string $description,
        array $links = [],
        array $photos = [],
        ?ProductionOperation $operation = null,
    ): ProjectIssue {
        return PrivateEvidence::transaction(function (PrivateEvidence $uploads) use ($actor, $project, $category, $title, $date, $description, $links, $photos, $operation) {
            [$actor, $project] = $this->scoped($actor, $project, 'reportIssue');
            if ($previous = $operation?->previous($project, $actor)) {
                return $project->issues()->findOrFail($previous);
            }
            $this->status->ensure($actor, $project, 'issue');
            $date = $this->date($date);
            if ($category !== 'production_loss' && ! in_array($category, self::CATEGORIES, true)) {
                throw new DomainRuleException('Select a project issue category.');
            }
            $ids = $this->links($actor, $project, $date, $links);
            if ($category === 'production_loss') {
                $cycle = isset($ids['cycle_id']) ? $project->cycles()->find($ids['cycle_id']) : null;
                if ($cycle?->status !== ProductionCycleStatus::Growing || $cycle->issues()->where('category', $category)->exists()) {
                    throw new DomainRuleException('Select a growing cycle without an existing loss report.');
                }
                $this->status->ensure($actor, $project, 'harvest_or_loss', $cycle);
            }
            $issue = new ProjectIssue;
            $issue->forceFill($ids + [
                'project_id' => $project->id,
                'category' => $category,
                'title' => $this->text($title, 'issue title', 150),
                'incident_on' => $date,
                'description' => $this->text($description, 'description'),
                'recorded_by' => $actor->id,
                'status' => ProjectIssueStatus::Open,
            ])->save();
            foreach ($photos as $photo) {
                (new ProjectPhoto)->forceFill([
                    'project_id' => $project->id,
                    'issue_id' => $issue->id,
                    'uploaded_by' => $actor->id,
                    'caption' => $issue->title,
                    'path' => $uploads->store($photo),
                ])->save();
            }
            $this->audit->write($actor, $project,
                'issue_reported', $issue, $date,
                new: $ids + ['category' => $category, 'status' => $issue->status->value] + ($operation?->metadata() ?? []));

            return $issue;
        });
    }

    public function referenceQuery(Project $project, string $key): Builder
    {
        [$class] = self::LINKS[$key];
        $query = $class::query();

        return match ($class) {
            ProjectInputReceipt::class => $query->whereHas('input', fn ($q) => $q->where('project_id', $project->id)),
            ProjectHarvestSale::class, ProjectHarvestUse::class => $query
                ->whereHas('harvest', fn ($q) => $q->where('project_id', $project->id)),
            default => $query->where('project_id', $project->id),
        };
    }

    private function links(User $actor, Project $project, string $date, array $links): array
    {
        if (array_diff_key($links, self::LINKS)) {
            throw new DomainRuleException('Invalid issue reference.');
        }
        $ids = [];
        $records = [];
        foreach (self::LINKS as $key => [$class, $event]) {
            if (! isset($links[$key])) {
                continue;
            }
            $record = $links[$key];
            if (! $record instanceof $class) {
                throw new DomainRuleException('Invalid issue reference.');
            }
            $record = $this->referenceQuery($project, $key)->sharedLock()->find($this->recordId($record));
            if (! $record || ($event && $record->$event->toDateString() > $date)) {
                throw new DomainRuleException('Check the issue date and project reference.');
            }
            $this->authorize($actor, 'view', $record);
            $ids[$key] = $record->id;
            $records[$key] = $record;
        }

        // Resolve descendants before their parents while the project is locked.
        foreach (self::PARENTS as $key => $parents) {
            if (! isset($ids[$key])) {
                continue;
            }
            [$class, $event] = self::LINKS[$key];
            $record = $records[$key] ?? $class::query()->where('project_id', $project->id)->find($ids[$key]);
            if (! $record || ($event && $record->$event->toDateString() > $date)) {
                throw new DomainRuleException('Check the issue date and project reference.');
            }
            foreach ($parents as $parent) {
                $parentId = $record->$parent;
                if ($parentId === null) {
                    continue;
                }
                if (isset($ids[$parent]) && $ids[$parent] !== $parentId) {
                    throw new DomainRuleException('Inconsistent issue references.');
                }
                $ids[$parent] = $parentId;
            }
        }
        if (isset($ids['expense_id'], $ids['cycle_id']) && $records['expense_id']->cycle_id === null
            && ProjectInvestmentPlan::query()->where('project_id', $project->id)->where('expense_id', $ids['expense_id'])
                ->whereNotNull('cycle_id')->where('cycle_id', '<>', $ids['cycle_id'])->exists()) {
            throw new DomainRuleException('Inconsistent issue references.');
        }
        if (isset($ids['cycle_id'], $ids['input_id']) && ($records['expense_id']->input_id ?? null) !== $ids['input_id']) {
            $this->validateStockingInput($project, $ids['cycle_id'], $ids['input_id']);
        }

        return $ids;
    }

    private function validateStockingInput(Project $project, string $cycleId, string $inputId): void
    {
        $isStockingInput = ProjectInput::query()->where('project_id', $project->id)->whereKey($inputId)
            ->where('category', ProjectInputCategory::StockingMaterial)->exists();
        if ($isStockingInput && ProjectStocking::query()->where('project_id', $project->id)
            ->where('cycle_id', $cycleId)->whereNull('voided_at')->where('input_id', '<>', $inputId)->exists()) {
            throw new DomainRuleException('Inconsistent issue references.');
        }
    }

    public function assess(
        User $actor,
        Project $project,
        ProjectIssue $issue,
        ProjectIssueSeverity $severity,
        string $action,
        string $followUp,
        ?ProductionOperation $operation = null,
    ): void {
        DB::transaction(function () use ($actor, $project, $issue, $severity, $action, $followUp, $operation) {
            [$actor, $project] = $this->scoped($actor, $project, 'assessIssue');
            if ($operation?->previous($project, $actor) !== null) {
                return;
            }
            $issue = $this->openIssue($actor, $project, $issue);
            $old = $issue->only(['severity', 'corrective_action', 'follow_up']);
            $issue->forceFill([
                'severity' => $severity,
                'corrective_action' => $this->text($action, 'required action'),
                'follow_up' => $this->text($followUp, 'follow-up'),
                'investigated_by' => $actor->id,
            ]);
            $this->stamp($issue, 'investigated_at');
            $issue->save();
            $this->audit->write($actor, $project,
                'issue_assessed', $issue, now('Asia/Manila')->toDateString(), old: $old,
                new: $issue->only(array_keys($old)) + ($operation?->metadata() ?? []));
        });
    }

    private function openIssue(User $actor, Project $project, ProjectIssue $issue): ProjectIssue
    {
        $this->status->ensure($actor, $project, 'issue');

        return $project->issues()->where('status', ProjectIssueStatus::Open)
            ->lockForUpdate()->find($this->recordId($issue)) ?? throw new DomainRuleException('Open issue unavailable.');
    }

    public function resolve(User $actor, Project $project, ProjectIssue $issue, string $date, string $outcome, ?ProductionOperation $operation = null): void
    {
        DB::transaction(function () use ($actor, $project, $issue, $date, $outcome, $operation) {
            [$actor, $project] = $this->scoped($actor, $project, 'assessIssue');
            if ($operation?->previous($project, $actor) !== null) {
                return;
            }
            $issue = $this->openIssue($actor, $project, $issue);
            if (! $issue->severity
                || blank($issue->corrective_action)
                || blank($issue->follow_up)
                || $this->date($date) < $issue->incident_on->toDateString()
                || $issue->investigated_by === null || $issue->investigated_at === null) {
                throw new DomainRuleException('Check the assessment, follow-up and resolution date.');
            }
            $issue->forceFill([
                'resolution' => $this->text($outcome, 'outcome'),
                'resolved_by' => $actor->id,
                'resolved_on' => $date,
                'status' => ProjectIssueStatus::Resolved,
            ]);
            $this->stamp($issue, 'resolved_at');
            $issue->save();
            $this->audit->write($actor, $project, 'issue_resolved', $issue, $date, $issue->resolution,
                ['status' => ProjectIssueStatus::Open->value], ['status' => $issue->status->value] + ($operation?->metadata() ?? []));
        });
    }

    public function flags(User $actor, Project $project): array
    {
        return DB::transaction(function () use ($actor, $project) {
            [$actor, $project] = $this->scoped($actor, $project);

            return $this->flagsForProject($project);
        });
    }

    // The caller has already authorized the project.
    public function flagsForProject(Project $project): array
    {
        $open = $project->issues()->where('status', ProjectIssueStatus::Open);

        return ['unresolved' => $open->exists(), 'admin_review' => (clone $open)
            ->where('severity', ProjectIssueSeverity::Critical)->exists(),
            'damage_issue_ids' => ProjectSiteDamage::query()
                ->where('project_id', $project->id)
                ->whereNull('cleared_at')->pluck('issue_id')->all(),
            'loss_issue_ids' => $project->issues()->where('category', 'production_loss')->pluck('id')->all()];
    }
}
