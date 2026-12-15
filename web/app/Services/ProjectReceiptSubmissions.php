<?php

namespace App\Services;

use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProjectReceiptSubmissions
{
    public function __construct(private AssociationWorkflowAccess $access, private ProjectReceiptPhotos $photos) {}

    public static function forPlan(Project $project, int|string $plan): Builder
    {
        return DB::table('project_receipt_submissions')->where('project_id', $project->id)->where('planned_delivery_id', $plan);
    }

    public function submit(User $user, Project $project, string $planId, array $data): int
    {
        DB::transaction(fn () => $this->authorize($user, $project), 3);

        return $this->photos->withUploads($data['photos'] ?? [], function (array $photos) use ($user, $project, $planId, $data): int {
            return DB::transaction(function () use ($user, $project, $planId, $data, $photos): int {
                [$secretary, $project] = $this->authorize($user, $project);
                $plan = DB::table('project_deliveries')->where('project_id', $project->id)
                    ->whereNull('planned_delivery_id')->where('id', $planId)->firstOrFail();
                $existing = DB::table('project_receipt_submissions')->where('project_id', $project->id)
                    ->where('receipt_key', $data['receipt_key'])->first();
                if ($existing !== null) {
                    $hashes = self::photos($existing->id)->pluck('sha256')->all();
                    if ((string) $existing->planned_delivery_id !== $planId || $existing->receiver_name !== $data['receiver_name']
                        || array_diff($hashes, array_keys($photos)) !== [] || array_diff(array_keys($photos), $hashes) !== []) {
                        throw ValidationException::withMessages(['receipt_key' => 'This submission key belongs to a different receipt.']);
                    }

                    return $existing->id;
                }

                $this->access->requireOpenProject($project);
                if (DB::table('project_deliveries')->where('project_id', $project->id)->where('receipt_key', $data['receipt_key'])->exists()) {
                    throw ValidationException::withMessages(['receipt_key' => 'This submission key is already in use. Reload the form and try again.']);
                }
                if (! ProjectInputs::canReceive($plan)) {
                    throw ValidationException::withMessages(['receipt' => 'This input is unavailable for receipt submissions.']);
                }

                $id = self::forPlan($project, $planId)->insertGetId([
                    'project_id' => $project->id, 'planned_delivery_id' => $planId, 'submitted_by' => $secretary->id,
                    'receiver_name' => $data['receiver_name'], 'receipt_key' => $data['receipt_key'],
                ]);
                $position = 0;
                foreach ($photos as $photo) {
                    self::photos($id)->insert($photo + ['submission_id' => $id, 'position' => ++$position]);
                }

                return $id;
            }, 3);
        });
    }

    private function authorize(User $actor, Project $project): array
    {
        $secretary = $this->access->lockActor($actor, null);
        $project = $this->access->lockProject($project, exclusive: true);
        $this->access->requireOfficer($secretary, $project->association_id, 'secretary');

        return [$secretary, $project];
    }

    public static function photos(int $submission): Builder
    {
        return DB::table('project_receipt_submission_photos')->where('submission_id', $submission);
    }
}
