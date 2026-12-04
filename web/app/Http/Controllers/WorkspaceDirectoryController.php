<?php

namespace App\Http\Controllers;

use App\Services\AssociationWorkflowAccess;
use App\Services\WorkspaceDirectory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class WorkspaceDirectoryController extends Controller
{
    public function __invoke(Request $request, AssociationWorkflowAccess $access, WorkspaceDirectory $directory): View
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

        $rows = DB::transaction(function () use ($request, $access, $directory, $role, $page, $associationId) {
            $actor = $access->lockActor($request->user('web'), $role);
            abort_if($role === null && ! $actor->email_verified_at, 403);

            return $directory->records($actor, $page, $associationId);
        }, 3);

        return view('workspaces.directory', compact('workspace', 'page', 'title', 'rows'));
    }

    private function selectedAssociation(Request $request, ?string $role, string $page): ?int
    {
        if ($role !== 'field_officer' || ! in_array($page, ['association-officers', 'members'], true)) {
            return null;
        }
        if (! $request->has('association')) {
            return null;
        }

        $associationId = filter_var($request->query('association'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($associationId === false, 404);

        return $associationId;
    }
}
