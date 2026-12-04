<?php

namespace App\Http\Controllers;

use App\Http\Requests\AssociationReferenceRequest;
use App\Models\Association;
use App\Services\AssociationRegistrationReferences;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
        $association = $this->register()->with('registrationReference')->findOrFail($association);
        $assignments = $association->fieldAssignments()->with('officer:id,first_name,last_name')
            ->orderByDesc('starts_on')->orderByDesc('id')->paginate(10)->withQueryString();
        $applications = DB::table('membership_applications')->where('association_id', $association->id)
            ->select('status')->selectRaw('COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');

        return view('admin.associations.show', compact('association', 'assignments', 'applications'));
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

    public function downloadRegistrationReference(Association $association): StreamedResponse
    {
        abort_if($association->archived_at !== null, 404);
        $path = $association->registrationReference?->attachment_path;
        $disk = Storage::disk('local');
        abort_unless($path !== null && $disk->exists($path), 404);

        return $disk->download($path, 'registration-reference.'.pathinfo($path, PATHINFO_EXTENSION), [
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function register(): Builder
    {
        return Association::query()->whereNull('archived_at')->withRegisterDetails(now('Asia/Manila')->toDateString());
    }
}
