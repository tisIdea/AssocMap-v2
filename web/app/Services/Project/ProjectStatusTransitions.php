<?php

namespace App\Services\Project;

use App\Models\FinanceVerificationStatus;
use App\Models\ProductionCycleStatus;
use App\Models\Project;
use App\Models\ProjectAuditLog;
use App\Models\ProjectExpense;
use App\Models\ProjectFundingSource;
use App\Models\ProjectHarvest;
use App\Models\ProjectHarvestSale;
use App\Models\ProjectHarvestUse;
use App\Models\ProjectStatus;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final class ProjectStatusTransitions
{
    use WorkflowContext;

    public function __construct(private ProjectStatusGuard $status, private AuditLogger $audit) {}

    public function suspend(User $actor, Project $project, string $reason, string $effectiveOn, ?ProductionOperation $operation = null): void
    {
        DB::transaction(fn () => $this->transition($actor, $project, 'suspend', $reason, $effectiveOn, operation: $operation));
    }

    public function resume(User $actor, Project $project, string $reason, string $effectiveOn, ?ProductionOperation $operation = null): void
    {
        DB::transaction(fn () => $this->transition($actor, $project, 'resume', $reason, $effectiveOn, operation: $operation));
    }

    public function complete(User $actor, Project $project, string $reason, string $actualEndOn, bool $bfarConfirmed = false, ?ProductionOperation $operation = null): void
    {
        DB::transaction(fn () => $this->transition($actor, $project, 'complete', $reason, $actualEndOn, $bfarConfirmed, $operation));
    }

    public function auditHistory(User $actor, Project $project, bool $workspace = false): LengthAwarePaginator
    {
        return DB::transaction(function () use ($actor, $project, $workspace) {
            [$actor, $project] = $this->scoped($actor, $project, 'viewAuditHistory');

            $query = ProjectAuditLog::query()->visibleTo($actor)->where('project_id', $project->id)
                ->orderByDesc('submitted_at')->orderByDesc('id');
            if (! $workspace) {
                return $query->paginate(25);
            }

            return $query->with('actor:id,first_name,last_name')
                ->paginate(25, pageName: 'audit_page')
                ->through(function (ProjectAuditLog $entry): array {
                    $transition = in_array($entry->action, ['project_suspend', 'project_resume', 'project_complete'], true);

                    return [
                        'actor' => trim($entry->actor?->first_name.' '.$entry->actor?->last_name),
                        'role' => $entry->actor_role,
                        'action' => $entry->action,
                        'effective_on' => $entry->effective_on,
                        'submitted_at' => $entry->submitted_at,
                        'reason' => $transition ? $entry->reason : null,
                        'from' => $transition ? ($entry->old_values['status'] ?? null) : null,
                        'to' => $transition ? ($entry->new_values['status'] ?? null) : null,
                    ];
                });
        });
    }

    public function eligibility(User $actor, Project $project): array
    {
        return DB::transaction(function () use ($actor, $project): array {
            $actor = $this->actor($actor);
            $project = $this->project($project);
            $this->authorize($actor, 'view', $project);
            $this->status->ensure($actor, $project, 'history');

            $counts = $project->cycles()->where('status', '<>', ProductionCycleStatus::Voided->value)
                ->where('commodity_id', $project->commodity_id)->where('production_system', $project->production_system)
                ->selectRaw('funding_source, sum(stocked_count) as total')->groupBy('funding_source')
                ->toBase()->pluck('total', 'funding_source');

            $own = BigDecimal::of($counts->get(ProjectFundingSource::Association->value, 0));
            $total = $own->plus($counts->get(ProjectFundingSource::Saad->value, 0));
            $threshold = config('project-workflow.graduation_thresholds.self_funded_share_percent');
            $percent = $own->multipliedBy(100);

            return [
                'self_funded_share_percent' => $total->isZero() ? null : (string) $percent->dividedBy($total, 2, RoundingMode::HalfUp),
                'eligible_for_review' => $total->isPositive() && is_numeric($threshold) && $threshold >= 0 && $threshold <= 100
                    && $percent->isGreaterThanOrEqualTo($total->multipliedBy($threshold)),
            ];
        });
    }

    private function transition(User $actor, Project $project, string $action, string $reason, string $effectiveOn, bool $bfarConfirmed = false, ?ProductionOperation $operation = null): void
    {
        $actor = $this->actor($actor);
        $project = $this->project($project);
        $this->authorize($actor, 'transitionStatus', $project);
        if ($operation?->previous($project, $actor) !== null) {
            return;
        }
        $this->status->ensure($actor, $project, $action);
        $reason = $this->text($reason, 'status change reason');
        $effectiveOn = $this->date($effectiveOn);
        $this->checkTransitionDate($project, $effectiveOn);

        $old = $project->workflow_status;
        $oldEnd = $project->end_date?->toDateString();
        $project->workflow_status = match ($action) {
            'suspend' => ProjectStatus::Suspended,
            'resume' => $this->afterResume($project),
            'complete' => $this->close($actor, $project, $effectiveOn, $bfarConfirmed),
        };
        $project->updated_by = $actor->id;
        $project->save();

        $this->audit->write($actor, $project, 'project_'.$action, $project, $effectiveOn, $reason,
            ['status' => $old->value, 'end_date' => $oldEnd],
            ['status' => $project->workflow_status->value, 'end_date' => $project->end_date?->toDateString()]
            + ($action === 'complete' ? ['bfar_confirmed' => $bfarConfirmed] : []) + ($operation?->metadata() ?? []));
    }

    private function checkTransitionDate(Project $project, string $date): void
    {
        $previous = ProjectAuditLog::query()->where('project_id', $project->id)
            ->whereIn('action', ['project_suspend', 'project_resume', 'project_complete'])->max('effective_on');
        if ($previous !== null && $date < $previous) {
            throw new DomainRuleException('Use an effective date on or after the previous status change.');
        }
    }

    private function afterResume(Project $project): ProjectStatus
    {
        return $project->cycles()->where('status', '<>', ProductionCycleStatus::Voided->value)->exists()
            ? ProjectStatus::Ongoing : ProjectStatus::NotStarted;
    }

    private function close(User $actor, Project $project, string $endOn, bool $bfarConfirmed): ProjectStatus
    {
        $blockers = $this->completionBlockers($project);
        if ($blockers !== []) {
            throw new DomainRuleException($blockers[0]);
        }
        if (! $bfarConfirmed) {
            throw new DomainRuleException('Confirm BFAR graduation before completing the project.');
        }
        if ($project->harvests()->whereNull('voided_at')->where('harvest_date', '>', $endOn)->exists()) {
            throw new DomainRuleException('The end date cannot precede a harvest.');
        }
        if ($project->cycles()->where('status', '<>', ProductionCycleStatus::Voided->value)->where('started_on', '>', $endOn)->exists()) {
            throw new DomainRuleException('The end date cannot precede stocking.');
        }
        $start = max($project->start_date?->toDateString() ?? '', $project->actual_start_date?->toDateString() ?? '');
        if ($endOn < $start) {
            throw new DomainRuleException('The actual end date cannot be before the project started.');
        }

        $project->forceFill(['end_date' => $endOn, 'closed_by' => $actor->id]);
        $this->stamp($project, 'closed_at');

        return ProjectStatus::Completed;
    }

    public function completionBlockers(Project $project): array
    {
        if ($project->workflow_status !== ProjectStatus::Ongoing) {
            return ['Only an Ongoing project can be completed.'];
        }

        return array_values(array_filter([
            $project->cycles()->where('status', ProductionCycleStatus::Growing)->exists()
                ? 'Finish all Growing cycles before completing the project.' : null,
            $this->hasPendingFinance($project) ? 'Resolve pending financial entries before completing the project.' : null,
        ]));
    }

    private function hasPendingFinance(Project $project): bool
    {
        $status = FinanceVerificationStatus::PendingVerification->value;
        $harvests = ProjectHarvest::query()->where('project_id', $project->id)->select('id');

        return ProjectExpense::query()->where('project_id', $project->id)->where('status', $status)->exists()
            || ProjectHarvestSale::query()->whereIn('harvest_id', clone $harvests)->where('status', $status)->exists()
            || ProjectHarvestUse::query()->whereIn('harvest_id', $harvests)->where('status', $status)->exists();
    }
}
