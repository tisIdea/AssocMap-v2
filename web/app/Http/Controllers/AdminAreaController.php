<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBarangayRequest;
use App\Models\Barangay;
use App\Models\Municipality;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AdminAreaController extends Controller
{
    public function index(Request $request): View
    {
        $query = $request->query('q');
        $search = is_string($query) ? mb_substr(trim($query), 0, 100) : '';
        $coverage = $request->query('coverage');
        $coverage = is_string($coverage) && isset(Municipality::ACTIVITY_STATUSES[$coverage]) ? $coverage : '';
        $showAll = $request->query('municipalities') === 'all';

        $municipalities = Municipality::query()->inCebu()
            ->withCount('barangays')
            ->withAssociationActivity()
            ->when(! $showAll, fn (Builder $query) => $query->has('barangays'))
            ->forActivityStatus($coverage)
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->whereLike('name', "%{$search}%")
                        ->orWhereHas('barangays', fn (Builder $barangays) => $barangays->whereLike('name', "%{$search}%"));
                });
            })
            ->orderBy('name')->orderBy('id')->paginate(15)
            ->withQueryString();

        return view('admin.areas.index', compact('municipalities', 'search', 'coverage', 'showAll') + [
            'barangayMunicipalities' => $this->barangayMunicipalities(),
        ]);
    }

    public function show(string $municipality): View
    {
        $municipality = Municipality::query()->inCebu()->withAssociationActivity()->findOrFail($municipality);
        $barangays = $municipality->barangays()
            ->withCount(['registeredAssociations as associations_count'])
            ->orderBy('name')->orderBy('id')->paginate(25);

        return view('admin.areas.show', compact('municipality', 'barangays') + [
            'barangayMunicipalities' => $this->barangayMunicipalities(),
        ]);
    }

    public function createBarangay(Request $request): View
    {
        $municipalities = $this->barangayMunicipalities();
        $municipalityId = $request->query('municipality_id');
        $selectedMunicipality = is_string($municipalityId)
            ? $municipalities->first(fn (Municipality $municipality) => (string) $municipality->id === $municipalityId)
            : null;

        return view('admin.areas.create-barangay', compact('municipalities', 'selectedMunicipality'));
    }

    public function storeBarangay(StoreBarangayRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $barangay = Barangay::query()->createOrFirst(
            ['psgc_code' => $data['psgc_code']],
            ['municipality_id' => $data['municipality_id'], 'name' => $data['name']],
        );
        if (! $barangay->wasRecentlyCreated) {
            throw ValidationException::withMessages(['psgc_code' => 'A barangay with this PSGC code already exists.']);
        }

        return redirect()->route('admin.areas.show', $barangay->municipality_id)->with('status', 'Barangay added.');
    }

    private function barangayMunicipalities(): Collection
    {
        return Municipality::query()->inCebu()->orderBy('name')->orderBy('id')->get(['id', 'name']);
    }
}
