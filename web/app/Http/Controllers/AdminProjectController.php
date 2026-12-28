<?php

namespace App\Http\Controllers;

use App\Http\Middleware\DevelopmentPreview;
use App\Http\Requests\StoreProjectRequest;
use App\Models\Association;
use App\Models\Commodity;
use App\Models\Project;
use App\Models\ProjectApprovalDocument;
use App\Services\AuditRecorder;
use App\Services\ProjectActivityService;
use App\Services\ProjectRegistrationService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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
        $openIssues = $request->query('attention') === 'open-issues';

        $projects = Project::query()->with('association.barangay.municipality')
            ->when($openIssues, fn (Builder $query) => $query->withOpenIssues())
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->whereLike('project_code', "%{$search}%")->orWhereLike('project_name', "%{$search}%");
                });
            })
            ->orderByDesc('id')->paginate(15)->withQueryString();

        return view('admin.projects.index', compact('projects', 'search', 'openIssues'));
    }

    public function create(Request $request): View
    {
        $associations = Association::query()->whereNull('archived_at')->with('barangay.municipality')
            ->orderBy('name')->orderBy('id')->get();
        $commodities = Commodity::query()->orderBy('name')->get();
        $approvalDocuments = ProjectApprovalDocument::query()->orderByDesc('id')->get(['id', 'original_filename', 'reference_number']);

        return view('admin.projects.create', compact('associations', 'commodities', 'approvalDocuments') + [
            'selectedAssociation' => $request->query('association'),
        ]);
    }

    public function store(StoreProjectRequest $request, ProjectRegistrationService $registration): RedirectResponse
    {
        $project = $registration->register($request->user('web'), $request->validated());

        return redirect()->route('admin.projects.show', $project)->with('status', 'Project created.');
    }

    public function show(Request $request, string $project, ProjectActivityService $activity): View
    {
        $project = Project::query()->with(['association.barangay.municipality', 'commodity', 'approvalDocument', 'closingAdministrator'])
            ->findOrFail($project);
        $activeRecord = $project->archived_at === null && $project->association->archived_at === null;
        $actor = $request->user('web');
        $summary = $activeRecord
            ? $activity->summary($actor, $project, includeClosureReview: true)
            : $activity->archivedSummary($actor, $project);
        $section = $request->query('records');
        $section = in_array($section, ['visits', 'deliveries', 'trainings', 'harvests', 'sales', 'issues'], true) ? $section : 'visits';
        $saleFor = $section === 'sales' && $request->filled('harvest')
            ? $project->harvests()->findOrFail($request->integer('harvest'))
            : null;
        $records = $this->monitoringRecords($project, $section);
        $sitesAvailable = $activeRecord && DB::getDriverName() === 'pgsql';
        $photosAvailable = Schema::hasTable('project_photos');
        $canRecord = $activeRecord && $project->acceptsMonitoring();

        return view('admin.projects.show', compact('project', 'summary', 'records', 'section', 'sitesAvailable', 'photosAvailable', 'saleFor', 'canRecord'));
    }

    private function monitoringRecords(Project $project, string $section): LengthAwarePaginator
    {
        $records = match ($section) {
            'visits' => $project->monitoringVisits()->with('fieldOfficer:id,first_name,last_name')->orderByDesc('visit_date'),
            'deliveries' => DB::table('project_deliveries')->where('project_id', $project->id)->orderByDesc('delivered_on'),
            'trainings' => DB::table('project_trainings')->where('project_id', $project->id)->orderByDesc('held_on')
                ->select('project_trainings.*')->selectSub(fn ($attendance) => $attendance->from('training_attendance')
                ->whereColumn('training_id', 'project_trainings.id')->selectRaw('COUNT(*)'), 'attendee_count'),
            'harvests' => $project->harvests()->orderByDesc('harvest_date'),
            'sales' => $project->harvestSales()->with('harvest:id,unit')->orderByDesc('sale_date'),
            'issues' => DB::table('project_issues')->where('project_id', $project->id),
        };

        return $records->orderByDesc($section === 'sales' ? 'project_harvest_sales.id' : 'id')->paginate(10)->withQueryString()
            ->fragment('monitoring-records');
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
        // Record authorized access to a private document without retaining its path, filename or contents.
        if (! DevelopmentPreview::enabled(request())) {
            try {
                app(AuditRecorder::class)->record('project.approval_accessed', 'success', 'project', $project);
            } catch (\Throwable $exception) {
                fclose($stream);
                throw $exception;
            }
        }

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
