<?php

namespace App\Services\Project;

use App\Models\AccountRole;
use App\Models\ProductionCycleStatus;
use App\Models\Project;
use App\Models\ProjectExpense;
use App\Models\ProjectHarvest;
use App\Models\ProjectHarvestSale;
use App\Models\ProjectHarvestUse;
use App\Models\ProjectInput;
use App\Models\ProjectInputReceipt;
use App\Models\ProjectIssue;
use App\Models\ProjectIssueSeverity;
use App\Models\ProjectIssueStatus;
use App\Models\ProjectPhoto;
use App\Models\ProjectProductionCycle;
use App\Models\ProjectSite;
use App\Models\ProjectSiteDamage;
use App\Models\ProjectUnit;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class Issues
{
    use WorkflowContext;

    public function __construct(private ProjectStatusGuard $status, private AuditLogger $audit) {}

    private const LINKS = [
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

    public function report(
        User $actor,
        Project $project,
        string $category,
        string $title,
        string $date,
        string $description,
        array $links = [],
        array $photos = [],
    ): ProjectIssue {
        return PrivateEvidence::transaction(function (PrivateEvidence $uploads) use ($actor, $project, $category, $title, $date, $description, $links, $photos) {
            [$actor, $project] = $this->scoped($actor, $project, 'reportIssue');
            $this->status->ensure($actor, $project, 'issue');
            $date = $this->date($date);
            if (! in_array($category, ['inputs', 'installation', 'site', 'production', 'environment', 'harvest', 'finance', 'other', 'production_loss'], true)) {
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
                new: $ids + ['category' => $category, 'status' => $issue->status->value]);

            return $issue;
        });
    }

    private function links(User $actor, Project $project, string $date, array $links): array
    {
        if (array_diff_key($links, self::LINKS)) {
            throw new DomainRuleException('Invalid issue reference.');
        }
        $ids = [];
        foreach (self::LINKS as $key => [$class, $event]) {
            if (! isset($links[$key])) {
                continue;
            }
            $record = $links[$key];
            if (! $record instanceof $class) {
                throw new DomainRuleException('Invalid issue reference.');
            }
            $query = $class::query();
            match ($class) {
                ProjectInputReceipt::class => $query->whereHas('input', fn ($q) => $q->where('project_id', $project->id)),
                ProjectHarvestSale::class, ProjectHarvestUse::class => $query
                    ->whereHas('harvest', fn ($q) => $q
                        ->where('project_id', $project->id)),
                default => $query->where('project_id', $project->id),
            };
            $record = $query->sharedLock()->find($this->recordId($record));
            if (! $record || ($event && $record->$event->toDateString() > $date)) {
                throw new DomainRuleException('Check the issue date and project reference.');
            }
            $this->authorize($actor, 'view', $record);
            if (isset($ids[$key]) && $ids[$key] !== $record->id) {
                throw new DomainRuleException('Inconsistent issue references.');
            }
            $ids[$key] = $record->id;
            foreach (['input_id', 'harvest_id', 'cycle_id', 'unit_id', 'site_id'] as $parent) {
                if (! isset($record->$parent)) {
                    continue;
                }
                if (isset($ids[$parent]) && $ids[$parent] !== $record->$parent) {
                    throw new DomainRuleException('Inconsistent issue references.');
                }
                $ids[$parent] = $record->$parent;
            }
        }

        return $ids;
    }

    public function assess(
        User $actor,
        Project $project,
        ProjectIssue $issue,
        ProjectIssueSeverity $severity,
        string $action,
        string $followUp,
    ): void {
        DB::transaction(function () use ($actor, $project, $issue, $severity, $action, $followUp) {
            [$actor, $project, $issue] = $this->openIssue($actor, $project, $issue);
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
                new: $issue->only(array_keys($old)));
        });
    }

    private function openIssue(User $actor, Project $project, ProjectIssue $issue): array
    {
        [$actor, $project] = $this->scoped($actor, $project, 'assessIssue');
        $this->status->ensure($actor, $project, 'issue');
        if ($actor->recognizedRole() !== AccountRole::FieldOfficer) {
            throw new DomainRuleException('The assigned Field Officer must investigate.');
        }
        $issue = $project->issues()
            ->where('status', ProjectIssueStatus::Open)
            ->lockForUpdate()->find($this->recordId($issue)) ?? throw new DomainRuleException('Open issue unavailable.');

        return [$actor, $project, $issue];
    }

    public function resolve(User $actor, Project $project, ProjectIssue $issue, string $date, string $outcome): void
    {
        DB::transaction(function () use ($actor, $project, $issue, $date, $outcome) {
            [$actor, $project, $issue] = $this->openIssue($actor, $project, $issue);
            if (! $issue->severity
                || blank($issue->corrective_action)
                || blank($issue->follow_up)
                || $this->date($date) < $issue->incident_on->toDateString()) {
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
            $this->audit->write($actor, $project,
                'issue_resolved', $issue, $date, $issue->resolution, ['status' => ProjectIssueStatus::Open->value], ['status' => $issue->status->value]);
        });
    }

    public function flags(User $actor, Project $project): array
    {
        return DB::transaction(function () use ($actor, $project) {
            [$actor, $project] = $this->scoped($actor, $project);
            $open = $project->issues()->where('status', ProjectIssueStatus::Open);

            return ['unresolved' => $open->exists(), 'admin_review' => (clone $open)
                ->where('severity', ProjectIssueSeverity::Critical)->exists(),
                'damage_issue_ids' => ProjectSiteDamage::query()
                    ->where('project_id', $project->id)
                    ->whereNull('cleared_at')->pluck('issue_id')->all(),
                'loss_issue_ids' => $project->issues()->where('category', 'production_loss')->pluck('id')->all()];
        });
    }
}
