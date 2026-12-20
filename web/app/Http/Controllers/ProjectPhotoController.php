<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ProjectPhoto;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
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
        Gate::authorize('view', $project);
        $photos = ProjectPhoto::query()->visibleTo(auth()->user())->where('project_id', $project->id)->latest('id')->paginate(20);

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
        $path = $validated['photo']->store('project-photos', 'local');
        abort_if($path === false, 503, 'The photo could not be stored.');
        try {
            ProjectPhoto::query()->forceCreate([
                'project_id' => $project->id, 'uploaded_by' => $request->user()->id,
                'path' => $path, 'caption' => $validated['caption'],
            ]);
        } catch (Throwable $failure) {
            $disk->delete($path);
            throw $failure;
        }

        return back()->with('status', 'Photo uploaded privately.');
    }

    public function visibility(Request $request, Project $project, string $photo): RedirectResponse
    {
        abort_unless(Schema::hasTable('project_photos'), 404);
        $request->validate(['published' => ['required', 'boolean']]);
        $record = ProjectPhoto::query()->where('project_id', $project->id)->findOrFail($photo);
        Gate::authorize('view', $record);
        abort_if($record->issue_id !== null && $request->boolean('published'), 403);
        abort_if($request->boolean('published') && ($project->archived_at || $project->association->archived_at), 404);
        $record->forceFill(['published_at' => $request->boolean('published') ? now() : null])->save();

        return back()->with('status', 'Photo visibility saved.');
    }

    public function preview(Project $project, string $photo): StreamedResponse
    {
        abort_unless(Schema::hasTable('project_photos'), 404);

        $record = ProjectPhoto::query()->where('project_id', $project->id)->findOrFail($photo);
        Gate::authorize('view', $record);

        return $this->image($record);
    }

    private function image(ProjectPhoto $photo): StreamedResponse
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($photo->path), 404);

        return $disk->response($photo->path, headers: ['Cache-Control' => 'no-store, private', 'Content-Disposition' => 'inline', 'X-Content-Type-Options' => 'nosniff']);
    }
}
