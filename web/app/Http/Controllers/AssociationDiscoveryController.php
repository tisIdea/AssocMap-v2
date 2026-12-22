<?php

namespace App\Http\Controllers;

use App\Http\Middleware\DevelopmentPreview;
use App\Models\Association;
use App\Models\Municipality;
use App\Services\ProjectSites;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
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
        $associations = $this->inMunicipality($municipality)->select('associations.*')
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
            $sites = app(ProjectSites::class);
            $locations = $sites->verifiedPublication($sites->eligibleProjects()->join('project_sites', 'project_sites.project_id', '=', 'projects.id'))
                ->join('barangays', 'barangays.id', '=', 'project_sites.barangay_id')
                ->join('municipalities', 'municipalities.id', '=', 'barangays.municipality_id')
                ->whereIn('project_sites.project_id', $projects->pluck('id'))
                ->whereNull('project_sites.archived_at')
                ->get(['project_id', 'barangays.name as barangay', 'municipalities.name as municipality'])->groupBy('project_id');
        }

        return $this->page('profile', compact('municipality', 'association', 'projects', 'locations') + ['photos' => collect()]);
    }

    public function start(Request $request, string $municipality, string $association): RedirectResponse
    {
        $municipality = $this->activeMunicipality($municipality);
        $association = $this->inMunicipality($municipality)->findOrFail($association);
        abort_unless($association->membership_applications_open, 403, 'This association is not accepting applications.');
        $request->session()->put(self::SELECTION, ['municipality_id' => $municipality->id, 'association_id' => $association->id]);

        return redirect()->route('public.application.form', status: 303);
    }

    public function form(Request $request): Response|RedirectResponse
    {
        $selection = $request->session()->get(self::SELECTION, []);
        $municipality = Municipality::query()->where('is_active', true)->find($selection['municipality_id'] ?? 0);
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

    private function activeMunicipality(string $municipality): Municipality
    {
        return Municipality::query()->where('is_active', true)->findOrFail($municipality);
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
