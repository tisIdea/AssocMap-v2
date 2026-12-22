<?php

namespace App\Services;

use App\Models\Project;
use App\Models\ProjectVisit;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ProjectRecordService
{
    public function __construct(private AssociationWorkflowAccess $access, private ProductionCycles $cycles) {}

    public function recordVisit(User $actor, string $projectId, array $data): ProjectVisit
    {
        return DB::transaction(function () use ($actor, $projectId, $data): ProjectVisit {
            $officer = $this->access->lockActor($actor, 'field_officer');
            $project = $this->lockOpenProject($officer, $projectId, $data['visit_date']);

            $visit = new ProjectVisit;
            $visit->field_officer_id = $officer->id;
            $visit->visit_date = $data['visit_date'];
            $visit->observations = $data['observations'];
            $visit->recommendations = $data['recommendations'];
            $visit->follow_up_date = $data['follow_up_date'] ?? null;
            $project->visits()->save($visit);

            return $visit;
        }, 3);
    }

    private function lockOpenProject(User $actor, string $projectId, string $eventDate): Project
    {
        $project = $this->access->lockProject($projectId, exclusive: true);
        $this->cycles->requireRecorder($actor, $project, $eventDate);
        $this->access->requireOpenProject($project);

        return $project;
    }
}
