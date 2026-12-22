<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\AssociationWorkflowAccess;
use App\Services\ProjectInputs;
use App\Services\ProjectTrainingRecords;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class MemberActivityRecordController extends Controller
{
    public function __construct(
        private AssociationWorkflowAccess $access,
        private ProjectInputs $inputs,
    ) {}

    public function project(Request $request, Project $project, string $kind, string $activity): View
    {
        $data = DB::transaction(function () use ($request, $project, $kind, $activity): array {
            $actor = $this->access->lockActor($request->user('web'), null);
            $project = $this->access->lockProject($project);
            $this->access->requireMember($actor, $project->association_id);
            if ($kind === 'deliveries') {
                $input = $this->inputs->progress($this->inputs->records($project)
                    ->where('id', $this->inputs->inputId($project, $activity))->firstOrFail());

                return compact('project', 'input') + [
                    'receipts' => $this->inputs->receipts($project, $input, staff: false),
                    'canViewBatch' => false,
                    'canSubmitReceipt' => false,
                    'pendingReceiptCount' => 0,
                ];
            }
            $training = ProjectTrainingRecords::query($project->id)->where('id', $activity)->firstOrFail();

            return compact('project', 'training') + ['canRecordAttendance' => false];
        }, 3);

        return view('member.activity-record', $data);
    }
}
