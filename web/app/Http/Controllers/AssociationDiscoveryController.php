<?php

namespace App\Http\Controllers;

use App\Http\Middleware\DevelopmentPreview;
use App\Models\Association;
use App\Models\Municipality;
use App\Models\ProjectPhoto;
use App\Services\MembershipIntake;
use App\Services\ProjectSites;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AssociationDiscoveryController extends Controller
{
    public const SELECTION = 'membership_application.selection';

    public function municipalities(Request $request): Response
    {
        $municipalities = Municipality::query()->where('is_active', true)->orderBy('name')->orderBy('id')->get(['id', 'name']);
        $previewAvailable = DevelopmentPreview::enabled($request);

        return $this->page('municipalities', compact('municipalities', 'previewAvailable'));
    }

    public function chooseMunicipality(Request $request): RedirectResponse
    {
        $validated = $request->validate(['municipality' => ['required', 'integer', 'min:1']]);
        $municipality = $this->activeMunicipality((string) $validated['municipality']);

        return redirect()->route('public.application.associations', $municipality);
    }

    public function associations(Request $request, string $municipality): Response
    {
        $municipality = $this->activeMunicipality($municipality);
        $search = $request->query('q');
        $search = is_string($search) ? mb_substr(trim($search), 0, 100) : '';
        $associations = $this->inMunicipality($municipality)->select('associations.*')->addSelect([
            'first_qualifying_meeting_start' => DB::table('association_meetings')->selectRaw('MIN(starts_at)')
                ->whereColumn('association_id', 'associations.id')->where('qualifies_for_membership', true)
                ->where('status', '<>', 'cancelled'),
        ])
            // Discovery can run before the optional photo table is deployed.
            ->when(Schema::hasTable('project_photos'), function (Builder $query): void {
                $coverPhoto = ProjectPhoto::query()->publiclyVisible()->select('project_photos.id')
                    ->join('projects', 'projects.id', '=', 'project_photos.project_id')
                    ->whereColumn('projects.association_id', 'associations.id')->orderBy('project_photos.id')->limit(1);
                $query->addSelect(['cover_photo_id' => $coverPhoto]);
            })
            ->with('barangay:id,name,municipality_id')
            ->when($search !== '', fn (Builder $query) => $query->whereLike('name', "%{$search}%"))
            ->orderBy('name')->orderBy('id')->paginate(12)->withQueryString();

        return $this->page('associations', compact('municipality', 'associations', 'search'));
    }

    public function profile(string $municipality, string $association): Response
    {
        $municipality = $this->activeMunicipality($municipality);
        $association = $this->inMunicipality($municipality)
            ->withRegisterDetails(now('Asia/Manila')->toDateString())->findOrFail($association);
        $projects = $association->projects()->whereNull('archived_at')->with('commodity:id,name')
            ->orderBy('project_name')->paginate(12, ['id', 'project_name', 'project_description', 'project_type', 'commodity_id', 'implementation_status']);
        $locations = collect();
        if ($projects->isNotEmpty() && Schema::hasTable('project_sites')) {
            $locations = app(ProjectSites::class)->eligibleProjects()->join('project_sites', 'project_sites.project_id', '=', 'projects.id')
                ->join('barangays', 'barangays.id', '=', 'project_sites.barangay_id')
                ->join('municipalities', 'municipalities.id', '=', 'barangays.municipality_id')
                ->whereIn('project_sites.project_id', $projects->pluck('id'))
                ->whereNotNull('project_sites.published_at')->whereNull('project_sites.archived_at')
                ->get(['project_id', 'barangays.name as barangay', 'municipalities.name as municipality'])->groupBy('project_id');
        }

        $photos = Schema::hasTable('project_photos')
            ? ProjectPhoto::query()->publiclyVisible()->whereIn('project_id', $projects->pluck('id'))->orderBy('id')
                ->get(['id', 'project_id', 'caption'])->groupBy('project_id')
            : collect();

        return $this->page('profile', compact('municipality', 'association', 'projects', 'locations', 'photos'));
    }

    public function map(string $municipality, string $association): Response
    {
        $municipality = $this->activeMunicipality($municipality);
        $association = $this->inMunicipality($municipality)->findOrFail($association);

        return $this->page('association-map', compact('municipality', 'association'));
    }

    public function mapDetails(string $association): Response
    {
        // A site can still be browsed when its municipality is closed to applications.
        $association = Association::query()->whereNull('archived_at')
            ->whereIn('associations.id', app(ProjectSites::class)->publicAssociationIds())
            ->withRegisterDetails(now('Asia/Manila')->toDateString())->findOrFail($association);
        $municipality = $association->barangay->municipality;
        $projects = $association->projects()->whereNull('archived_at')->with('commodity:id,name')
            ->orderBy('project_name')->limit(12)->get(['id', 'project_name', 'project_description', 'project_type', 'commodity_id', 'implementation_status']);
        $photos = Schema::hasTable('project_photos')
            ? ProjectPhoto::query()->publiclyVisible()->whereIn('project_id', $projects->pluck('id'))->orderBy('id')
                ->get(['id', 'project_id', 'caption'])->groupBy('project_id')
            : collect();

        return $this->page('map-association-details', compact('association', 'municipality', 'projects', 'photos'));
    }

    public function start(Request $request, string $municipality, string $association): RedirectResponse
    {
        $municipality = $this->activeMunicipality($municipality);
        $association = $this->inMunicipality($municipality)->findOrFail($association);
        abort_unless(app(MembershipIntake::class)->isOpen($association), 403, 'This association is not accepting applications.');
        $request->session()->put(self::SELECTION, ['municipality_id' => $municipality->id, 'association_id' => $association->id]);

        return redirect()->route('public.application.form', status: 303);
    }

    public function form(Request $request): Response|RedirectResponse
    {
        $selection = $request->session()->get(self::SELECTION, []);
        $municipality = Municipality::query()->where('is_active', true)->find($selection['municipality_id'] ?? 0);
        $association = $municipality ? $this->inMunicipality($municipality)->with('barangay')->find($selection['association_id'] ?? 0) : null;
        if (! $association || ! app(MembershipIntake::class)->isOpen($association)) {
            $request->session()->forget(self::SELECTION);

            return redirect()->route('public.application')->with('status', 'Choose an association that is accepting applications to continue.');
        }
        $barangays = $municipality->barangays()->orderBy('name')->orderBy('id')->get(['id', 'name']);

        return $this->applicationPage(compact('municipality', 'association', 'barangays') + ['previewOnly' => false]);
    }

    public function preview(Request $request): Response
    {
        abort_unless(DevelopmentPreview::enabled($request), 404);

        return $this->applicationPage(['previewOnly' => true]);
    }

    private function applicationPage(array $fields): Response
    {
        $suffixes = DB::table('name_suffixes')->orderBy('sort_order')->orderBy('label')->pluck('label');

        return $this->page('application', $fields + ['suffixes' => $suffixes]);
    }

    private function activeMunicipality(string $municipality): Municipality
    {
        return Municipality::query()->where('is_active', true)->findOrFail($municipality);
    }

    private function inMunicipality(Municipality $municipality): Builder
    {
        return Association::query()
            ->whereIn('associations.id', app(ProjectSites::class)->publicAssociationIds())
            ->whereHas('barangay', fn (Builder $query) => $query->where('municipality_id', $municipality->id));
    }

    private function page(string $view, array $fields): Response
    {
        return response()->view('public.'.$view, $fields)->header('Cache-Control', 'no-store, private');
    }
}
