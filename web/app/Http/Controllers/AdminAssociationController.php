<?php

namespace App\Http\Controllers;

use App\Models\Association;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminAssociationController extends Controller
{
    public function index(Request $request): View
    {
        $query = $request->query('q');
        $search = is_string($query) ? mb_substr(trim($query), 0, 100) : '';

        $associations = $this->register()
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->whereLike('name', "%{$search}%")
                        ->orWhereHas('barangay', fn (Builder $barangay) => $barangay->whereLike('name', "%{$search}%"))
                        ->orWhereHas('barangay.municipality', fn (Builder $municipality) => $municipality->whereLike('name', "%{$search}%"));
                });
            })
            ->orderBy('name')->orderBy('id')->paginate(15)
            ->withQueryString();

        return view('admin.associations.index', compact('associations', 'search'));
    }

    public function show(string $association): View
    {
        $association = $this->register()->findOrFail($association);

        return view('admin.associations.show', compact('association'));
    }

    private function register(): Builder
    {
        return Association::query()->whereNull('archived_at')->withRegisterDetails(now('Asia/Manila')->toDateString());
    }
}
