<?php

namespace App\Services;

use App\Models\AssociationPosition;
use App\Models\Project;
use App\Models\User;
use App\Support\UuidRecord;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

class ProjectReceiptSubmissions
{
    public function __construct(private AssociationWorkflowAccess $access, private ProjectReceiptPhotos $photos) {}

    public static function forPlan(Project $project, string $plan): Builder
    {
        return DB::table('project_receipt_submissions')->where('project_id', $project->id)->where('planned_delivery_id', $plan);
    }

    public function submit(User $user, Project $project, string $planId, array $data): string
    {
        DB::transaction(fn () => $this->authorize($user, $project), 3);

        return $this->photos->withUploads($data['photos'] ?? [], function (array $photos) use ($user, $project, $planId, $data): string {
            return DB::transaction(function () use ($user, $project, $planId, $data, $photos): string {
                [$secretary, $project] = $this->authorize($user, $project);
                $plan = DB::table('project_deliveries')->where('project_id', $project->id)
                    ->whereNull('planned_delivery_id')->where('id', $planId)->firstOrFail();
                ProjectInputBatches::requireIndividualPlan($plan);
                $existing = DB::table('project_receipt_submissions')->where('project_id', $project->id)
                    ->where('receipt_key', $data['receipt_key'])->first();
                if ($existing !== null) {
                    if (! $this->matchesRetry($existing, $planId, $data, $photos)) {
                        throw ValidationException::withMessages(['receipt_key' => 'This submission key belongs to a different receipt.']);
                    }

                    return $existing->id;
                }

                $this->requireNewSubmission($project, $plan, $data['receipt_key']);

                $id = UuidRecord::insert(self::forPlan($project, $planId), [
                    'project_id' => $project->id, 'planned_delivery_id' => $planId, 'submitted_by' => $secretary->id,
                    'receiver_name' => $data['receiver_name'], 'receipt_key' => $data['receipt_key'],
                ]);
                $position = 0;
                foreach ($photos as $photo) {
                    self::photos($id)->insert($photo + ['id' => (string) Str::uuid7(), 'submission_id' => $id, 'position' => ++$position]);
                }

                return $id;
            }, 3);
        });
    }

    private function requireNewSubmission(Project $project, stdClass $plan, mixed $key): void
    {
        $this->access->requireOpenProject($project);
        if (DB::table('project_deliveries')->where('project_id', $project->id)->where('receipt_key', $key)->exists()) {
            throw ValidationException::withMessages(['receipt_key' => 'This submission key is already in use. Reload the form and try again.']);
        }
        if (! ProjectInputs::canReceive($plan)) {
            throw ValidationException::withMessages(['receipt' => 'This input is unavailable for receipt submissions.']);
        }
    }

    private function matchesRetry(stdClass $existing, string $planId, array $data, array $photos): bool
    {
        $hashes = self::photos($existing->id)->pluck('sha256')->all();
        if ((string) $existing->planned_delivery_id !== $planId || $existing->receiver_name !== $data['receiver_name']) {
            return false;
        }

        $uploadedHashes = array_keys($photos);

        return array_diff($hashes, $uploadedHashes) === [] && array_diff($uploadedHashes, $hashes) === [];
    }

    private function authorize(User $actor, Project $project): array
    {
        $secretary = $this->access->lockActor($actor, null);
        $project = $this->access->lockProject($project, exclusive: true);
        $this->access->requireOfficer($secretary, $project->association_id, AssociationPosition::Secretary->value);

        return [$secretary, $project];
    }

    public static function photos(string $submission): Builder
    {
        return DB::table('project_receipt_submission_photos')->where('submission_id', $submission);
    }
}
