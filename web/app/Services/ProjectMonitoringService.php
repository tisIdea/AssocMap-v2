<?php

namespace App\Services;

use App\Models\Project;
use App\Models\ProjectHarvest;
use App\Models\ProjectHarvestSale;
use App\Models\ProjectMonitoringVisit;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProjectMonitoringService
{
    public function __construct(private AssociationWorkflowAccess $access) {}

    public function recordHarvest(User $actor, string $projectId, array $data): ProjectHarvest
    {
        return DB::transaction(function () use ($actor, $projectId, $data): ProjectHarvest {
            $recorder = $this->access->lockActor($actor, 'system_admin', 'field_officer');
            $project = $this->lockOpenProject($recorder, $projectId, $data['harvest_date']);

            $harvest = new ProjectHarvest;
            $harvest->harvest_date = $data['harvest_date'];
            $harvest->quantity = $data['quantity'];
            $harvest->unit = $data['unit'];
            $harvest->remarks = $data['remarks'] ?? null;
            $harvest->recorded_by = $recorder->id;
            $project->harvests()->save($harvest);

            return $harvest;
        }, 3);
    }

    public function recordSale(User $actor, string $projectId, string $harvestId, array $data): ProjectHarvestSale
    {
        return DB::transaction(function () use ($actor, $projectId, $harvestId, $data): ProjectHarvestSale {
            $recorder = $this->access->lockActor($actor, 'system_admin', 'field_officer');
            $project = $this->lockOpenProject($recorder, $projectId, $data['sale_date']);
            // Serialize sales for this harvest before reading its recorded quantities.
            $harvest = $project->harvests()->lockForUpdate()->findOrFail($harvestId);

            if ($data['sale_date'] < $harvest->harvest_date->toDateString()) {
                throw ValidationException::withMessages(['sale_date' => 'The sale date must be on or after the harvest date.']);
            }

            $available = BigDecimal::of($harvest->quantity)->minus($harvest->sales()->sum('quantity_sold'));
            if ($available->isLessThan($data['quantity_sold'])) {
                throw ValidationException::withMessages(['quantity_sold' => 'The sale exceeds the quantity remaining from this harvest.']);
            }

            $sale = new ProjectHarvestSale;
            $sale->sale_date = $data['sale_date'];
            $sale->quantity_sold = $data['quantity_sold'];
            $sale->unit_price = $data['unit_price'];
            $sale->recorded_by = $recorder->id;
            $harvest->sales()->save($sale);

            // Advance the locked row version so a concurrent snapshot cannot reuse an old sales total.
            ProjectHarvest::query()->whereKey($harvest->getKey())->update(['updated_at' => now()]);

            return $sale->refresh();
        }, 3);
    }

    public function recordVisit(User $actor, string $projectId, array $data): ProjectMonitoringVisit
    {
        return DB::transaction(function () use ($actor, $projectId, $data): ProjectMonitoringVisit {
            $officer = $this->access->lockActor($actor, 'field_officer');
            $project = $this->lockOpenProject($officer, $projectId, $data['visit_date']);

            $visit = new ProjectMonitoringVisit;
            $visit->field_officer_id = $officer->id;
            $visit->visit_date = $data['visit_date'];
            $visit->visit_type = $data['visit_type'];
            $visit->observations = $data['observations'];
            $visit->recommendations = $data['recommendations'];
            $visit->follow_up_date = $data['follow_up_date'] ?? null;
            $project->monitoringVisits()->save($visit);

            return $visit;
        }, 3);
    }

    private function lockOpenProject(User $actor, string $projectId, string $eventDate): Project
    {
        $project = $this->access->lockProject($projectId);
        $this->access->requireStaffScope($actor, $project->association_id, $eventDate);
        $this->access->requireOpenProject($project);

        return $project;
    }
}
