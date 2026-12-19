<?php

namespace App\Http\Controllers;

use App\Models\Barangay;
use App\Models\Municipality;
use App\Services\ProjectSiteDirectory;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class GisWorkspaceController extends Controller
{
    public function show(Request $request, ProjectSiteDirectory $directory, ?string $site = null): View
    {
        $filters = $this->filters($request);
        $showProjectStatus = $request->routeIs('member.project-status.*');
        $memberMap = $showProjectStatus || $request->routeIs('member.project-map.*');
        $readOnly = $memberMap || $request->routeIs('project-map.*');
        $routePrefix = match (true) {
            $showProjectStatus => 'member.project-status',
            $memberMap => 'member.project-map',
            $readOnly => 'project-map',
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
            'filters', 'areas', 'mode', 'editing', 'barangays', 'readOnly', 'memberMap', 'showProjectStatus', 'routePrefix', 'title',
        ));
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
