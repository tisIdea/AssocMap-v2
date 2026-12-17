<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\AssociationAccountAccess;
use App\Services\AssociationWorkflowAccess;
use App\Services\ProjectInputs;
use App\Services\ProjectReceiptSubmissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class MemberActivityRecordController extends Controller
{
    public function __construct(
        private AssociationWorkflowAccess $access,
        private AssociationAccountAccess $accounts,
        private ProjectInputs $inputs,
    ) {}

    public function project(Request $request, Project $project, string $kind, string $activity): View
    {
        $data = DB::transaction(function () use ($request, $project, $kind, $activity): array {
            $actor = $this->access->lockActor($request->user('web'), null);
            $project = $this->access->lockProject($project);
            $this->access->requireMember($actor, $project->association_id);
            if ($kind === 'deliveries') {
                $input = $this->inputs->progress($this->inputs->records($project)->where('project_deliveries.id', $activity)->firstOrFail());

                $secretary = $this->accounts->canActAs($actor, $project->association_id, 'secretary');

                return compact('project', 'input') + [
                    'receipts' => $this->inputs->receipts($project, $input, withPhotos: false),
                    'canViewBatch' => $secretary && $input->input_batch_id !== null,
                    'canSubmitReceipt' => $secretary && $project->acceptsMonitoring() && ProjectInputs::canReceive($input),
                    'pendingReceiptCount' => $secretary ? ProjectReceiptSubmissions::forPlan($project, $input->id)->whereNull('confirmed_delivery_id')->count() : 0,
                ];
            }
            $training = DB::table('project_trainings')->where('project_id', $project->id)->where('id', $activity)->firstOrFail();
            $canRecordAttendance = $training->status === 'completed'
                && $this->accounts->canActAs($actor, $project->association_id, 'secretary');

            return compact('project', 'training', 'canRecordAttendance');
        }, 3);

        return view('member.activity-record', $data);
    }
}
