<?php

namespace App\Http\Controllers;

use App\Http\Middleware\DevelopmentPreview;
use App\Models\Association;
use App\Models\Municipality;
use App\Models\ProjectPhoto;
use App\Services\AssociationCovers;
use App\Services\ProjectSites;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Schema;

class AssociationDiscoveryController extends Controller
{
    public const SELECTION = 'membership_application.selection';

    public function municipalities(Request $request): Response
    {
        $municipalities = Municipality::query()->forMembershipDiscovery()->orderBy('name')->orderBy('id')->get(['id', 'name']);
        $previewAvailable = DevelopmentPreview::enabled($request);

        return $this->page('municipalities', compact('municipalities', 'previewAvailable'));
    }

    public function chooseMunicipality(Request $request): RedirectResponse
    {
        $validated = $request->validate(['municipality' => ['required', 'integer', 'min:1']]);
        $municipality = $this->discoverableMunicipality((string) $validated['municipality']);

        return redirect()->route('public.application.associations', $municipality);
    }

    public function associations(Request $request, string $municipality, ProjectSites $sites, AssociationCovers $covers): Response
    {
        $municipality = $this->discoverableMunicipality($municipality);
        $search = $request->query('q');
        $search = is_string($search) ? mb_substr(trim($search), 0, 100) : '';
        $associations = $this->inMunicipality($municipality)->select('associations.*')
            ->when(function_exists('imagecreatefromstring') && Schema::hasTable('project_photos') && Schema::hasTable('project_sites'),
                fn (Builder $query) => $query->addSelect([
                    'cover_id' => ProjectPhoto::query()->publishedProjectImage()
                        ->join('projects as cover_project', 'cover_project.id', '=', 'project_photos.project_id')
                        ->whereColumn('cover_project.association_id', 'associations.id')
                        ->whereIn('project_photos.project_id', $sites->publishedSites()->select('projects.id'))
                        ->orderByDesc('project_photos.published_at')->orderByDesc('project_photos.id')
                        ->select('project_photos.id')->limit(1),
                ]))
            ->with('barangay:id,name,municipality_id')
            ->when($search !== '', fn (Builder $query) => $query->whereLike('name', "%{$search}%"))
            ->orderBy('name')->orderBy('id')->paginate(12)->withQueryString();

        $coverAvailability = $covers->cachedAvailability($associations->getCollection()->modelKeys());

        return $this->page('associations', compact('municipality', 'associations', 'search', 'coverAvailability'));
    }

    public function cover(Request $request, string $association, AssociationCovers $covers, ProjectSites $sites): Response|RedirectResponse
    {
        $record = Association::query()->whereNull('archived_at')
            ->whereHas('barangay.municipality', fn (Builder $query) => $query->forMembershipDiscovery())
            ->findOrFail($association, ['id']);
        $headers = ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];
        $jpeg = $covers->image($record->id);
        if ($jpeg !== null) {
            return response($jpeg, 200, $headers + ['Content-Type' => 'image/jpeg']);
        }

        abort_unless($request->boolean('card'), 404);
        if ($request->boolean('project') && function_exists('imagecreatefromstring') && Schema::hasTable('project_photos') && Schema::hasTable('project_sites')) {
            $photo = ProjectPhoto::query()->publishedProjectImage()
                ->whereIn('project_id', $sites->publishedSites($record->id)->select('projects.id'))
                ->orderByDesc('published_at')->orderByDesc('id')->value('id');
            if ($photo) {
                return redirect()->route('public.map.photo', $photo, 302, $headers);
            }
        }

        $pin = Blade::render('<svg xmlns="http://www.w3.org/2000/svg" width="320" height="128" viewBox="0 0 320 128">
            <x-icon name="map-pin-outline" x="140" y="44" width="40" height="40" color="#94a3b8" />
        </svg>');

        return response($pin, 200, $headers + ['Content-Type' => 'image/svg+xml']);
    }

    public function profile(string $municipality, string $association, ProjectSites $sites): Response
    {
        $municipality = $this->discoverableMunicipality($municipality);
        $association = $this->inMunicipality($municipality)
            ->withRegisterDetails(now('Asia/Manila')->toDateString())->findOrFail($association);
        $projects = Schema::hasTable('project_sites') ? $sites->publicProjects($association->id)->paginate(12) : null;
        $locations = collect();
        if ($projects?->isNotEmpty()) {
            $locations = $sites->publishedSites($association->id)
                ->join('barangays', 'barangays.id', '=', 'project_sites.barangay_id')
                ->join('municipalities', 'municipalities.id', '=', 'barangays.municipality_id')
                ->whereIn('project_sites.project_id', $projects->pluck('id'))
                ->get(['project_id', 'barangays.name as barangay', 'municipalities.name as municipality'])->groupBy('project_id');
        }

        return $this->page('profile', compact('municipality', 'association', 'projects', 'locations'));
    }

    public function mapDetails(string $association, ProjectSites $sites, ?string $site = null): Response
    {
        $pin = $site === null ? null : $sites->publishedSites($association)->where('project_sites.id', $site)
            ->join('barangays', 'barangays.id', '=', 'project_sites.barangay_id')
            ->join('municipalities', 'municipalities.id', '=', 'barangays.municipality_id')
            ->firstOrFail(['project_sites.project_id', 'project_sites.name', 'barangays.name as barangay', 'municipalities.name as municipality']);
        $association = Association::query()
            ->whereIn('id', $sites->publishedSites($association)->select('projects.association_id'))
            ->with(['barangay:id,name,municipality_id', 'barangay.municipality:id,name'])
            ->firstOrFail(['id', 'name', 'description', 'barangay_id', 'membership_applications_open']);
        $municipality = $association->barangay->municipality;
        $applicationArea = Municipality::query()->forMembershipDiscovery()->whereKey($municipality->id)->exists();
        $projects = $sites->publicProjects($association->id)
            ->when($pin, fn ($query) => $query->whereKey($pin->project_id))->limit(12)->get();
        abort_if($projects->isEmpty(), 404);
        $photos = function_exists('imagecreatefromstring') && Schema::hasTable('project_photos')
            ? ProjectPhoto::query()->publishedProjectImage()->whereIn('project_id', $projects->pluck('id'))
                ->orderByDesc('id')->get(['id', 'project_id', 'caption'])->groupBy('project_id')
            : collect();

        return $this->page('map-association-details', compact('association', 'municipality', 'applicationArea', 'projects', 'photos', 'pin'));
    }

    public function start(Request $request, string $municipality, string $association): RedirectResponse
    {
        $municipality = $this->discoverableMunicipality($municipality);
        $association = $this->inMunicipality($municipality)->findOrFail($association);
        abort_unless($association->membership_applications_open, 403, 'This association is not accepting applications.');
        $request->session()->put(self::SELECTION, ['municipality_id' => $municipality->id, 'association_id' => $association->id]);

        return redirect()->route('public.application.form', status: 303);
    }

    public function form(Request $request): Response|RedirectResponse
    {
        $selection = $request->session()->get(self::SELECTION, []);
        $municipality = Municipality::query()->forMembershipDiscovery()->find($selection['municipality_id'] ?? 0);
        $association = $municipality ? $this->inMunicipality($municipality)->with('barangay')->find($selection['association_id'] ?? 0) : null;
        if (! $association?->membership_applications_open) {
            $request->session()->forget(self::SELECTION);

            return redirect()->route('public.application')->with('status', 'Choose an association that is accepting applications to continue.');
        }
        $barangays = $municipality->barangays()->orderBy('name')->orderBy('id')->get(['id', 'name']);

        return $this->page('application', compact('municipality', 'association', 'barangays') + ['previewOnly' => false]);
    }

    public function preview(Request $request): Response
    {
        abort_unless(DevelopmentPreview::enabled($request), 404);

        return $this->page('application', ['previewOnly' => true]);
    }

    private function discoverableMunicipality(string $municipality): Municipality
    {
        return Municipality::query()->forMembershipDiscovery()->findOrFail($municipality);
    }

    private function inMunicipality(Municipality $municipality): Builder
    {
        return Association::query()->whereNull('archived_at')
            ->whereHas('barangay', fn (Builder $query) => $query->where('municipality_id', $municipality->id));
    }

    private function page(string $view, array $fields): Response
    {
        return response()->view('public.'.$view, $fields)->header('Cache-Control', 'no-store, private');
    }
}
