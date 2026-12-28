<?php

namespace App\Services;

use App\Models\Project;
use App\Models\ProjectHarvest;
use App\Models\ProjectHarvestSale;
use App\Models\ProjectHarvestUse;
use App\Models\ProjectMonitoringVisit;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProjectMonitoringService
{
    public function __construct(private AssociationWorkflowAccess $access, private ProductionCycles $cycles) {}

    public function recordHarvest(User $actor, string $projectId, array $data, ?string $harvestId = null): ProjectHarvest
    {
        return DB::transaction(function () use ($actor, $projectId, $data, $harvestId): ProjectHarvest {
            $recorder = $this->access->lockActor($actor, 'system_admin', 'field_officer', null);
            $project = $this->lockOpenProject($recorder, $projectId, $data['harvest_date']);
            $harvest = $harvestId === null ? new ProjectHarvest : $project->harvests()->findOrFail($harvestId);
            $cycleId = $this->validateHarvestCycle($project, $recorder, $harvest, $data);
            if ($harvest->exists) {
                $this->requireCompatibleDistribution($harvest, $data);
            }
            $before = $harvest->exists ? ['quantity' => $harvest->quantity] : [];

            $harvest->forceFill([
                'cycle_id' => $cycleId, 'harvest_date' => $data['harvest_date'], 'quantity' => $data['quantity'],
                'unit' => $data['unit'], 'remarks' => $data['remarks'] ?? null,
                'recorded_by' => $harvest->recorded_by ?? $recorder->id,
            ]);
            $changed = ! $harvest->exists || $harvest->isDirty();
            $project->harvests()->save($harvest);
            // Audit the actual change without changing the original recorder or storing remarks.
            if ($changed) {
                app(AuditRecorder::class)->record('operation.harvest_saved', 'success', 'project_harvest', (string) $harvest->id, $before, ['quantity' => $harvest->quantity], $recorder);
            }

            return $harvest;
        }, 3);
    }

    private function requireCompatibleDistribution(ProjectHarvest $harvest, array $data): void
    {
        $used = $this->distributed($harvest);
        $dateChangedPastDistribution = $harvest->sales()->where('sale_date', '<', $data['harvest_date'])->exists()
            || $harvest->uses()->where('used_on', '<', $data['harvest_date'])->exists();
        $unitCompatible = ! $used->isPositive() || $harvest->unit === $data['unit'];
        $stockCompatible = $unitCompatible && ! $used->isGreaterThan($data['quantity']);
        if (! $stockCompatible || $dateChangedPastDistribution) {
            throw ValidationException::withMessages(['quantity' => 'Keep the harvest date, unit and quantity compatible with the recorded sales and uses.']);
        }
    }

    private function validateHarvestCycle(Project $project, User $actor, ProjectHarvest $harvest, array $data): int|string|null
    {
        $cycleId = $data['cycle_id'] ?? $harvest->cycle_id;
        if ($cycleId === null) {
            $this->requireLegacyHarvestEdit($actor, $harvest);

            return null;
        }

        $cycle = $this->cycles->find($project, $cycleId);
        $this->requireOriginalCycle($harvest, $cycleId);
        if ($data['unit'] !== 'kg' || $data['harvest_date'] < $cycle->started_on) {
            throw ValidationException::withMessages(['harvest_date' => 'Record the harvest in kilograms on or after the cycle start.']);
        }

        return $cycleId;
    }

    private function requireLegacyHarvestEdit(User $actor, ProjectHarvest $harvest): void
    {
        if ($actor->staff_role === null || ! $harvest->exists) {
            throw ValidationException::withMessages(['cycle_id' => 'Select the production cycle for this harvest.']);
        }
    }

    private function requireOriginalCycle(ProjectHarvest $harvest, int|string $cycleId): void
    {
        if ($harvest->exists && (string) $cycleId !== (string) $harvest->cycle_id) {
            throw ValidationException::withMessages(['cycle_id' => 'The harvest stays with its recorded cycle.']);
        }
    }

    public function recordDistribution(User $actor, string $projectId, HarvestDistribution $distribution): ProjectHarvestSale|ProjectHarvestUse
    {
        return DB::transaction(function () use ($actor, $projectId, $distribution): ProjectHarvestSale|ProjectHarvestUse {
            $date = $distribution->type->dateColumn();
            $quantity = $distribution->type->quantityColumn();
            $data = $distribution->data;
            $recorder = $this->access->lockActor($actor, 'system_admin', 'field_officer', null);
            $project = $this->lockOpenProject($recorder, $projectId, $data[$date]);
            $harvest = $project->harvests()->findOrFail($distribution->harvestId);
            $sale = $distribution->type === HarvestDistributionType::Sale;
            if (! $sale || $recorder->staff_role === null) {
                abort_unless($harvest->cycle_id !== null && $harvest->unit === 'kg', 404);
            }

            if ($data[$date] < $harvest->harvest_date->toDateString()) {
                throw ValidationException::withMessages([$date => 'The date must be on or after the harvest date.']);
            }

            $records = $sale ? $harvest->sales() : $harvest->uses();
            $record = $distribution->recordId === null ? $records->make() : $records->findOrFail($distribution->recordId);
            $alreadyRecorded = $this->distributed($harvest)->minus($record->{$quantity} ?? '0');
            if ($alreadyRecorded->plus($data[$quantity])->isGreaterThan($harvest->quantity)) {
                throw ValidationException::withMessages([$quantity => 'The quantity exceeds the stock remaining from this harvest.']);
            }

            $fields = $sale ? ['quantity_sold', 'unit_price'] : ['quantity_used'];
            $before = $record->exists ? $record->only($fields) : [];
            $record->forceFill($data + ['recorded_by' => $record->recorded_by ?? $recorder->id]);
            $changed = ! $record->exists || $record->isDirty();
            $records->save($record);

            // Advance the locked row version as well as persisting the child record.
            Project::query()->whereKey($project->id)->update(['updated_at' => now()]);
            if ($changed) {
                app(AuditRecorder::class)->record($sale ? 'operation.sale_saved' : 'operation.harvest_use_saved', 'success', $sale ? 'project_harvest_sale' : 'project_harvest_use', (string) $record->id, $before, $record->only($fields), $recorder);
            }

            return $record->refresh();
        }, 3);
    }

    private function distributed(ProjectHarvest $harvest): BigDecimal
    {
        $sold = BigDecimal::of($harvest->sales()->sum('quantity_sold'))->toScale(2, RoundingMode::HalfUp);
        $used = BigDecimal::of($harvest->uses()->sum('quantity_used'))->toScale(2, RoundingMode::HalfUp);

        return $sold->plus($used);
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
            app(AuditRecorder::class)->record('operation.visit_recorded', 'success', 'project_visit', (string) $visit->id, authenticatedActor: $officer);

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
