<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProjectSiteStatusRequest;
use App\Services\Project\ProjectSiteStatusDirectory;
use Illuminate\Database\QueryException;
use Illuminate\Http\Response;

class ProjectSiteStatusController extends Controller
{
    public function __invoke(ProjectSiteStatusRequest $request, ProjectSiteStatusDirectory $directory): Response
    {
        $workspace = $request->routeIs('admin.*') ? 'admin' : 'field-officer';
        $index = $request->directoryUrl();
        $data = compact('workspace', 'index');

        try {
            $data += $directory->data($request->user('web'), $request->validated(), $request->route('site'));
        } catch (QueryException $exception) {
            report($exception);

            return response()->view('projects.site-status', $data, 503);
        }

        return response()->view('projects.site-status', $data);
    }
}
