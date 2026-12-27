<?php

namespace App\Services\Project;

use App\Models\FinanceVerificationStatus;
use App\Models\ProductionCycleStatus;
use App\Models\Project;
use App\Models\ProjectAuditLog;
use App\Models\ProjectExpense;
use App\Models\ProjectFinanceChange;
use App\Models\ProjectFundingSource;
use App\Models\ProjectHarvest;
use App\Models\ProjectHarvestSale;
use App\Models\ProjectHarvestUse;
use App\Models\ProjectInput;
use App\Models\ProjectInputReceipt;
use App\Models\ProjectSiteDamage;
use App\Models\ProjectStatus;
use App\Models\ProjectStatusRequest;
use App\Models\ReceiptExcessStatus;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final class ProjectStatusTransitions
{
    use WorkflowContext;

    public const REOPEN_PURPOSES = ['Erroneous completion', 'Necessary record corrections'];

    public function __construct(private ProjectStatusGuard $status, private AuditLogger $audit) {}

    public function suspend(User $actor, Project $project, string $reason, string $effectiveOn, ?ProductionOperation $operation = null): void
    {
        DB::transaction(fn () => $this->transition($actor, $project, 'suspend', $reason, $effectiveOn, operation: $operation));
    }

    public function resume(User $actor, Project $project, string $reason, string $effectiveOn, ?ProductionOperation $operation = null, bool $reviewed = false): void
    {
        DB::transaction(fn () => $this->transition($actor, $project, 'resume', $reason, $effectiveOn, operation: $operation, reviewed: $reviewed));
    }

    public function complete(User $actor, Project $project, string $reason, string $actualEndOn, bool $bfarConfirmed = false, ?ProductionOperation $operation = null): void
    {
        DB::transaction(fn () => $this->transition($actor, $project, 'complete', $reason, $actualEndOn, $bfarConfirmed, $operation));
    }

    public static function ability(string $command): string
    {
        return in_array($command, ['endorse', 'request-resume', 'withdraw'], true) ? 'requestStatus' : 'transitionStatus';
    }

    // The append-only audit distinguishes later visits to the same status, even on the same day.
    public function version(Project $project): string
    {
        $events = ProjectAuditLog::query()->where('project_id', $project->id)
            ->whereIn('action', ['project_suspend', 'project_resume', 'project_complete', 'project_reopen', 'status_requested', 'status_declined', 'status_withdrawn',
                'issue_reported', 'issue_assessed', 'issue_resolved', 'stocking_voided', 'cycle_started', 'existing_cycle_registered',
                'site_damage_flagged', 'site_damage_cleared', 'loss_direct', 'loss_confirm', 'loss_dismiss', 'loss_withdraw',
                'harvest_recorded', 'harvest_corrected'])->count();

        return hash('sha256', $project->id.'|'.$project->workflow_status->value.'|'.$events);
    }

    public function review(User $actor, Project $project): array
    {
        return DB::transaction(function () use ($actor, $project) {
            [$actor, $project] = $this->scoped($actor, $project);
            $admin = $actor->can('transitionStatus', $project);
            if (! $admin && ! $actor->can('requestStatus', $project)) {
                return [];
            }
            $requests = $project->statusRequests()->with(['requester:id,first_name,last_name', 'decider:id,first_name,last_name']);
            $pending = (clone $requests)->where('status', 'pending')->first();
            $resuming = $project->workflow_status === ProjectStatus::Suspended;
            $actions = $admin && $this->status->allows($project, 'reopen') ? ['reopen'] : [];
            if ($project->workflow_status !== ProjectStatus::Completed) {
                if ($admin) {
                    $actions = $pending ? ['approve', 'decline'] : [];
                    $actions[] = $resuming ? 'resume' : 'suspend';
                    if ($this->status->allows($project, 'complete')) {
                        $actions[] = 'complete';
                    }
                } else {
                    $actions[] = $pending ? 'withdraw' : ($resuming ? 'request-resume' : 'endorse');
                }
            }

            return [
                'actions' => $actions, 'pending' => $pending, 'version' => $this->version($project),
                'resumeAs' => $resuming ? $this->afterResume($project)->value : null,
                'history' => $requests->where('status', '<>', 'pending')->latest('requested_at')->latest('id')
                    ->simplePaginate(5, pageName: 'status_page')->withQueryString(),
            ];
        });
    }

    public function submit(User $actor, Project $project, string $command, array $data, ProductionOperation $operation): void
    {
        DB::transaction(function () use ($actor, $project, $command, $data, $operation) {
            [$actor, $project] = $this->scoped($actor, $project, self::ability($command));
            if ($operation->previous($project, $actor) !== null) {
                return;
            }
            if (($data['status_version'] ?? null) !== $this->version($project)) {
                throw new DomainRuleException('Project conditions changed. Reload the overview and review the current status.');
            }
            $pending = $this->pending($project);
            $reason = $this->text($data['reason'] ?? null, 'reason');
            $today = now('Asia/Manila')->toDateString();
            if (in_array($command, ['endorse', 'request-resume'], true)) {
                $kind = $command === 'endorse' ? 'suspend' : 'resume';
                $this->status->ensure($actor, $project, $kind);
                if ($pending) {
                    throw new DomainRuleException('A request is already pending for this project.');
                }
                $submission = new ProjectStatusRequest;
                $submission->forceFill([
                    'project_id' => $project->id, 'kind' => $kind, 'reason' => $reason,
                    'requested_by' => $actor->id, 'status' => 'pending',
                ]);
                $this->stamp($submission, 'requested_at');
                $submission->save();
                $this->audit->write($actor, $project, 'status_requested', $submission, $today, $reason,
                    new: $submission->getAttributes() + $operation->metadata());

                return;
            }

            if (in_array($command, ['approve', 'decline', 'withdraw'], true)) {
                if (! $pending || $pending->id !== ($data['request_id'] ?? null) || $pending->kind !== ($data['kind'] ?? null)) {
                    throw new DomainRuleException('This request is no longer pending for this project.');
                }
                $this->status->ensure($actor, $project, $pending->kind);
                if ($command !== 'approve') {
                    $outcome = $command === 'withdraw' ? 'withdrawn' : 'declined';
                    $old = $pending->getAttributes();
                    $this->decide($pending, $actor, $outcome, $reason);
                    $this->audit->write($actor, $project, 'status_'.$outcome, $pending, $today, $reason,
                        $old, $pending->getAttributes() + $operation->metadata());

                    return;
                }
            }
            if ($command === 'reopen') {
                $this->reopen($actor, $project, $reason, $data['purpose'] ?? '', $operation);

                return;
            }
            if ($command === 'complete') {
                $this->applyTransition($actor, $project, 'complete', $reason, $data['actual_end_on'], $operation, $pending,
                    bfarConfirmed: filter_var($data['bfar_confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN));

                return;
            }
            $action = $command === 'approve' ? $pending->kind : $command;
            if (! in_array($action, ['suspend', 'resume'], true)) {
                throw new DomainRuleException('Unknown status action.');
            }
            $this->applyTransition($actor, $project, $action, $reason, $data['effective_on'], $operation, $pending,
                reviewed: filter_var($data['conditions_reviewed'] ?? false, FILTER_VALIDATE_BOOLEAN), approval: $command === 'approve');
        });
    }

    private function reopen(User $actor, Project $project, string $reason, string $purpose, ProductionOperation $operation): void
    {
        $this->status->ensure($actor, $project, 'reopen');
        if (! in_array($purpose, self::REOPEN_PURPOSES, true)) {
            throw new DomainRuleException('Specify a completion error or a necessary record correction.');
        }

        $old = ['status' => $project->workflow_status->value, 'end_date' => $project->end_date?->toDateString(),
            'closed_by' => $project->closed_by, 'closed_at' => $project->closed_at?->toISOString()];
        $project->forceFill(['workflow_status' => ProjectStatus::Ongoing, 'end_date' => null,
            'closed_by' => null, 'closed_at' => null, 'updated_by' => $actor->id])->save();
        $this->audit->write($actor, $project, 'project_reopen', $project, now('Asia/Manila')->toDateString(), $reason, $old,
            ['status' => ProjectStatus::Ongoing->value, 'end_date' => null, 'purpose' => $purpose] + $operation->metadata());
    }

    private function pending(Project $project): ?ProjectStatusRequest
    {
        return $project->statusRequests()->where('status', 'pending')->lockForUpdate()->first();
    }

    private function decide(ProjectStatusRequest $request, User $actor, string $status, string $reason, ?string $effectiveOn = null): void
    {
        $request->forceFill([
            'status' => $status, 'decided_by' => $actor->id, 'decision_reason' => $reason, 'effective_on' => $effectiveOn,
        ]);
        $this->stamp($request, 'decided_at');
        $request->save();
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
                    $transition = in_array($entry->action, ['project_suspend', 'project_resume', 'project_complete', 'project_reopen'], true);

                    return [
                        'actor' => trim($entry->actor?->first_name.' '.$entry->actor?->last_name),
                        'role' => $entry->actor_role,
                        'action' => $entry->action,
                        'effective_on' => $entry->effective_on,
                        'submitted_at' => $entry->submitted_at,
                        'purpose' => $entry->new_values['purpose'] ?? null,
                        'graduated' => $entry->action === 'project_complete' && ($entry->new_values['bfar_confirmed'] ?? false),
                        'reason' => $transition || in_array($entry->action, ['site_withdrawn', 'gallery_visibility'], true) || str_starts_with($entry->action, 'status_') ? $entry->reason : null,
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

    private function transition(User $actor, Project $project, string $action, string $reason, string $effectiveOn, bool $bfarConfirmed = false, ?ProductionOperation $operation = null, bool $reviewed = false): void
    {
        [$actor, $project] = $this->scoped($actor, $project, 'transitionStatus');
        if ($operation?->previous($project, $actor) !== null) {
            return;
        }
        $this->applyTransition($actor, $project, $action, $reason, $effectiveOn, $operation, $this->pending($project),
            reviewed: $reviewed, bfarConfirmed: $bfarConfirmed);
    }

    private function applyTransition(User $actor, Project $project, string $action, string $reason, string $effectiveOn,
        ?ProductionOperation $operation, ?ProjectStatusRequest $pending, bool $reviewed = false, bool $approval = false, bool $bfarConfirmed = false): void
    {
        $this->status->ensure($actor, $project, $action);
        if ($action === 'resume') {
            $this->status->ensureResumable($project, $reviewed);
        }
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
        if ($pending) {
            if ($pending->kind !== $action) {
                throw new DomainRuleException('Resolve the pending status request first.');
            }
            $this->decide($pending, $actor, $approval ? 'approved' : 'direct', $reason, $effectiveOn);
        }
        $project->updated_by = $actor->id;
        $project->save();

        $this->audit->write($actor, $project, 'project_'.$action, $project, $effectiveOn, $reason,
            ['status' => $old->value, 'end_date' => $oldEnd],
            ['status' => $project->workflow_status->value, 'end_date' => $project->end_date?->toDateString()]
            + ($pending ? ['request_id' => $pending->id, 'decision' => $pending->status, 'requested_by' => $pending->requested_by] : [])
            + ($action === 'resume' ? ['conditions_reviewed' => true] : [])
            + ($action === 'complete' ? ['bfar_confirmed' => $bfarConfirmed, 'closed_by' => $actor->id, 'closed_at' => $project->closed_at->toISOString()] : []) + ($operation?->metadata() ?? []));
    }

    private function checkTransitionDate(Project $project, string $date): void
    {
        // Recompletion can correct an erroneous end date. The previous closure stays in history.
        $previous = ProjectAuditLog::query()->where('project_id', $project->id)
            ->whereIn('action', ['project_suspend', 'project_resume'])->max('effective_on');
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
            throw new DomainRuleException(implode(' ', $blockers));
        }
        if (! $bfarConfirmed) {
            throw new DomainRuleException('Confirm BFAR graduation before completing the project.');
        }
        if ($project->cycles()->where('loss_closed_on', '>', $endOn)->exists()) {
            throw new DomainRuleException('The end date cannot precede a confirmed loss.');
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

        $excess = ProjectInputReceipt::query()->whereIn('input_id', ProjectInput::query()->where('project_id', $project->id)->select('id'))
            ->whereIn('excess_status', [ReceiptExcessStatus::Pending, ReceiptExcessStatus::Returned])->whereDoesntHave('replacement');
        $now = now(TrainingSchedule::ZONE);
        $training = $project->trainings()->where('status', 'Scheduled')
            ->whereRaw('(scheduled_on, scheduled_time) > (?, ?)', [$now->toDateString(), $now->toTimeString()]);

        return array_values(array_filter([
            $project->cycles()->where('status', ProductionCycleStatus::Growing)->exists()
                ? 'Finish all Growing cycles before completing the project.' : null,
            $this->hasPendingFinance($project) ? 'Resolve pending and returned financial entries and change requests before completing the project.' : null,
            $this->hasUnlinkedPurchase($project) ? 'Link a verified expense to each active association purchase before completing the project.' : null,
            $project->issues()->openForReview()->exists() ? 'Resolve all open issues in the Issues tab.' : null,
            ProjectSiteDamage::query()->where('project_id', $project->id)->whereNull('cleared_at')->exists()
                ? 'Inspect and clear outstanding site damage in Sites.' : null,
            $project->issues()->unresolvedLoss()->exists() ? 'Resolve pending and returned production losses before completing the project. Reassess any intervening harvest.' : null,
            $excess->exists() ? 'Resolve pending and returned delivery excess before completing the project.' : null,
            $this->hasUnresolvedReturn($project) || $excess->where(fn ($q) => $q->where('excess_status', ReceiptExcessStatus::Returned)
                ->orWhereHas('replacedReceipt', fn ($prior) => $prior->where('excess_status', ReceiptExcessStatus::Returned)))->exists()
                ? 'Resolve returned entries by verification, authorized direct acceptance, withdrawal or loss dismissal. Resubmission alone does not clear a return.' : null,
            $training->exists() ? 'Wait for future scheduled training to finish or cancel it before the deadline.' : null,
            $project->statusRequests()->where('status', 'pending')->where('kind', 'suspend')->exists()
                ? 'Decide or withdraw the pending suspension endorsement before completing the project.' : null,
        ]));
    }

    private function hasUnresolvedReturn(Project $project): bool
    {
        // Resubmission resets the current state. Only match a prior return against still-open records.
        $returns = ProjectAuditLog::query()->where('project_id', $project->id)->select('record_id');
        if ($project->issues()->unresolvedLoss()->where(fn ($q) => $q->where('loss_state', 'returned')
            ->orWhereIn('id', (clone $returns)->where('action', 'loss_return')))->exists()) {
            return true;
        }

        $harvests = $project->harvests()->select('id');
        foreach ([$project->expenses(), ProjectHarvestSale::whereIn('harvest_id', clone $harvests),
            ProjectHarvestUse::whereIn('harvest_id', $harvests)] as $entries) {
            $returned = (clone $returns)->where('action', 'finance_returned')->where('record_type', $entries->getModel()->getTable());
            if ($entries->where(fn ($q) => $q->where('status', FinanceVerificationStatus::Returned)
                ->orWhere(fn ($pending) => $pending->where('status', FinanceVerificationStatus::PendingVerification)
                    ->whereIn('id', $returned)))->exists()) {
                return true;
            }
        }

        return false;
    }

    private function hasPendingFinance(Project $project): bool
    {
        $statuses = [FinanceVerificationStatus::PendingVerification, FinanceVerificationStatus::Returned];
        $harvests = ProjectHarvest::query()->where('project_id', $project->id)->select('id');

        return ProjectExpense::query()->where('project_id', $project->id)->whereIn('status', $statuses)->exists()
            || ProjectHarvestSale::query()->whereIn('harvest_id', clone $harvests)->whereIn('status', $statuses)->exists()
            || ProjectHarvestUse::query()->whereIn('harvest_id', $harvests)->whereIn('status', $statuses)->exists()
            || ProjectFinanceChange::query()->where('project_id', $project->id)->where('status', 'pending')->exists();
    }

    private function hasUnlinkedPurchase(Project $project): bool
    {
        $verified = ProjectExpense::query()->where('project_id', $project->id)->where('status', FinanceVerificationStatus::Verified)
            ->whereNotNull('input_id')->select('input_id');

        return ProjectInput::query()->where('project_id', $project->id)->whereNull('voided_at')
            ->where('funding_source', ProjectFundingSource::Association)->whereNotIn('id', $verified)->exists();
    }
}
