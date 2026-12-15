<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProjectActivityRequest;
use App\Models\Membership;
use App\Models\Project;
use App\Services\AssociationWorkflowAccess;
use App\Services\ProjectActivityService;
use App\Services\ProjectActivityType;
use App\Services\ProjectIssues;
use App\Services\ProjectSchedule;
use App\Services\ProjectScheduleChange;
use App\Services\ProjectTrainingAttendance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ProjectActivityController extends Controller
{
    public function storeDelivery(ProjectActivityRequest $request, Project $project, ProjectSchedule $schedule): JsonResponse|RedirectResponse
    {
        $id = $schedule->save($request->user('web'), $project, new ProjectScheduleChange(ProjectActivityType::Delivery, $request->validated()));

        if (! $request->expectsJson() && $request->boolean('input_plan')) {
            return redirect()->route('field-officer.projects.schedule', ['project' => $project, 'activity' => $id], 303)
                ->with('status', 'Project input added.');
        }

        return $this->result($request, ['id' => $id], 201, 'Delivery saved.');
    }

    public function updateDelivery(ProjectActivityRequest $request, Project $project, string $delivery, ProjectSchedule $schedule): JsonResponse|RedirectResponse
    {
        $id = $schedule->save($request->user('web'), $project, new ProjectScheduleChange(ProjectActivityType::Delivery, $request->validated(), $delivery));

        return $this->result($request, ['id' => $id], 200, 'Delivery updated.');
    }

    public function deliveryDeferral(Request $request, Project $project, string $delivery, ProjectSchedule $schedule): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:defer,resume'],
            'deferred_reason' => ['required_if:action,defer', 'nullable', 'string', 'max:2000', 'not_regex:/\x00/'],
            'scheduled_on' => ['required_if:action,resume', 'nullable', 'date_format:Y-m-d', 'after_or_equal:0001-01-01', 'before_or_equal:9999-12-31'],
            'site_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $schedule->changeDeferral($request->user('web'), $project, $delivery, $data);

        return $this->result($request, [], 200, 'Delivery schedule updated.');
    }

    public function storeTraining(ProjectActivityRequest $request, Project $project, ProjectSchedule $schedule): JsonResponse|RedirectResponse
    {
        $id = $schedule->save($request->user('web'), $project, new ProjectScheduleChange(ProjectActivityType::Training, $request->validated()));

        return $this->result($request, ['id' => $id], 201, 'Training saved.');
    }

    public function updateTraining(ProjectActivityRequest $request, Project $project, string $training, ProjectSchedule $schedule): JsonResponse|RedirectResponse
    {
        $id = $schedule->save($request->user('web'), $project, new ProjectScheduleChange(ProjectActivityType::Training, $request->validated(), $training));

        return $this->result($request, ['id' => $id], 200, 'Training updated.');
    }

    public function trainingAttendance(Request $request, Project $project, AssociationWorkflowAccess $access): View
    {
        $data = DB::transaction(function () use ($request, $project, $access): array {
            $secretary = $access->lockActor($request->user('web'), null);
            $project = $access->lockProject($project);
            $access->requireOfficer($secretary, $project->association_id, 'secretary');
            $query = DB::table('project_trainings')->where('project_id', $project->id)->where('status', 'completed');
            $training = $request->filled('training')
                ? (clone $query)->where('id', $request->validate(['training' => ['integer', 'min:1']])['training'])->firstOrFail()
                : null;
            $trainings = $query->orderByDesc('held_on')->paginate(20);
            $members = $training === null ? collect() : Membership::query()->where('association_id', $project->association_id)
                ->currentOn($training->held_on)->orderBy('last_name')->get(['id', 'first_name', 'last_name']);
            $present = $training === null ? collect() : DB::table('training_attendance')->where('training_id', $training->id)->pluck('membership_id');

            return compact('project', 'trainings', 'training', 'members', 'present');
        }, 3);

        return view('member.training-attendance', $data);
    }

    public function storeAttendance(ProjectActivityRequest $request, Project $project, string $training, ProjectTrainingAttendance $attendance): Response|RedirectResponse
    {
        $attendance->record($request->user('web'), $project, $training, $request->validated('membership_ids'));

        return $request->expectsJson() ? response()->noContent() : back(303)->with('status', 'Training attendance saved.');
    }

    public function reportIssue(ProjectActivityRequest $request, Project $project, ProjectIssues $issues): JsonResponse|RedirectResponse
    {
        $id = $issues->report($request->user('web'), $project, $request->validated());

        return $this->result($request, ['id' => $id], 201, 'Report sent for review.');
    }

    public function logIssue(ProjectActivityRequest $request, Project $project, ProjectIssues $issues): JsonResponse|RedirectResponse
    {
        $id = $issues->log($request->user('web'), $project, $request->validated());

        return $this->result($request, ['id' => $id], 201, 'Official issue logged.');
    }

    public function reviewIssue(ProjectActivityRequest $request, Project $project, string $report, ProjectIssues $issues): Response|RedirectResponse
    {
        $issues->review($request->user('web'), $project, $report, $request->validated());

        return $request->expectsJson() ? response()->noContent() : back(303)->with('status', 'Report reviewed.');
    }

    public function investigateIssue(ProjectActivityRequest $request, Project $project, string $issue, ProjectIssues $issues): JsonResponse|RedirectResponse
    {
        $issues->investigate($request->user('web'), $project, $issue, $request->validated());

        return $this->result($request, ['id' => (int) $issue, 'status' => 'investigating'], 200, 'Corrective action saved.');
    }

    public function resolveIssue(ProjectActivityRequest $request, Project $project, string $issue, ProjectIssues $issues): JsonResponse|RedirectResponse
    {
        $issues->investigate($request->user('web'), $project, $issue, $request->validated());

        return $this->result($request, ['id' => (int) $issue, 'status' => 'resolved'], 200, 'Issue resolved.');
    }

    public function issues(Request $request, Project $project, ProjectIssues $issues): JsonResponse|View
    {
        $data = $issues->workspace($request->user('web'), $project);
        if ($request->expectsJson()) {
            return response()->json($data['issues'] ?? $data['reports']);
        }

        return view('projects.issues', $data);
    }

    public function summary(Request $request, Project $project, ProjectActivityService $activity): JsonResponse
    {
        return response()->json($activity->summary($request->user('web'), $project));
    }

    public function close(Request $request, Project $project, ProjectActivityService $activity): JsonResponse|RedirectResponse
    {
        $activity->close($request->user('web'), $project);

        return $request->expectsJson() ? response()->json(['id' => $project->id, 'status' => 'Completed'])
            : redirect()->route('admin.projects.show', $project, 303)->with('status', 'Project closed.');
    }

    private function result(Request $request, array $body, int $code, string $message): JsonResponse|RedirectResponse
    {
        return $request->expectsJson() ? response()->json($body, $code) : back(303)->with('status', $message);
    }
}
