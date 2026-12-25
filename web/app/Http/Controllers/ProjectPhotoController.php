<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProjectPhotoRequest;
use App\Models\Project;
use App\Models\ProjectPhoto;
use App\Services\Project\GalleryImage;
use App\Services\Project\ProjectGallery;
use App\Services\ProjectSites;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProjectPhotoController extends Controller
{
    public function __construct(private ProjectGallery $gallery) {}

    public function index(Project $project): View
    {
        Gate::authorize('managePhotos', $project);
        $photos = $project->photos()->whereNull('issue_id')->latest('id')->get();

        return view('admin.projects.photos', compact('project', 'photos'));
    }

    public function store(ProjectPhotoRequest $request, Project $project): RedirectResponse|JsonResponse
    {
        return $this->save($request, $project);
    }

    public function replace(ProjectPhotoRequest $request, Project $project, ProjectPhoto $photo): RedirectResponse|JsonResponse
    {
        return $this->save($request, $project, $photo);
    }

    public function caption(ProjectPhotoRequest $request, Project $project, ProjectPhoto $photo): RedirectResponse|JsonResponse
    {
        return $this->save($request, $project, $photo);
    }

    public function visibility(ProjectPhotoRequest $request, Project $project, ProjectPhoto $photo): RedirectResponse|JsonResponse
    {
        return $this->save($request, $project, $photo);
    }

    public function remove(ProjectPhotoRequest $request, Project $project, ProjectPhoto $photo): RedirectResponse|JsonResponse
    {
        return $this->save($request, $project, $photo);
    }

    private function save(ProjectPhotoRequest $request, Project $project, ?ProjectPhoto $photo = null): RedirectResponse|JsonResponse
    {
        $action = $request->route()->getActionMethod();
        $record = $this->gallery->change($request->user('web'), $project, $action, $request->validated(), $photo?->id);

        if ($request->expectsJson() && ! $request->routeIs('admin.projects.photos.*')) {
            return response()->json(['id' => $record->id], $action === 'store' ? 201 : 200);
        }

        return back()->with('status', $action === 'store' ? 'Photo uploaded privately.' : 'Project gallery updated.');
    }

    public function preview(Project $project, ProjectPhoto $photo): StreamedResponse
    {
        Gate::authorize('managePhotos', $project);
        abort_unless($photo->project_id === $project->id && $photo->issue_id === null, 404);

        return GalleryImage::serve($photo);
    }

    public function publicImage(string $photo, ProjectSites $sites): StreamedResponse
    {
        $record = ProjectPhoto::query()->publishedProjectImage()
            ->whereIn('project_id', $sites->publishedSites()->select('projects.id'))->findOrFail($photo, ['id', 'path']);

        return GalleryImage::serve($record);
    }
}
