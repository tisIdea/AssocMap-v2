<?php

namespace App\Http\Controllers;

use App\Http\Requests\AssociationReferenceRequest;
use App\Models\Association;
use App\Models\Municipality;
use App\Services\AssociationOfficerService;
use App\Services\AssociationRegistrationReferences;
use App\Services\MembershipDemographics;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminAssociationController extends Controller
{
    public function index(Request $request): View
    {
        $query = $request->query('q');
        $search = is_string($query) ? mb_substr(trim($query), 0, 100) : '';
        $municipalities = Municipality::query()->whereHas('registeredAssociations')
            ->orderBy('name')->orderBy('id')->get(['id', 'name']);
        $requestedMunicipality = $request->query('municipality_id');
        $municipalityId = is_string($requestedMunicipality)
            ? $municipalities->first(fn (Municipality $municipality) => (string) $municipality->id === $requestedMunicipality)?->id
            : null;

        $associations = $this->register()
            ->withCount(['projects as active_projects_count' => fn (Builder $projects) => $projects->activeForMonitoring()])
            ->when($municipalityId !== null, fn (Builder $query) => $query->whereHas(
                'barangay', fn (Builder $barangay) => $barangay->where('municipality_id', $municipalityId),
            ))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->whereLike('name', "%{$search}%")
                        ->orWhereHas('barangay', fn (Builder $barangay) => $barangay->whereLike('name', "%{$search}%"))
                        ->orWhereHas('barangay.municipality', fn (Builder $municipality) => $municipality->whereLike('name', "%{$search}%"))
                        ->orWhereHas('currentFieldAssignment.officer', fn (Builder $officer) => $officer->whereLike(
                            DB::raw("first_name || ' ' || last_name"), "%{$search}%",
                        ))
                        ->orWhereHas('currentPresidentTerm.membership', fn (Builder $president) => $president->whereLike(
                            DB::raw("first_name || ' ' || last_name"), "%{$search}%",
                        ));
                });
            })
            ->orderBy('name')->orderBy('id')->paginate(15)
            ->withQueryString();

        return view('admin.associations.index', compact('associations', 'search', 'municipalities', 'municipalityId'));
    }

    public function show(Request $request, string $association): Response
    {
        $today = now('Asia/Manila')->toDateString();
        $association = Association::query()->whereNull('archived_at')->withRegisterDetails($today)
            ->with('registrationReference')->findOrFail($association);
        $assignments = $association->fieldAssignments()->with('officer:id,first_name,last_name')
            ->orderByDesc('starts_on')->orderByDesc('id')->paginate(10)->withQueryString();
        $applications = DB::table('membership_applications')->where('association_id', $association->id)
            ->select('status')->selectRaw('COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');
        $activeProjects = $association->projects()->activeForMonitoring();
        $activeProjectCount = (clone $activeProjects)->count();
        $commodities = $activeProjects->with('commodity:id,name')->distinct()->get(['commodity_id'])
            ->pluck('commodity.name')->filter()->sort(SORT_NATURAL | SORT_FLAG_CASE)->values();
        $input = $request->query('member_search');
        $memberSearch = is_string($input) ? mb_substr(trim($input), 0, 100) : '';
        $members = $this->memberPreview($association, $today, $memberSearch);
        $sexOptions = MembershipDemographics::SEX_OPTIONS;

        return response()->view('admin.associations.show', compact(
            'association', 'assignments', 'applications', 'activeProjectCount', 'commodities', 'members', 'memberSearch', 'today', 'sexOptions',
        ))->header('Cache-Control', 'no-store, private');
    }

    private function memberPreview(Association $association, string $today, string $search): LengthAwarePaginator
    {
        $currentTerms = fn (Builder $query) => $query->where('officer_terms.association_id', $association->id)->currentOn($today);

        return $association->memberships()
            ->currentOn($today)
            ->with(['officerTerms' => fn ($query) => $currentTerms($query->getQuery())->orderBy('position')
                ->select('id', 'membership_id', 'position')])
            ->when($search !== '', function (Builder $query) use ($search, $currentTerms): void {
                $keyword = mb_strtolower($search);
                $positions = array_values(array_filter(
                    AssociationOfficerService::POSITIONS,
                    fn (string $position) => str_contains(mb_strtolower(Str::headline($position)), $keyword),
                ));

                $query->where(function (Builder $query) use ($search, $positions, $keyword, $currentTerms): void {
                    $query->matchingRosterName($search);
                    if ($positions !== []) {
                        $query->orWhereHas('officerTerms', fn (Builder $terms) => $currentTerms($terms)->whereIn('position', $positions));
                    }
                    if (str_contains('member', $keyword)) {
                        $query->orWhereDoesntHave('officerTerms', $currentTerms);
                    }
                });
            })
            ->orderByRaw('CASE WHEN memberships.id = ? THEN 0 ELSE 1 END', [$association->currentPresidentTerm?->membership_id])
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id')
            ->paginate(5, ['id', 'first_name', 'middle_name', 'last_name', 'birth_date', 'sex', 'user_id', 'fishr_number'], 'members_page')
            ->withQueryString();
    }

    public function updateRegistrationReference(
        AssociationReferenceRequest $request,
        Association $association,
        AssociationRegistrationReferences $references,
    ): RedirectResponse {
        abort_if($association->archived_at !== null, 404);
        $references->update($request->user('web'), $association, $request->validated());

        return redirect()->route('admin.associations.show', $association)->with('status', 'Registration reference saved.');
    }

    public function downloadRegistrationReference(Association $association, AssociationRegistrationReferences $references): StreamedResponse
    {
        return $references->download($association);
    }

    public function updateDescription(Request $request, string $association): RedirectResponse
    {
        // Archived associations cannot have their public description changed.
        $record = Association::query()->whereNull('archived_at')->findOrFail($association);
        $validated = $request->validate(['description' => ['nullable', 'string', 'max:2000']]);
        $record->forceFill(['description' => $validated['description'] ?? null])->save();

        return redirect()->route('admin.associations.show', $record)->with('status', 'Association description saved.');
    }

    private function register(): Builder
    {
        return Association::query()->whereNull('archived_at')->withRegisterDetails(now('Asia/Manila')->toDateString());
    }
}
