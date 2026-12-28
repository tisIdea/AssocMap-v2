<?php

namespace App\Services;

use App\Models\Project;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProjectActivityService
{
    public function __construct(private AssociationWorkflowAccess $access) {}

    public function summary(User $actor, Project $project, bool $includeClosureReview = false): array
    {
        return DB::transaction(function () use ($actor, $project, $includeClosureReview): array {
            $viewer = $this->access->lockActor($actor, 'system_admin', 'field_officer');
            $project = $this->access->lockProject($project);
            $this->access->requireStaffScope($viewer, $project->association_id);
            $review = $this->closureReview($project);

            return $this->monitoringFigures($project) + [
                'closure_eligible' => $review['blockers'] === [],
                'closure' => $includeClosureReview ? $review : ['blockers' => $review['blockers']],
            ];
        }, 3);
    }

    public function archivedSummary(User $actor, Project $project): array
    {
        return DB::transaction(function () use ($actor, $project): array {
            $this->access->lockActor($actor, 'system_admin');

            return $this->monitoringFigures($project);
        }, 3);
    }

    public function close(User $actor, Project $project): void
    {
        DB::transaction(function () use ($actor, $project): void {
            $admin = $this->access->lockActor($actor, 'system_admin');
            $project = $this->access->lockProject($project, exclusive: true);
            if ($project->closed_at !== null) {
                return;
            }

            $review = $this->closureReview($project);
            if ($review['blockers'] !== []) {
                throw ValidationException::withMessages(['project' => $review['blockers']]);
            }

            $previous = $project->implementation_status;
            $project->forceFill([
                'implementation_status' => 'Completed', 'actual_end_date' => now('Asia/Manila')->toDateString(),
                'closed_by' => $admin->id, 'closed_at' => now(), 'final_visit_id' => $review['final_visit']->id,
                'updated_by' => $admin->id,
            ])->save();
            // A closure retry returns before saving or recording another successful closure.
            app(AuditRecorder::class)->record('project.closed', 'success', 'project', (string) $project->id, ['status' => $previous], ['status' => 'Completed'], $admin);
        }, 3);
    }

    private function closureReview(Project $project): array
    {
        $visit = $project->monitoringVisits()->where('visit_type', 'Final')
            ->when($project->start_date, fn ($visits, $start) => $visits->where('visit_date', '>=', $start->toDateString()))
            ->orderByDesc('visit_date')->orderByDesc('id')->first();
        $openIssues = DB::table('project_issues')->where('project_id', $project->id)->whereNull('resolved_at')->exists();
        $pendingReports = DB::table('project_issue_reports')->where('project_id', $project->id)->where('status', 'pending')->exists();

        $blockers = array_values(array_filter([
            ! $project->acceptsMonitoring() ? 'The project is no longer open.' : null,
            $visit === null ? 'Record a final visit on or after the project start date.' : null,
            ProjectSchedule::hasIncompleteRequirements($project, ProjectActivityType::Delivery) ? 'Complete the required deliveries.' : null,
            ProjectSchedule::hasIncompleteRequirements($project, ProjectActivityType::Training) ? 'Complete the required trainings.' : null,
            $openIssues ? 'Resolve all open official issues.' : null,
            $pendingReports ? 'Review all pending member reports.' : null,
            'An approved income stability rule is required.',
        ]));

        return ['final_visit' => $visit, 'open_issues' => $openIssues, 'blockers' => $blockers];
    }

    private function monitoringFigures(Project $project): array
    {
        $grossSales = $this->decimal($project->harvestSales()->sum('gross_revenue'));
        $harvests = $project->harvests()->select('unit')->selectRaw('SUM(quantity) AS quantity')->groupBy('unit')->orderBy('unit')
            ->toBase()->pluck('quantity', 'unit')->map($this->decimal(...))->all();

        return [
            'status' => $project->implementation_status,
            'income_generating' => BigDecimal::of($grossSales)->isPositive(),
            'harvested_by_unit' => (object) $harvests,
            'delivery' => $this->deliveryComparison($project),
            'production' => [
                'expected' => $project->expected_production, 'unit' => $project->production_unit,
                'actual' => $project->production_unit === null ? null : ($harvests[$project->production_unit] ?? '0.00'),
            ],
            'income' => ['expected' => $project->expected_income, 'actual' => $grossSales],
        ];
    }

    private function deliveryComparison(Project $project): array
    {
        $unit = $project->unit_label;
        $actual = $unit === null ? null : $this->decimal(DB::table('project_deliveries')
            ->where('project_id', $project->id)->where('status', 'completed')->where('unit', $unit)->sum('quantity'));

        return ['expected' => $project->target_units, 'unit' => $unit, 'actual' => $actual];
    }

    private function decimal(string|float|int $value): string
    {
        return (string) BigDecimal::of($value)->toScale(2, RoundingMode::HalfUp);
    }
}
