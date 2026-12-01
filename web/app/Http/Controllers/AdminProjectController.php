<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProjectRequest;
use App\Models\Association;
use App\Models\Commodity;
use App\Models\Project;
use App\Models\ProjectApprovalDocument;
use App\Services\ProjectRegistrationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminProjectController extends Controller
{
    public function index(Request $request): View
    {
        $query = $request->query('q');
        $search = is_string($query) ? mb_substr(trim($query), 0, 100) : '';

        $projects = Project::query()->with('association.barangay.municipality')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->whereLike('project_code', "%{$search}%")->orWhereLike('project_name', "%{$search}%");
                });
            })
            ->orderByDesc('id')->paginate(15)->withQueryString();

        return view('admin.projects.index', compact('projects', 'search'));
    }

    public function create(): View
    {
        $associations = Association::query()->whereNull('archived_at')->with('barangay.municipality')
            ->orderBy('name')->orderBy('id')->get();
        $commodities = Commodity::query()->orderBy('name')->get();
        $approvalDocuments = ProjectApprovalDocument::query()->orderByDesc('id')->get(['id', 'original_filename', 'reference_number']);

        return view('admin.projects.create', compact('associations', 'commodities', 'approvalDocuments'));
    }

    public function store(StoreProjectRequest $request, ProjectRegistrationService $registration): RedirectResponse
    {
        $project = $registration->register($request->user('web'), $request->validated());

        return redirect()->route('admin.projects.show', $project)->with('status', 'Project created.');
    }

    public function show(string $project): View
    {
        $project = Project::query()->with(['association.barangay.municipality', 'commodity', 'approvalDocument'])->findOrFail($project);
        $harvestTotals = $project->harvests()->select('unit')->selectRaw('SUM(quantity) AS quantity')
            ->groupBy('unit')->orderBy('unit')->get();
        $grossRevenue = $project->harvestSales()->sum('gross_revenue');

        return view('admin.projects.show', compact('project', 'harvestTotals', 'grossRevenue'));
    }

    public function downloadApproval(string $project): StreamedResponse
    {
        $document = Project::query()->findOrFail($project)->approvalDocument;
        abort_if($document === null, 404);

        $disk = Storage::disk('local');
        $key = $document->storage_key;
        abort_unless($disk->exists($key) && is_file($disk->path($key)), 404);

        $filename = preg_replace('/[\x00-\x1f\x7f]/', '', str_replace(['/', '\\'], '_', $document->original_filename));
        $fallback = preg_match('/\A[\x20-\x7e]+\z/', $filename) ? str_replace('%', '_', $filename) : 'project-approval.pdf';
        $stream = $disk->readStream($key);
        abort_unless(is_resource($stream), 404);

        return response()->streamDownload(static function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, headers: [
            'Content-Type' => 'application/pdf',
            'Content-Length' => $disk->size($key),
            'Content-Disposition' => HeaderUtils::makeDisposition('attachment', $filename ?: $fallback, $fallback),
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
