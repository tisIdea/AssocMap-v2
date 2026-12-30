<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ProjectInstallation;
use App\Services\AssociationWorkflowAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ProjectSiteReadinessController extends Controller
{
    public function index(Request $request, Project $project, AssociationWorkflowAccess $access): View|JsonResponse
    {
        $data = DB::transaction(function () use ($request, $project, $access): array {
            $actor = $access->lockActor($request->user('web'), 'system_admin', 'field_officer', null);
            $project = $access->lockProject($project);
            if ($actor->staff_role === null) {
                $access->requireSecretaryDuty($actor, $project->association_id);
            } else {
                $access->requireStaffScope($actor, $project->association_id);
            }

            $installation = ProjectInstallation::query()->whereColumn('site_id', 'project_sites.id');
            $sites = $project->sites()->whereNull('archived_at')->select(['id', 'name', 'verified_on', 'production_ready'])
                ->selectSub((clone $installation)->selectRaw('min(started_on)'), 'installation_started_on')
                ->selectSub($installation->selectRaw('max(completed_on)'), 'installation_completed_on')
                ->withExists(['damageReports as damaged' => fn ($damage) => $damage->whereNull('cleared_at')])
                ->orderBy('id')->paginate(20)->through(fn ($site) => (object) [
                    'id' => $site->id, 'name' => $site->name, 'damaged' => $site->damaged,
                    'readiness' => $site->damaged ? 'damaged' : ($site->production_ready ? 'ready' : 'not_ready'), 'readiness_reason' => null,
                    'installation_started_on' => $site->installation_started_on,
                    'installation_completed_on' => $site->installation_completed_on,
                    'verified_on' => $site->verified_on?->toDateString(),
                ]);

            return ['project' => $project, 'sites' => $sites, 'role' => $actor->staff_role];
        }, 3);

        return $request->expectsJson() ? response()->json($data['sites']) : view('projects.site-readiness', $data);
    }
}
