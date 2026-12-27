<?php

namespace App\Services\Project;

use App\Models\ProductionCycleStatus;
use App\Models\Project;
use App\Models\ProjectIssue;
use App\Models\ProjectIssueStatus;
use App\Models\ProjectProductionCycle;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ProductionLosses
{
    use WorkflowContext;

    public function __construct(private ProjectStatusGuard $status, private AuditLogger $audit) {}

    public static function ability(string $action): string
    {
        return in_array($action, ['withdraw', 'resubmit'], true) ? 'reportLoss' : 'reviewLoss';
    }

    public function actions(User $actor, Project $project, ProjectProductionCycle $cycle, ?ProjectIssue $issue): array
    {
        if ($cycle->status !== ProductionCycleStatus::Growing || ! $this->status->allowsHarvestOperation($project, $cycle)) {
            return [];
        }
        if ($actor->can('reviewLoss', $project)) {
            return match ($issue?->loss_state) {
                null => ['direct' => 'Confirm on-site loss'],
                'pending' => ['confirm' => 'Confirm remaining loss', 'return' => 'Return for correction', 'dismiss' => 'Dismiss report'],
                'returned' => ['dismiss' => 'Dismiss report'],
                default => [],
            };
        }
        if (! $actor->can('reportLoss', $project)) {
            return [];
        }
        if (! $issue) {
            return ['report' => 'Report Production Loss'];
        }
        if ($issue->recorded_by !== $actor->id) {
            return [];
        }

        return match ($issue->loss_state) {
            'returned' => ['resubmit' => 'Correct and resubmit', 'withdraw' => 'Withdraw report'],
            'pending' => ['withdraw' => 'Withdraw report'],
            default => [],
        };
    }

    public function decide(User $actor, Project $project, ProjectProductionCycle $cycle, string $action, array $data, ?ProductionOperation $operation = null): void
    {
        DB::transaction(function () use ($actor, $project, $cycle, $action, $data, $operation) {
            [$actor, $project] = $this->scoped($actor, $project, self::ability($action));
            $cycle = $this->lockedCycle($project, $cycle);
            $this->status->ensure($actor, $project, 'harvest_or_loss', $cycle);
            if ($operation?->previous($project, $actor)) {
                return;
            }
            $issue = $cycle->issues()->unresolvedLoss()->lockForUpdate()->first();
            if ($action === 'report' || ($data['version'] ?? null) !== ($cycle->loss_version ?? $cycle->id)
                || ($data['issue_id'] ?? null) !== $issue?->id
                || ! isset($this->actions($actor, $project, $cycle, $issue)[$action])) {
                throw new DomainRuleException('This loss decision is unavailable. Reload the cycle and review the latest report and yield.');
            }

            $today = now('Asia/Manila')->toDateString();
            $reason = $this->text($data['reason'] ?? null, $action === 'direct' ? 'on-site findings' : 'reason');
            $yield = $this->yieldKg($cycle);
            $before = $issue?->getAttributes();
            if ($action === 'direct') {
                $issue = (new ProjectIssue)->forceFill([
                    'project_id' => $project->id, 'cycle_id' => $cycle->id, 'unit_id' => $cycle->unit_id,
                    'site_id' => $cycle->unit->site_id, 'recorded_by' => $actor->id, 'category' => 'production_loss',
                    'title' => 'On-site confirmation of remaining loss', 'description' => $reason,
                    'incident_on' => $this->incident($cycle, $data),
                ]);
            }
            $closes = in_array($action, ['confirm', 'direct'], true);
            if ($closes && ! $yield->isEqualTo($this->quantity($data['reviewed_kg'] ?? null, true))) {
                throw new DomainRuleException('Harvest yield changed. Reload and reassess the remaining stock.');
            }

            if ($action === 'resubmit') {
                $issue->forceFill([
                    'title' => $this->text($data['title'] ?? null, 'title', 150),
                    'description' => $this->text($data['description'] ?? null, 'description'),
                    'incident_on' => $this->incident($cycle, $data), 'loss_state' => 'pending', 'loss_note' => null,
                ]);
            } elseif ($action === 'return') {
                $issue->forceFill(['loss_state' => 'returned', 'loss_note' => $reason]);
            } else {
                $this->resolve($issue, $actor, match ($action) {
                    'withdraw' => 'withdrawn', 'dismiss' => 'dismissed', 'direct', 'confirm' => 'confirmed',
                }, $reason, $today);
            }
            $issue->save();
            if ($closes) {
                $cycle->forceFill([
                    'status' => $yield->isZero() ? ProductionCycleStatus::Lost : ProductionCycleStatus::Completed,
                    'loss_issue_id' => $issue->id, 'loss_closed_on' => $today,
                ]);
            }
            $cycle->forceFill(['loss_version' => (string) Str::uuid()])->save();
            $this->audit->write($actor, $project, 'loss_'.$action, $issue, $today, $reason, $before,
                $issue->getAttributes() + ['yield_kg' => (string) $yield, 'cycle_status' => $cycle->status->value]
                + ($operation?->metadata() ?? []));
        });
    }

    // Called only from the locked harvest transaction, including corrections.
    public function harvestChanged(User $actor, Project $project, ProjectProductionCycle $cycle): void
    {
        $cycle->forceFill(['loss_version' => (string) Str::uuid()])->save();
        $issue = $cycle->issues()->unresolvedLoss()->lockForUpdate()->first();
        if (! $issue) {
            return;
        }
        $before = $issue->getAttributes();
        $today = now('Asia/Manila')->toDateString();
        $final = $cycle->status === ProductionCycleStatus::Completed;
        $reason = $final ? 'Final harvest closed this cycle.' : 'Harvest changed during loss review.';
        if ($final) {
            $this->resolve($issue, $actor, 'superseded', $reason, $today);
        } else {
            $issue->needs_reassessment = true;
        }
        $issue->save();
        $this->audit->write($actor, $project, $final ? 'loss_superseded' : 'loss_reassessment', $issue, $today, $reason,
            $before, $issue->getAttributes() + ['yield_kg' => (string) $this->yieldKg($cycle)]);
    }

    public function yieldKg(ProjectProductionCycle $cycle): BigDecimal
    {
        return BigDecimal::of($cycle->harvests()->whereNull('voided_at')->sum('quantity'))->toScale(3);
    }

    private function incident(ProjectProductionCycle $cycle, array $data): string
    {
        $date = $this->date($data['incident_on'] ?? null);
        if ($date < $cycle->started_on->toDateString()) {
            throw new DomainRuleException('Loss cannot precede stocking.');
        }

        return $date;
    }

    private function resolve(ProjectIssue $issue, User $actor, string $state, string $reason, string $today): void
    {
        $issue->forceFill([
            'loss_state' => $state, 'needs_reassessment' => false, 'status' => ProjectIssueStatus::Resolved,
            'resolution' => $reason, 'resolved_by' => $actor->id, 'resolved_on' => $today,
        ]);
        $this->stamp($issue, 'resolved_at');
    }
}
