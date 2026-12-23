<?php

namespace App\Services;

use App\Models\ProjectVisit;
use App\Models\User;
use App\Services\Project\AuditLogger;
use App\Services\Project\ProductionOperation;
use App\Support\ProjectSchema;
use Illuminate\Support\Facades\DB;

class ProjectRecordService
{
    public function __construct(private AssociationWorkflowAccess $access, private ProductionCycles $cycles, private AuditLogger $audit) {}

    public function recordVisit(User $actor, string $projectId, array $data): ProjectVisit
    {
        return DB::transaction(function () use ($actor, $projectId, $data): ProjectVisit {
            $officer = $this->access->lockActor($actor, 'field_officer');
            $project = $this->access->lockProject($projectId, exclusive: true);
            $this->cycles->requireRecorder($officer, $project, $data['visit_date']);
            abort_unless($officer->can('recordVisit', $project), 404);

            $visit = new ProjectVisit;
            $visit->field_officer_id = $officer->id;
            $visit->visit_date = $data['visit_date'];
            $visit->observations = $data['observations'];
            $visit->recommendations = $data['recommendations'];
            $visit->follow_up_date = $data['follow_up_date'] ?? null;

            $operation = null;
            if (isset($data['operation_key'])) {
                abort_unless(ProjectSchema::visitSharingAvailable(), 503);
                $operation = new ProductionOperation(strtolower($data['operation_key']), ProjectVisit::SHARING_ACTION,
                    $visit->only(['visit_date', 'observations', 'recommendations', 'follow_up_date']));
                if ($previous = $operation->previous($project, $officer)) {
                    return $project->visits()->findOrFail($previous);
                }
            }

            $this->access->requireOpenProject($project);
            $project->visits()->save($visit);
            if ($operation) {
                $this->audit->write($officer, $project, ProjectVisit::SHARING_ACTION, $visit, $data['visit_date'], new: $operation->metadata());
            }

            return $visit->refresh();
        }, 3);
    }
}
