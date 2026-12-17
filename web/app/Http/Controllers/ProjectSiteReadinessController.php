<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\AssociationWorkflowAccess;
use App\Services\ProjectSiteReadiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ProjectSiteReadinessController extends Controller
{
    public function index(Request $request, Project $project, AssociationWorkflowAccess $access): View
    {
        $data = DB::transaction(function () use ($request, $project, $access): array {
            $actor = $access->lockActor($request->user('web'), 'system_admin', 'field_officer', null);
            $project = $access->lockProject($project);
            if ($actor->staff_role === null) {
                $access->requireOfficer($actor, $project->association_id, 'secretary');
            } else {
                $access->requireStaffScope($actor, $project->association_id);
            }

            return [
                'project' => $project, 'sites' => ProjectSiteReadiness::sites($project)->orderBy('id')->paginate(20),
                'role' => $actor->staff_role,
            ];
        }, 3);

        return view('projects.site-readiness', $data);
    }

    public function install(Request $request, Project $project, string $site, ProjectSiteReadiness $readiness): RedirectResponse|Response
    {
        $today = now('Asia/Manila')->toDateString();
        $dates = $request->validate([
            'installation_started_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:0001-01-01', 'before_or_equal:'.$today],
            'installation_completed_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:installation_started_on', 'before_or_equal:'.$today],
        ]);
        $readiness->install($request->user('web'), $project, $site, $dates);

        return $request->expectsJson() ? response()->noContent() : back(303)->with('status', 'Installation saved.');
    }

    public function review(Request $request, Project $project, string $site, ProjectSiteReadiness $readiness): RedirectResponse|Response
    {
        $decision = $request->validate([
            'readiness' => ['required', 'in:ready,returned'],
            'verified_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:0001-01-01', 'before_or_equal:'.now('Asia/Manila')->toDateString()],
            'readiness_reason' => ['required_if:readiness,returned', 'nullable', 'string', 'max:2000', 'not_regex:/\x00/'],
        ]);
        $readiness->review($request->user('web'), $project, $site, $decision);

        return $request->expectsJson() ? response()->noContent() : back(303)->with('status', 'Site review saved.');
    }
}
