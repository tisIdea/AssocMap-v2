<?php

namespace App\Http\Controllers;

use App\Models\Barangay;
use App\Models\Municipality;
use App\Services\ProjectSiteDirectory;
use Illuminate\Http\Request;
use Illuminate\View\View;

class GisWorkspaceController extends Controller
{
    public function show(Request $request, ProjectSiteDirectory $directory, ?string $site = null): View
    {
        $filters = $this->filters($request);
        $data = $directory->browse($request->user('web'), $filters, $site === null ? null : (int) $site);
        $readOnly = $request->routeIs('project-map.*');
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

        return view('gis.workspace', $data + compact('filters', 'areas', 'mode', 'editing', 'barangays', 'readOnly'));
    }

    private function filters(Request $request): array
    {
        $filters = ['view' => $request->query('view') === 'list' ? 'list' : 'map'];
        foreach (['project', 'association', 'area'] as $key) {
            $id = filter_var($request->query($key), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id !== false) {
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
