<?php

namespace App\Http\Controllers;

use App\Models\Municipality;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AdminAreaController extends Controller
{
    public function index(Request $request): View
    {
        $query = $request->query('q');
        $search = is_string($query) ? mb_substr(trim($query), 0, 100) : '';
        $coverage = $request->query('coverage');
        $coverage = in_array($coverage, ['active', 'inactive'], true) ? $coverage : '';

        $municipalities = $this->cebuMunicipalities()
            ->withCount('barangays')
            ->when($coverage !== '', fn (Builder $query) => $query->where('is_active', $coverage === 'active'))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->whereLike('name', "%{$search}%")
                        ->orWhereHas('barangays', fn (Builder $barangays) => $barangays->whereLike('name', "%{$search}%"));
                });
            })
            ->orderBy('name')->orderBy('id')->paginate(15)
            ->withQueryString();

        return view('admin.areas.index', compact('municipalities', 'search', 'coverage'));
    }

    public function show(string $municipality): View
    {
        $municipality = $this->cebuMunicipalities()->findOrFail($municipality);
        $barangays = $municipality->barangays()->orderBy('name')->orderBy('id')->paginate(25);

        return view('admin.areas.show', compact('municipality', 'barangays'));
    }

    private function cebuMunicipalities(): Builder
    {
        return Municipality::query()->whereIn('province_id', DB::table('provinces')
            ->select('id')->where('psgc_code', '0702200000'));
    }
}
