<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ProjectPhoto;
use App\Services\AuditRecorder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ProjectPhotoController extends Controller
{
    public function index(Project $project): View
    {
        abort_unless(Schema::hasTable('project_photos'), 404);
        $photos = ProjectPhoto::query()->where('project_id', $project->id)->latest('id')->paginate(20);

        return view('admin.projects.photos', compact('project', 'photos'));
    }

    public function store(Request $request, Project $project): RedirectResponse
    {
        abort_if($project->archived_at || ! Schema::hasTable('project_photos'), 404);
        $validated = $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'caption' => ['required', 'string', 'max:160'],
        ]);
        $disk = Storage::disk('local');
        $path = $validated['photo']->store('project-photos', 'local');
        abort_if($path === false, 503, 'The photo could not be stored.');
        try {
            DB::transaction(function () use ($request, $project, $path, $validated): void {
                $photo = ProjectPhoto::query()->forceCreate([
                    'project_id' => $project->id, 'uploaded_by' => $request->user()->id,
                    'path' => $path, 'caption' => $validated['caption'],
                ]);
                // Persist the private photo and its audit event atomically, without copying its caption or file path.
                app(AuditRecorder::class)->record('project.photo_uploaded', 'success', 'project_photo', (string) $photo->id);
            });
        } catch (Throwable $failure) {
            // A failed commit can have an uncertain outcome. Keep the file if its record might exist.
            try {
                if (! ProjectPhoto::query()->useWritePdo()->where('path', $path)->exists() && ! $disk->delete($path)) {
                    Log::warning('Project photo cleanup could not be confirmed.');
                }
            } catch (Throwable) {
                Log::warning('Project photo cleanup could not be confirmed.');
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
            $record = ProjectPhoto::query()->where('project_id', $project->id)->lockForUpdate()->findOrFail($photo);
            $published = $request->boolean('published');
            abort_if($published && ($project->archived_at || $project->association->archived_at), 404);
            $previous = $record->published_at !== null;
            $record->forceFill(['published_at' => $published ? now() : null])->save();
            // Repeating an existing visibility setting is not another publication transition.
            if ($previous !== $published) {
                app(AuditRecorder::class)->record('project.photo_visibility_changed', 'success', 'project_photo', (string) $record->id, ['published' => $previous], ['published' => $published]);
            }
        });

        return back()->with('status', 'Photo visibility saved.');
    }

    public function preview(Project $project, string $photo): StreamedResponse
    {
        abort_unless(Schema::hasTable('project_photos'), 404);

        return $this->image(ProjectPhoto::query()->where('project_id', $project->id)->findOrFail($photo));
    }

    public function show(string $photo): StreamedResponse
    {
        abort_unless(Schema::hasTable('project_photos'), 404);

        return $this->image(ProjectPhoto::query()->publiclyVisible()->findOrFail($photo));
    }

    private function image(ProjectPhoto $photo): StreamedResponse
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($photo->path), 404);

        // The server checks visibility on every request, including after an admin unpublishes a photo.
        return $disk->response($photo->path, headers: ['Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff']);
    }
}
