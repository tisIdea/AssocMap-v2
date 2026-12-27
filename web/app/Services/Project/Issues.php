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
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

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

    public const REFERENCE_LABELS = [
        'site_id' => 'Site',
        'unit_id' => 'Production unit',
        'cycle_id' => 'Production cycle',
        'harvest_id' => 'Harvest',
        'input_id' => 'Input',
        'receipt_id' => 'Receipt',
        'sale_id' => 'Sale',
        'harvest_use_id' => 'Non-sale use',
        'expense_id' => 'Expense',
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
                ->paginate(25, ['id', 'category', 'title', 'incident_on', 'severity', 'status', 'loss_state', 'submitted_at']);
        });
    }

    public function details(User $actor, Project $project, string $id, bool $workspace = false): array
    {
        return DB::transaction(function () use ($actor, $project, $id, $workspace) {
            [$actor, $project] = $this->scoped($actor, $project);
            $issue = $project->issues()->findOrFail($id);
            $details = $issue->only([
                'id', 'category', 'title', 'incident_on', 'description', 'severity', 'status', 'corrective_action',
                'follow_up', 'resolution', 'recorded_by', 'submitted_at', 'investigated_by', 'investigated_at',
                'resolved_by', 'resolved_at', 'resolved_on',
            ]);
            $references = [];
            foreach (array_keys(self::REFERENCE_LABELS) as $key) {
                if (! $issue->$key) {
                    continue;
                }
                $query = $this->referenceQuery($project, $key)->visibleTo($actor)->whereKey($issue->$key);
                if ($workspace) {
                    if ($record = $this->withReferenceContext($query, $key)->first()) {
                        $references[] = $this->referenceLabel($record, $key);
                    }
                } elseif ($query->exists()) {
                    $details[$key] = $issue->$key;
                }
            }
            if ($workspace) {
                $reporter = $issue->recordedBy()->first(['first_name', 'last_name']);
                if ($issue->category === 'production_loss') {
                    $details += $issue->only(['cycle_id', 'loss_state', 'loss_note', 'needs_reassessment']);
                }
                $details['reporter'] = trim($reporter?->first_name.' '.$reporter?->last_name);
                $details['references'] = $references;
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
            [$actor, $project] = $this->scoped($actor, $project, $category === 'production_loss' ? 'reportLoss' : 'reportIssue');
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
                $cycle = isset($ids['cycle_id']) ? $project->cycles()->lockForUpdate()->find($ids['cycle_id']) : null;
                if ($cycle?->status !== ProductionCycleStatus::Growing || $cycle->issues()->unresolvedLoss()->exists()) {
                    throw new DomainRuleException('Select a growing cycle without an existing loss report.');
                }
                $this->status->ensure($actor, $project, 'harvest_or_loss', $cycle);
                $cycle->forceFill(['loss_version' => (string) Str::uuid()])->save();
                $ids['loss_state'] = 'pending';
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
                new: ($category === 'production_loss' ? $issue->getAttributes() : $ids) + ['category' => $category, 'status' => $issue->status->value] + ($operation?->metadata() ?? []));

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

    public function referenceOptions(User $actor, Project $project, string $key, int $page): array
    {
        return DB::transaction(function () use ($actor, $project, $key, $page) {
            [$actor, $project] = $this->scoped($actor, $project, 'reportIssue');
            $this->status->ensure($actor, $project, 'issue');
            $query = $this->withReferenceContext($this->referenceQuery($project, $key)->visibleTo($actor), $key);
            if ($date = self::LINKS[$key][1]) {
                $query->orderByDesc($date);
            } else {
                $query->orderBy(match ($key) {
                    'site_id' => 'name',
                    'unit_id' => 'label',
                    'input_id' => 'item',
                });
            }
            $rows = $query->orderBy('id')->simplePaginate(15, page: $page);

            return [
                'data' => $rows->getCollection()->map(fn ($record) => [
                    'id' => $record->id,
                    'label' => $this->referenceLabel($record, $key),
                ])->values(),
                'has_more' => $rows->hasMorePages(),
            ];
        });
    }

    private function withReferenceContext(Builder $query, string $key): Builder
    {
        return $query->with(match ($key) {
            'unit_id' => ['site:id,name'],
            'cycle_id' => ['unit:id,label,site_id', 'unit.site:id,name'],
            'harvest_id' => ['cycle:id,cycle_number,unit_id', 'cycle.unit:id,label'],
            'sale_id', 'harvest_use_id' => ['harvest:id,cycle_id,harvest_date', 'harvest.cycle:id,cycle_number,unit_id', 'harvest.cycle.unit:id,label'],
            default => [],
        });
    }

    private function referenceLabel(Model $record, string $key): string
    {
        $parts = match ($key) {
            'site_id' => [$record->name],
            'unit_id' => [$record->site?->name, $record->label],
            'input_id' => [$record->item],
            'cycle_id' => [$record->unit?->site?->name, $record->unit?->label, 'Cycle '.$record->cycle_number],
            'harvest_id' => [$record->cycle?->unit?->label, 'Cycle '.$record->cycle?->cycle_number, ucfirst($record->kind->value).' harvest'],
            'expense_id' => ['Expense', str($record->category)->headline()],
            'sale_id', 'harvest_use_id' => [
                $record->harvest?->cycle?->unit?->label,
                $key === 'sale_id' ? 'Sale' : str($record->purpose->value)->headline(),
                $record->harvest?->harvest_date?->format('M j, Y').' harvest',
            ],
            default => [self::REFERENCE_LABELS[$key]],
        };
        if ($date = self::LINKS[$key][1]) {
            $parts[] = $record->$date?->format('M j, Y');
        }
        if (in_array($key, ['receipt_id', 'expense_id', 'sale_id', 'harvest_use_id'], true) && $record->submitted_at) {
            $parts[] = 'Recorded '.$record->submitted_at->timezone('Asia/Manila')->format('M j, g:i:s A');
        }

        return implode(' · ', array_filter($parts));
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

        return $project->issues()->where('category', '<>', 'production_loss')->where('status', ProjectIssueStatus::Open)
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
        $open = $project->issues()->openForReview();

        return ['unresolved' => $open->exists(), 'admin_review' => (clone $open)
            ->where('severity', ProjectIssueSeverity::Critical)->exists(),
            'damage_issue_ids' => ProjectSiteDamage::query()
                ->where('project_id', $project->id)
                ->whereNull('cleared_at')->pluck('issue_id')->all(),
            'loss_issue_ids' => $project->issues()->unresolvedLoss()->pluck('id')->all()];
    }
}
