<?php

namespace App\Services\Project;

use App\Models\AccountStatus;
use App\Models\ProductionCycleStatus;
use App\Models\Project;
use App\Models\ProjectExpense;
use App\Models\ProjectFundingSource;
use App\Models\ProjectInput;
use App\Models\ProjectIssueSeverity;
use App\Models\ProjectProductionCycle;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class ProjectStatusGuard
{
    private const MATRIX = [
        'Not Started' => [
            'append_approval' => true, 'void_approval' => true, 'input' => true, 'inventory_change' => true, 'site_readiness' => true,
            'site' => true, 'withdraw_site' => true, 'unit_create' => true, 'unit_or_damage' => true, 'stocking' => true, 'register_cycle' => true,
            'finance' => 'preparation', 'issue' => true, 'history' => true, 'suspend' => true,
        ],
        'Ongoing' => [
            'append_approval' => true, 'void_approval' => true, 'input' => true, 'inventory_change' => true, 'site_readiness' => true,
            'site' => true, 'withdraw_site' => true, 'unit_create' => true, 'unit_or_damage' => true, 'stocking' => true, 'register_cycle' => true,
            'harvest_or_loss' => true, 'finance' => true, 'issue' => true, 'history' => true,
            'suspend' => true, 'complete' => true, 'void_stocking' => true,
        ],
        'Suspended' => [
            'inventory_change' => true,
            'withdraw_site' => true, 'unit_or_damage' => true, 'harvest_or_loss' => 'existing_cycle', 'finance' => true,
            'issue' => true, 'history' => true, 'resume' => true, 'void_stocking' => true,
        ],
        'Completed' => ['history' => true, 'reopen' => true, 'withdraw_site' => true],
    ];

    public function ensureResumable(Project $project, bool $reviewed): void
    {
        if (! $reviewed) {
            throw new DomainRuleException('Review current project conditions before resuming.');
        }
        if ($project->issues()->openForReview()->where('severity', ProjectIssueSeverity::Critical)->exists()) {
            throw new DomainRuleException('Resolve every Critical issue before resuming the project.');
        }
    }

    public function allowsInputs(Project $project): bool
    {
        return self::MATRIX[$project->workflow_status->value]['input'] ?? false;
    }

    public function allowsSiteAction(Project $project, string $action): bool
    {
        return (self::MATRIX[$project->workflow_status->value][$action] ?? false) === true;
    }

    public function allowsHarvestOperation(Project $project, ProjectProductionCycle $cycle): bool
    {
        $rule = self::MATRIX[$project->workflow_status->value]['harvest_or_loss'] ?? false;

        return $rule === true || ($rule === 'existing_cycle' && $this->isGrowingCycle($project, $cycle));
    }

    public function ensure(User $actor, Project $project, string $action, ProjectProductionCycle|ProjectExpense|null $record = null): void
    {
        if ($actor->status !== AccountStatus::Active || ! $this->allows($project, $action, $record)) {
            throw new DomainRuleException('This action is unavailable at the current project status.');
        }
    }

    public function allows(Project $project, string $action, ProjectProductionCycle|ProjectExpense|null $record = null): bool
    {
        $rule = self::MATRIX[$project->workflow_status->value][$action] ?? false;

        return match ($rule) {
            'preparation' => $record instanceof ProjectExpense && $this->isPreparation($project, $record),
            'existing_cycle' => $record instanceof ProjectProductionCycle && $this->isGrowingCycle($project, $record),
            default => $rule,
        };
    }

    private function isGrowingCycle(Project $project, ProjectProductionCycle $cycle): bool
    {
        return $cycle->exists && $cycle->project_id === $project->id && $cycle->status === ProductionCycleStatus::Growing;
    }

    private function isPreparation(Project $project, ProjectExpense $expense): bool
    {
        if ($expense->project_id !== $project->id || $expense->input_id === null || $expense->cycle_id !== null) {
            return false;
        }

        $category = config('project-workflow.preparation_expenses')[mb_strtolower($expense->category)] ?? null;

        return $category !== null && ProjectInput::query()->where('project_id', $project->id)
            ->whereKey($expense->input_id)
            // Withdrawing stock does not cancel or freeze an existing financial record.
            ->when(! $expense->exists, fn (Builder $input) => $input->whereNull('voided_at'))
            ->where('funding_source', ProjectFundingSource::Association)->where('category', $category)->exists();
    }

    public function preparationExpenses(Builder $expenses): void
    {
        $expenses->whereNull('cycle_id')->where(function (Builder $purposes): void {
            $purposes->whereRaw('1 = 0');
            foreach (config('project-workflow.preparation_expenses') as $purpose => $category) {
                $purposes->orWhere(fn (Builder $expense) => $expense->whereRaw('lower(category) = ?', [$purpose])
                    ->whereHas('input', fn (Builder $input) => $input
                        ->where('funding_source', ProjectFundingSource::Association)->where('category', $category)));
            }
        });
    }
}
