<?php

namespace App\Http\Controllers;

use App\Services\AssociationWorkflowAccess;
use App\Services\TrainingCalendar;
use App\Services\WorkspaceDirectory;
use App\Services\WorkspaceProjectEvents;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class WorkspaceDirectoryController extends Controller
{
    public function __invoke(Request $request, AssociationWorkflowAccess $access, WorkspaceDirectory $directory, WorkspaceProjectEvents $events, TrainingCalendar $training): View
    {
        $workspace = $request->route('workspace');
        $page = $request->route('page');
        $title = $request->route('title');
        $role = match ($workspace) {
            'admin' => 'system_admin',
            'field-officer' => 'field_officer',
            'member' => null,
        };
        $associationId = $this->selectedAssociation($request, $role, $page);

        $data = DB::transaction(function () use ($request, $access, $directory, $events, $training, $role, $page, $associationId): array {
            $actor = $access->lockActor($request->user('web'), $role);
            abort_if($role === null && ! $actor->hasVerifiedAssociationIdentity(), 403);

            return match ($page) {
                'schedules' => $training->data($request, $actor, $directory->associationIds($actor)),
                'timeline' => ['rows' => $events->timeline(
                    $directory->associationIds($actor),
                    $directory->productionAssociations($actor, $directory->associationIds($actor)),
                )],
                default => ['rows' => $directory->records($actor, $page, $associationId)],
            };
        }, 3);

        $template = match ($page) {
            'schedules', 'timeline' => $page,
            default => 'directory',
        };

        return view('workspaces.'.$template, compact('workspace', 'page', 'title') + $data);
    }

    private function selectedAssociation(Request $request, ?string $role, string $page): ?string
    {
        if ($role !== 'field_officer' || ! in_array($page, ['association-officers', 'members'], true)) {
            return null;
        }
        if (! $request->has('association')) {
            return null;
        }

        $associationId = $request->query('association');
        abort_if(! is_string($associationId) || ! Str::isUuid($associationId), 404);

        return $associationId;
    }
}
