<?php

namespace App\Services;

use App\Models\Association;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\User;
use App\Services\Project\TrainingSchedule;
use App\Support\ProjectSchema;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class TrainingCalendar
{
    public function __construct(private WorkspaceProjectEvents $events) {}

    public function data(Request $request, User $actor, Builder $scope): array
    {
        $filters = array_filter($request->validate([
            'association' => ['nullable', 'uuid'], 'project' => ['nullable', 'uuid'],
            'training' => ['nullable', 'uuid'], 'type' => ['nullable', 'in:all,trainings,deliveries'],
        ]));
        abort_if($actor->staff_role === null && ! (clone $scope)->exists(), 404);
        $associations = Association::query()->whereIn('id', clone $scope)->orderBy('name')->get(['id', 'name']);
        if (isset($filters['association'])) {
            abort_unless($associations->contains('id', $filters['association']), 404);
            $scope->whereKey($filters['association']);
        }
        $projects = Project::query()->whereIn('association_id', clone $scope)->whereNull('archived_at')
            ->orderBy('project_name')->orderBy('id')->get(['id', 'association_id', 'project_name', 'implementation_status']);
        $project = isset($filters['project']) ? $projects->firstWhere('id', $filters['project']) : null;
        abort_if(isset($filters['project']) && $project === null, 404);
        $staff = $actor->staff_role !== null;
        $write = $staff && TrainingSchedule::writesAvailable($request);
        $detail = isset($filters['training']) ? $this->detail($scope, $filters['training'], $project, $staff) : null;
        $calendar = $this->events->schedule($actor, $scope, $request->query('view'), $request->query('date', $detail?->activity_date), $filters);
        $earliest = $calendar['today']->addDays(7)->toDateString();
        $agenda = $calendar['events']->flatten(1)->where('kind', 'trainings');
        $filters = array_diff_key($filters, ['training' => true]);

        return $calendar + compact('associations', 'projects', 'project', 'filters', 'detail', 'write', 'earliest', 'agenda');
    }

    private function detail(Builder $scope, string $training, ?Project $project, bool $staff): object
    {
        $source = DB::table('project_trainings as activity')->join('projects', 'projects.id', '=', 'activity.project_id')
            ->join('associations', 'associations.id', '=', 'projects.association_id')
            ->whereNull('projects.archived_at')->whereIn('projects.association_id', clone $scope)->where('activity.id', $training)
            ->when($project, fn ($query) => $query->where('projects.id', $project->id));
        $query = ProjectTrainingRecords::records($source)
            ->addSelect('associations.name as association_name', 'projects.project_name', 'projects.implementation_status');
        if ($staff && ProjectSchema::trainingSchedulingAvailable()) {
            $query->leftJoin('users as canceller', 'canceller.id', '=', 'activity.cancelled_by')
                ->addSelect('activity.cancellation_reason', 'activity.cancelled_at', 'canceller.first_name', 'canceller.last_name');
        }
        $detail = $query->firstOrFail();
        $start = $detail->status === 'scheduled' ? TrainingSchedule::start($detail) : null;
        $now = now(TrainingSchedule::ZONE);
        $detail->label = ProjectTrainingRecords::label($detail->status, $detail->activity_date);
        $detail->time = $detail->scheduled_time ? substr($detail->scheduled_time, 0, 5) : null;
        $detail->display_time = $detail->time ? CarbonImmutable::parse($detail->activity_date.' '.$detail->time, TrainingSchedule::ZONE)->format('g:i A') : null;
        $detail->cancellation_locked = $detail->status === 'scheduled' && $detail->activity_date === $now->toDateString();
        $readOnly = $detail->implementation_status === ProjectStatus::Completed->value;
        $detail->can_edit = $staff && ! $readOnly && $start?->gt($now);
        $detail->can_cancel = $staff && ! $readOnly && $start && $detail->activity_date > $now->toDateString();

        return $detail;
    }
}
