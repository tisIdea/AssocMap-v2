<?php

namespace App\Services\Project;

use App\Models\AccountStatus;
use App\Models\ProductionCycleStatus;
use App\Models\Project;
use App\Models\ProjectExpense;
use App\Models\ProjectFundingSource;
use App\Models\ProjectInput;
use App\Models\ProjectProductionCycle;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class ProjectStatusGuard
{
    private const MATRIX = [
        'Not Started' => [
            'append_approval' => true, 'void_approval' => true, 'input' => true, 'installation' => true,
            'site' => true, 'withdraw_site' => true, 'unit_create' => true, 'unit_or_damage' => true, 'stocking' => true, 'register_cycle' => true,
            'finance' => 'preparation', 'issue' => true, 'history' => true, 'suspend' => true,
        ],
        'Ongoing' => [
            'append_approval' => true, 'void_approval' => true, 'input' => true, 'installation' => true,
            'site' => true, 'withdraw_site' => true, 'unit_create' => true, 'unit_or_damage' => true, 'stocking' => true, 'register_cycle' => true,
            'harvest_or_loss' => true, 'finance' => true, 'issue' => true, 'history' => true,
            'suspend' => true, 'complete' => true, 'void_stocking' => true,
        ],
        'Suspended' => [
            'withdraw_site' => true, 'unit_or_damage' => true, 'harvest_or_loss' => 'existing_cycle', 'finance' => true,
            'issue' => true, 'history' => true, 'resume' => true, 'void_stocking' => true,
        ],
        'Completed' => ['history' => true],
    ];

    public function ensure(User $actor, Project $project, string $action, ProjectProductionCycle|ProjectExpense|null $record = null): void
    {
        $rule = self::MATRIX[$project->workflow_status->value][$action] ?? false;
        $allowed = match ($rule) {
            'preparation' => $record instanceof ProjectExpense && $this->isPreparation($project, $record),
            'existing_cycle' => $record instanceof ProjectProductionCycle && $record->exists
                && $record->project_id === $project->id && $record->status === ProductionCycleStatus::Growing,
            default => $rule,
        };
        if ($actor->status !== AccountStatus::Active || ! $allowed) {
            throw new DomainRuleException('This action is unavailable at the current project status.');
        }
    }

    private function isPreparation(Project $project, ProjectExpense $expense): bool
    {
        if ($expense->project_id !== $project->id || $expense->input_id === null || $expense->cycle_id !== null) {
            return false;
        }

        $category = config('project-workflow.preparation_expenses')[mb_strtolower($expense->category)] ?? null;

        return $category !== null && ProjectInput::query()->where('project_id', $project->id)
            ->whereKey($expense->input_id)->whereNull('voided_at')
            ->where('funding_source', ProjectFundingSource::Association)->where('category', $category)->exists();
    }

    public function preparationExpenses(Builder $expenses): void
    {
        $expenses->whereNull('cycle_id')->where(function (Builder $purposes): void {
            $purposes->whereRaw('1 = 0');
            foreach (config('project-workflow.preparation_expenses') as $purpose => $category) {
                $purposes->orWhere(fn (Builder $expense) => $expense->whereRaw('lower(category) = ?', [$purpose])
                    ->whereHas('input', fn (Builder $input) => $input->whereNull('voided_at')
                        ->where('funding_source', ProjectFundingSource::Association)->where('category', $category)));
            }
        });
    }
}
