<?php

namespace App\Http\Controllers;

use App\Http\Middleware\DevelopmentPreview;
use App\Models\Barangay;
use App\Models\Municipality;
use App\Models\Project;
use App\Models\ProjectPhoto;
use App\Services\Project\ProjectStatusGuard;
use App\Services\Project\Sites;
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
        $memberMap = $request->routeIs('member.project-status.*', 'member.project-map.*');
        $staffMap = $request->routeIs('project-map.*');
        $readOnly = $memberMap || $staffMap;
        $routePrefix = match (true) {
            $showProjectStatus => 'member.project-status',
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
        $canManage = ($staffMap || ! $readOnly) && ! DevelopmentPreview::enabled($request);
        $selected = $data['selected'];
        $publicationAction = $canManage && $selected ? $this->publicationAction($selected) : null;
        $eligible = $canManage ? $data['projects']->filter(fn ($option) => $this->allows($option, 'site')) : collect();
        $dependencies = $publicationAction === 'publish' ? app(Sites::class)->dependencies($selected->id) : [];
        $mode = match (true) {
            ! $selected && $eligible->isNotEmpty() && $request->query('mode') === 'add' => 'add',
            $publicationAction === 'publish' && $request->query('mode') === 'correct' => 'correct',
            default => null,
        };
        $managePhotos = $canManage && $selected && (new Project)->forceFill([
            'implementation_status' => $selected->implementation_status,
        ])->acceptsMonitoring();
        $photos = $selected && ! $showProjectStatus
            ? ProjectPhoto::query()->where('project_id', $selected->project_id)->whereNull('issue_id')
                ->when(! $canManage, fn ($query) => $query->publishedProjectImage())
                ->latest('id')->get(['id', 'caption', 'published_at'])
            : collect();
        $areas = Municipality::query()->orderBy('name')->get(['id', 'name']);
        $editing = $mode === 'correct' || ($mode === 'add' && $eligible->contains('id', $data['project']?->id));
        $barangays = $editing ? Barangay::query()->whereHas('municipality', fn ($query) => $query->inCebu())->with('municipality:id,name')->orderBy('name')->get(['id', 'name', 'municipality_id'])
            ->groupBy('municipality_id')->sortBy(fn ($group) => $group->first()->municipality->name) : collect();

        return view('gis.workspace', $data + compact(
            'canManage', 'eligible', 'dependencies', 'photos', 'managePhotos', 'filters', 'areas', 'mode', 'editing', 'barangays', 'readOnly', 'memberMap', 'showProjectStatus', 'routePrefix', 'title', 'publicationAction',
        ));
    }

    private function allows(object $record, string $action): bool
    {
        $project = (new Project)->forceFill(['implementation_status' => $record->implementation_status]);

        return app(ProjectStatusGuard::class)->allowsSiteAction($project, $action);
    }

    private function publicationAction(object $site): ?string
    {
        if ($site->published_at !== null) {
            return $this->allows($site, 'withdraw_site') ? 'withdraw' : null;
        }

        return $this->allows($site, 'site') ? 'publish' : null;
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
        foreach (['species', 'system'] as $key) {
            $value = $request->query($key);
            if (is_string($value) && trim($value) !== '' && ! str_contains($value, "\0") && mb_strlen($value) <= 255) {
                $filters[$key] = trim($value);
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
