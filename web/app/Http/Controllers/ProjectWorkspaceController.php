<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProjectDirectoryRequest;
use App\Models\AccountRole;
use App\Models\Project;
use App\Services\Project\ProjectDirectory;
use App\Services\Project\ProjectOverview;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProjectWorkspaceController extends Controller
{
    public function index(ProjectDirectoryRequest $request, ProjectDirectory $directory): View
    {
        $actor = $request->user('web');
        $fieldOfficer = $actor->recognizedRole() === AccountRole::FieldOfficer;
        abort_unless($fieldOfficer || $actor->hasVerifiedAssociationIdentity(), 403);
        $view = $fieldOfficer ? 'field-officer.projects' : 'member.projects';

        return view($view, $directory->data($actor, $request->validated()));
    }

    public function show(Request $request, Project $project, ProjectOverview $overview): View
    {
        return view('member.project', $overview->data($request->user('web'), $project, $request->query('tab'), $request->query('issue')));
    }
}
