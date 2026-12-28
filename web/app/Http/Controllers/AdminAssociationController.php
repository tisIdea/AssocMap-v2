<?php

namespace App\Http\Controllers;

use App\Models\Association;
use App\Services\AuditRecorder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
        $assignments = $association->fieldAssignments()->with('officer:id,first_name,last_name')
            ->orderByDesc('starts_on')->orderByDesc('id')->paginate(10)->withQueryString();
        $applications = DB::table('membership_applications')->where('association_id', $association->id)
            ->select('status')->selectRaw('COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');

        return view('admin.associations.show', compact('association', 'assignments', 'applications'));
    }

    public function updateDescription(Request $request, string $association): RedirectResponse
    {
        // Archived associations cannot have their public description changed.
        $validated = $request->validate(['description' => ['nullable', 'string', 'max:2000']]);
        $record = DB::transaction(function () use ($association, $validated): Association {
            $record = Association::query()->whereNull('archived_at')->lockForUpdate()->findOrFail($association);
            $record->forceFill(['description' => $validated['description'] ?? null])->save();
            if ($record->wasChanged('description')) {
                // Free-text descriptions can contain private information; log only the change event.
                app(AuditRecorder::class)->record('association.description_changed', 'success', 'association', (string) $record->id);
            }

            return $record;
        }, 3);

        return redirect()->route('admin.associations.show', $record)->with('status', 'Association description saved.');
    }

    private function register(): Builder
    {
        return Association::query()->whereNull('archived_at')->withRegisterDetails(now('Asia/Manila')->toDateString());
    }
}
