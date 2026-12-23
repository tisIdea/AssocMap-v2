<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ProjectPhoto;
use App\Services\AssociationWorkflowAccess;
use App\Services\ProjectSites;
use ErrorException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ProjectPhotoController extends Controller
{
    public function __construct(private AssociationWorkflowAccess $access) {}

    public function index(Project $project): View
    {
        abort_unless(Schema::hasTable('project_photos'), 404);
        Gate::authorize('view', $project);
        $photos = ProjectPhoto::query()->visibleTo(auth()->user())->where('project_id', $project->id)
            ->whereNull('issue_id')->latest('id')->paginate(20);

        return view('admin.projects.photos', compact('project', 'photos'));
    }

    public function store(Request $request, Project $project): RedirectResponse
    {
        abort_if($project->archived_at || ! Schema::hasTable('project_photos'), 404);
        Gate::authorize('view', $project);
        $validated = $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'caption' => ['required', 'string', 'max:160'],
        ]);
        $disk = Storage::disk('local');
        $path = null;
        try {
            DB::transaction(function () use ($request, $project, $validated, &$path): void {
                $admin = $this->access->lockActor($request->user('web'), 'system_admin');
                $project = $this->access->lockProject($project, exclusive: true);
                $this->access->requireOpenProject($project);
                $path = $validated['photo']->store('project-photos', 'local');
                abort_if($path === false, 503, 'The photo could not be stored.');
                ProjectPhoto::query()->forceCreate([
                    'project_id' => $project->id, 'uploaded_by' => $admin->id,
                    'path' => $path, 'caption' => $validated['caption'],
                ]);
            });
        } catch (Throwable $failure) {
            if (is_string($path)) {
                $disk->delete($path);
            }
            throw $failure;
        }

        return back()->with('status', 'Photo uploaded privately.');
    }

    public function visibility(Request $request, Project $project, string $photo): RedirectResponse
    {
        abort_unless(Schema::hasTable('project_photos'), 404);
        $request->validate(['published' => ['required', 'boolean']]);
        DB::transaction(function () use ($request, $project, $photo): void {
            $admin = $this->access->lockActor($request->user('web'), 'system_admin');
            $project = $this->access->lockProject($project, exclusive: true);
            $this->access->requireOpenProject($project);
            $record = ProjectPhoto::query()->where('project_id', $project->id)->whereNull('issue_id')->findOrFail($photo);
            Gate::forUser($admin)->authorize('view', $record);
            $record->forceFill(['published_at' => $request->boolean('published') ? now() : null])->save();
        });

        return back()->with('status', 'Photo visibility saved.');
    }

    public function preview(Project $project, string $photo): StreamedResponse
    {
        abort_unless(Schema::hasTable('project_photos'), 404);

        $record = ProjectPhoto::query()->where('project_id', $project->id)->whereNull('issue_id')->findOrFail($photo);
        Gate::authorize('view', $record);

        return $this->image($record);
    }

    public function publicImage(string $photo, ProjectSites $sites): StreamedResponse
    {
        abort_unless(function_exists('imagecreatefromstring') && Schema::hasTable('project_photos'), 404);
        $record = ProjectPhoto::query()->publishedProjectImage()
            ->whereIn('project_id', $sites->publishedSites()->select('projects.id'))->findOrFail($photo, ['id', 'path']);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($record->path) && $disk->size($record->path) <= 5 * 1024 * 1024, 404);

        $bytes = $disk->get($record->path);
        abort_unless(is_string($bytes), 404);
        try {
            $size = getimagesizefromstring($bytes);
            abort_unless($size && $size[0] * $size[1] <= 12000000
                && in_array($size['mime'], ['image/jpeg', 'image/png', 'image/webp'], true), 404);
            $image = imagecreatefromstring($bytes);
        } catch (ErrorException) {
            abort(404);
        }
        abort_unless($image, 404);

        // Encode only the decoded pixels, excluding embedded coordinates and other source metadata.
        return response()->stream(fn () => imagejpeg($image, quality: 85), headers: [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function image(ProjectPhoto $photo): StreamedResponse
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($photo->path), 404);

        return $disk->response($photo->path, headers: ['Cache-Control' => 'no-store, private', 'Content-Disposition' => 'inline', 'X-Content-Type-Options' => 'nosniff']);
    }
}
