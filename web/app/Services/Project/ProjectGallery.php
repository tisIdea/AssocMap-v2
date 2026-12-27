<?php

namespace App\Services\Project;

use App\Models\Project;
use App\Models\ProjectPhoto;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ProjectGallery
{
    use WorkflowContext;

    public const LIMIT = 10;

    public function __construct(private AuditLogger $audit) {}

    public function change(User $actor, Project $project, string $action, array $data, ?string $id = null): ProjectPhoto
    {
        try {
            return PrivateEvidence::transaction(function (PrivateEvidence $uploads) use ($actor, $project, $action, $data, $id) {
                // Lock the project before counting, including when the gallery is empty.
                [$actor, $project] = $this->scoped($actor, $project, 'managePhotos');
                $reason = null;
                $withdraw = $action === 'visibility' && in_array($data['published'] ?? null, [false, 0, '0'], true) && $id !== null;
                if (! $project->acceptsMonitoring() && ! $withdraw) {
                    throw new DomainRuleException('This project is read-only.');
                }
                $gallery = ProjectPhoto::query()->where('project_id', $project->id)->whereNull('issue_id');
                if ($id === null && $gallery->count() >= self::LIMIT) {
                    throw new DomainRuleException('This project already has 10 photos. Replace or remove one first.');
                }
                $photo = $id === null ? (new ProjectPhoto)->forceFill(['project_id' => $project->id])
                    : $gallery->lockForUpdate()->findOrFail($id);
                if (! $project->acceptsMonitoring()) {
                    $reason = $this->text($data['reason'] ?? null, 'privacy or safety reason');
                    if (! $photo->published_at) {
                        throw new DomainRuleException('This photo is already private.');
                    }
                }
                $old = $photo->only(['caption', 'published_at']);
                $oldPath = $photo->path;
                if ($action === 'replace' && $photo->published_at && empty($data['confirm'])) {
                    throw new DomainRuleException('Confirm replacement of this public photo.');
                }
                $this->apply($uploads, $photo, $actor, $action, $data);
                $this->audit->write($actor, $project, 'gallery_'.$action, $photo, now('Asia/Manila')->toDateString(),
                    reason: $reason, old: $old, new: $photo->exists ? $photo->only(['caption', 'published_at']) : null);
                if ($oldPath && in_array($action, ['replace', 'remove'], true)) {
                    DB::afterCommit(fn () => GalleryImage::discard($oldPath, $photo->id));
                }

                return $photo;
            });
        } catch (DomainRuleException $exception) {
            throw ValidationException::withMessages(['photo' => $exception->getMessage()]);
        }
    }

    private function apply(PrivateEvidence $uploads, ProjectPhoto $photo, User $actor, string $action, array $data): void
    {
        if ($action === 'remove') {
            if (empty($data['confirm']) || ! $photo->delete()) {
                throw new DomainRuleException('Confirm removal across all sites.');
            }

            return;
        }
        if (in_array($action, ['store', 'replace'], true)) {
            $photo->path = $uploads->storeGallery($data['photo']);
            $photo->uploaded_by = $actor->id;
        }
        if (in_array($action, ['store', 'caption'], true)) {
            $photo->caption = $data['caption'] ?? '';
        }
        if ($action === 'visibility') {
            $photo->published_at = $data['published'] ? now() : null;
        }
        if (! $photo->save()) {
            throw new DomainRuleException('The photo could not be saved.');
        }
    }
}
