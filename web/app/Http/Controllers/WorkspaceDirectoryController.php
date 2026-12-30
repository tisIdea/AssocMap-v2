<?php

namespace App\Http\Controllers;

use App\Http\Requests\ScheduleRequest;
use App\Http\Requests\SystemUsersRequest;
use App\Http\Requests\TimelineRequest;
use App\Services\AssociationWorkflowAccess;
use App\Services\TrainingCalendar;
use App\Services\WorkspaceDirectory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class WorkspaceDirectoryController extends Controller
{
    public function __invoke(Request $request, AssociationWorkflowAccess $access, WorkspaceDirectory $directory, TrainingCalendar $training): View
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

        $data = DB::transaction(function () use ($request, $access, $directory, $training, $role, $page, $associationId): array {
            $actor = $access->lockActor($request->user('web'), $role);
            abort_if($role === null && ! $actor->hasVerifiedAssociationIdentity(), 403);

            return match ($page) {
                'users' => $directory->users($actor, app(SystemUsersRequest::class)->validated()),
                'schedules' => $training->data(app(ScheduleRequest::class), $actor),
                'timeline' => $directory->timeline($actor, app(TimelineRequest::class)->validated()),
                default => ['rows' => $directory->records($actor, $page, $associationId)],
            };
        }, 3);

        if ($workspace === 'member' && $page === 'issues') {
            return view('member.issues', compact('title') + $data);
        }

        $template = match ($page) {
            'users', 'schedules', 'timeline' => $page,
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
