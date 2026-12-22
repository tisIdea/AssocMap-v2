<?php

namespace App\Services;

use App\Models\HarvestWeightBasis;
use App\Models\Project;
use App\Models\ProjectInput;
use App\Models\ProjectInputReceipt;
use App\Models\User;
use App\Services\Project\Finances;
use App\Services\Project\Issues;
use App\Services\Project\ProjectStatusTransitions;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

class ProjectActivityService
{
    public function __construct(
        private AssociationWorkflowAccess $access,
        private Issues $issues,
        private ProjectStatusTransitions $status,
    ) {}

    public function summary(User $actor, Project $project): array
    {
        return DB::transaction(function () use ($actor, $project): array {
            $viewer = $this->access->lockActor($actor, 'system_admin', 'field_officer');
            $project = $this->access->lockProject($project);
            $this->access->requireStaffScope($viewer, $project->association_id);
            $flags = $this->issues->flagsForProject($project);
            $blockers = $this->status->completionBlockers($project);

            return $this->activityFigures($project) + [
                'issue_flags' => $flags,
                'closure_eligible' => false,
                'closure' => [
                    'blockers' => $blockers,
                    'can_review' => $viewer->staff_role === 'system_admin' && $blockers === [],
                    'requires_bfar_confirmation' => true,
                    'open_issues' => $flags['unresolved'],
                ],
            ];
        }, 3);
    }

    public function archivedSummary(User $actor, Project $project): array
    {
        return DB::transaction(function () use ($actor, $project): array {
            $this->access->lockActor($actor, 'system_admin');

            return $this->activityFigures($project);
        }, 3);
    }

    private function activityFigures(Project $project): array
    {
        $gross = Finances::verifiedSales($project->id)->sum('gross_revenue');
        $harvests = $project->harvests()->effective()->toBase()
            ->selectRaw('weight_basis, sum(quantity) as quantity')->groupBy('weight_basis')->get()
            ->mapWithKeys(fn ($harvest) => [
                $harvest->weight_basis === null ? 'kg' : 'kg '.HarvestWeightBasis::from($harvest->weight_basis)->value => $this->decimal($harvest->quantity),
            ])->all();
        $productionUnit = count($harvests) === 1 ? array_key_first($harvests) : null;

        return [
            'status' => $project->workflow_status->value,
            'income_generating' => BigDecimal::of($gross)->isPositive(),
            'harvested_by_unit' => (object) $harvests,
            'delivery' => $this->deliveryComparison($project),
            'production' => [
                'unit' => $productionUnit,
                'actual' => $productionUnit === null ? null : $harvests[$productionUnit],
            ],
            'income' => ['actual' => $this->decimal($gross)],
        ];
    }

    private function deliveryComparison(Project $project): array
    {
        $inputs = ProjectInput::query()->where('project_id', $project->id)
            ->whereNull('voided_at')->whereNotNull('approved_quantity');
        $approved = (clone $inputs)->toBase()->selectRaw('unit, sum(approved_quantity) as quantity')->groupBy('unit')->get();
        if ($approved->count() !== 1) {
            return ['expected' => null, 'unit' => null, 'actual' => null];
        }

        $received = ProjectInputReceipt::query()->effective()->whereIn('input_id', $inputs->select('id'))->sum('quantity');

        return ['expected' => $this->decimal($approved->first()->quantity), 'unit' => $approved->first()->unit, 'actual' => $this->decimal($received)];
    }

    private function decimal(string|float|int $value): string
    {
        return (string) BigDecimal::of($value)->toScale(2, RoundingMode::HalfUp);
    }
}
