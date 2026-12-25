<?php

namespace App\Http\Controllers;

use App\Http\Middleware\DevelopmentPreview;
use App\Models\Barangay;
use App\Models\Municipality;
use App\Models\Project;
use App\Services\Project\ProjectStatusGuard;
use App\Services\ProjectSiteDirectory;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class GisWorkspaceController extends Controller
{
    public function show(Request $request, ProjectSiteDirectory $directory, ?string $site = null): View
    {
        $filters = $this->filters($request);
        $showProjectStatus = $request->routeIs('member.project-status.*', 'field-officer.project-status.*');
        $memberMap = $request->routeIs('member.project-status.*', 'member.project-map.*');
        $staffMap = $request->routeIs('project-map.*');
        $readOnly = $memberMap || $showProjectStatus || $staffMap;
        $routePrefix = match (true) {
            $showProjectStatus => $memberMap ? 'member.project-status' : 'field-officer.project-status',
            $memberMap => 'member.project-map',
            $staffMap => 'project-map',
            default => 'gis',
        };
        $title = match (true) {
            $showProjectStatus => 'Project Status',
            $readOnly => 'Project Map',
            default => 'Map Locations',
        };
        if ($memberMap) {
            unset($filters['publication']);
        }
        $data = $directory->browse($request->user('web'), $filters, $site, $memberMap);
        $publicationAction = $staffMap && $data['selected'] && ! DevelopmentPreview::enabled($request)
            ? $this->publicationAction($data['selected'], $data['staff']->staff_role === 'system_admin')
            : null;
        $mode = match (true) {
            $readOnly => null,
            $data['selected'] && $request->query('mode') === 'edit' => 'edit',
            ! $data['selected'] && $request->query('mode') === 'add' => 'add',
            default => null,
        };
        $areas = Municipality::query()->orderBy('name')->get(['id', 'name']);
        $editing = $mode === 'edit' || ($mode === 'add' && $data['project']);
        $barangays = $editing ? Barangay::query()->with('municipality:id,name')->orderBy('name')->get(['id', 'name', 'municipality_id'])
            ->groupBy('municipality_id')->sortBy(fn ($group) => $group->first()->municipality->name) : collect();

        return view('gis.workspace', $data + compact(
            'filters', 'areas', 'mode', 'editing', 'barangays', 'readOnly', 'memberMap', 'showProjectStatus', 'routePrefix', 'title', 'publicationAction',
        ));
    }

    private function publicationAction(object $site, bool $isAdmin): ?string
    {
        $published = $site->published_at !== null;
        if ($published && ! $isAdmin) {
            return null;
        }

        $project = (new Project)->forceFill(['implementation_status' => $site->implementation_status]);
        if (! app(ProjectStatusGuard::class)->allowsSiteAction($project, $published ? 'withdraw_site' : 'site')) {
            return null;
        }

        return $published ? 'withdraw' : 'publish';
    }

    private function filters(Request $request): array
    {
        $filters = ['view' => $request->query('view') === 'list' ? 'list' : 'map'];
        foreach (['project', 'association', 'area'] as $key) {
            $value = $request->query($key);
            $id = $key === 'area' ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : $value;
            if ($key === 'area' ? $id !== false : is_string($id) && Str::isUuid($id)) {
                $filters[$key] = $id;
            }
        }
        $publication = $request->query('publication');
        if (in_array($publication, ['published', 'unpublished'], true)) {
            $filters['publication'] = $publication;
        }
        $search = $request->query('q');
        if (is_string($search) && trim($search) !== '') {
            $filters['q'] = mb_substr(trim($search), 0, 100);
        }

        return $filters;
    }
}
