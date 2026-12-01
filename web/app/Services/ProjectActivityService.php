<?php

namespace App\Services;

use App\Models\Membership;
use App\Models\Project;
use App\Models\ProjectMonitoringVisit;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProjectActivityService
{
    public function __construct(private AssociationWorkflowAccess $access) {}

    public function recordDelivery(User $actor, Project $project, array $data): int
    {
        return DB::transaction(function () use ($actor, $project, $data): int {
            $project = $this->lockFieldProject($actor, $project, $data['delivered_on']);

            return DB::table('project_deliveries')->insertGetId($data + ['project_id' => $project->id, 'recorded_by' => $actor->id]);
        }, 3);
    }

    public function recordTraining(User $actor, Project $project, array $data): int
    {
        return DB::transaction(function () use ($actor, $project, $data): int {
            $project = $this->lockFieldProject($actor, $project, $data['held_on']);

            return DB::table('project_trainings')->insertGetId($data + ['project_id' => $project->id, 'recorded_by' => $actor->id]);
        }, 3);
    }

    public function recordAttendance(User $actor, Project $project, string $trainingId, array $membershipIds): void
    {
        DB::transaction(function () use ($actor, $project, $trainingId, $membershipIds): void {
            $project = $this->lockFieldProject($actor, $project);
            $training = DB::table('project_trainings')->where('project_id', $project->id)
                ->where('id', $trainingId)->lockForUpdate()->firstOrFail();
            $this->access->requireStaffScope($actor, $project->association_id, $training->held_on);

            $members = Membership::query()->where('association_id', $project->association_id)
                ->currentOn($training->held_on)->whereIn('id', $membershipIds)
                ->orderBy('id')->sharedLock()->pluck('id');
            if ($members->count() !== count($membershipIds)) {
                throw ValidationException::withMessages(['membership_ids' => 'All attendees must belong to this association on the training date.']);
            }

            DB::table('training_attendance')->insertOrIgnore($members->map(fn ($id) => [
                'training_id' => $training->id, 'membership_id' => $id, 'recorded_by' => $actor->id,
            ])->all());
        }, 3);
    }

    public function reportIssue(User $actor, Project $project, string $description): int
    {
        return DB::transaction(function () use ($actor, $project, $description): int {
            $member = $this->access->lockActor($actor, null);
            $project = $this->access->lockProject($project);
            $this->access->requireMember($member, $project->association_id);
            $this->access->requireOpenProject($project);

            return DB::table('project_issues')->insertGetId([
                'project_id' => $project->id, 'reported_by' => $member->id, 'description' => $description,
            ]);
        }, 3);
    }

    public function resolveIssue(User $actor, Project $project, string $issueId, string $resolution): void
    {
        DB::transaction(function () use ($actor, $project, $issueId, $resolution): void {
            $project = $this->lockFieldProject($actor, $project);
            $issue = DB::table('project_issues')->where('project_id', $project->id)
                ->where('id', $issueId)->lockForUpdate()->firstOrFail();
            if ($issue->resolved_at !== null) {
                return;
            }

            DB::table('project_issues')->where('id', $issue->id)->update([
                'resolution' => $resolution, 'resolved_by' => $actor->id, 'resolved_at' => now(),
            ]);
        }, 3);
    }

    public function issues(User $actor, Project $project): array
    {
        return DB::transaction(function () use ($actor, $project): array {
            $viewer = $this->access->lockActor($actor, 'system_admin', 'field_officer');
            $project = $this->access->lockProject($project);
            $this->access->requireStaffScope($viewer, $project->association_id);

            return DB::table('project_issues')->where('project_id', $project->id)->orderByDesc('id')->paginate(25)->toArray();
        }, 3);
    }

    public function summary(User $actor, Project $project): array
    {
        return DB::transaction(function () use ($actor, $project): array {
            $viewer = $this->access->lockActor($actor, 'system_admin', 'field_officer');
            $project = $this->access->lockProject($project);
            $this->access->requireStaffScope($viewer, $project->association_id);
            $grossSales = $this->decimal($project->harvestSales()->sum('gross_revenue'));
            $harvests = $project->harvests()->select('unit')->selectRaw('SUM(quantity) AS quantity')->groupBy('unit')->orderBy('unit')
                ->toBase()->pluck('quantity', 'unit')->map($this->decimal(...))->all();

            return [
                'status' => $project->implementation_status,
                'income_generating' => BigDecimal::of($grossSales)->isPositive(),
                'closure_eligible' => $this->finalVisitForClosure($project) !== null,
                'harvested_by_unit' => (object) $harvests,
                'delivery' => $this->deliveryComparison($project),
                'production' => [
                    'expected' => $project->expected_production, 'unit' => $project->production_unit,
                    'actual' => $project->production_unit === null ? null : ($harvests[$project->production_unit] ?? '0.00'),
                ],
                'income' => ['expected' => $project->expected_income, 'actual' => $grossSales],
            ];
        }, 3);
    }

    public function close(User $actor, Project $project): void
    {
        DB::transaction(function () use ($actor, $project): void {
            $admin = $this->access->lockActor($actor, 'system_admin');
            // Monitoring and issue writes take a shared project lock before changing data.
            $project = $this->access->lockProject($project, exclusive: true);
            if ($project->closed_at !== null) {
                return;
            }

            $visit = $this->finalVisitForClosure($project);
            if ($visit === null) {
                throw ValidationException::withMessages(['project' => 'Closure requires a final visit and resolution of all reported issues.']);
            }

            $project->forceFill([
                'implementation_status' => 'Completed', 'actual_end_date' => now('Asia/Manila')->toDateString(),
                'closed_by' => $admin->id, 'closed_at' => now(), 'final_visit_id' => $visit->id, 'updated_by' => $admin->id,
            ])->save();
        }, 3);
    }

    private function lockFieldProject(User $actor, Project $project, ?string $eventDate = null): Project
    {
        $officer = $this->access->lockActor($actor, 'field_officer');
        $project = $this->access->lockProject($project);
        $this->access->requireStaffScope($officer, $project->association_id, $eventDate);
        $this->access->requireOpenProject($project);

        return $project;
    }

    private function finalVisitForClosure(Project $project): ?ProjectMonitoringVisit
    {
        if (in_array($project->implementation_status, ['Completed', 'Cancelled'], true)
            || DB::table('project_issues')->where('project_id', $project->id)->whereNull('resolved_at')->exists()) {
            return null;
        }

        return $project->monitoringVisits()->where('visit_type', 'Final')
            ->when($project->start_date, fn ($visits, $start) => $visits->where('visit_date', '>=', $start->toDateString()))
            ->orderByDesc('visit_date')->orderByDesc('id')->first();
    }

    private function deliveryComparison(Project $project): array
    {
        $unit = $project->unit_label;
        $actual = $unit === null ? null : $this->decimal(DB::table('project_deliveries')
            ->where('project_id', $project->id)->where('unit', $unit)->sum('quantity'));

        return ['expected' => $project->target_units, 'unit' => $unit, 'actual' => $actual];
    }

    private function decimal(string|float|int $value): string
    {
        return (string) BigDecimal::of($value)->toScale(2, RoundingMode::HalfUp);
    }
}
