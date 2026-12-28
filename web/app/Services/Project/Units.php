<?php

namespace App\Services\Project;

use App\Models\Project;
use App\Models\ProjectSite;
use App\Models\ProjectSiteDamage;
use App\Models\ProjectUnit;
use App\Models\ProjectUnitInspection;
use App\Models\ProjectUnitStatus;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Units
{
    use WorkflowContext;

    public function __construct(private ProjectStatusGuard $status, private AuditLogger $audit) {}

    public function compatibleTypes(Project $project): array
    {
        $system = mb_strtolower(Str::squish($project->production_system));

        return config('project-workflow.unit_types')[$system] ?? [$system];
    }

    public function create(User $actor, Project $project, ProjectSite $site, string $label, string $type): ProjectUnit
    {
        return DB::transaction(function () use ($actor, $project, $site, $label, $type): ProjectUnit {
            $actor = $this->actor($actor);
            $project = $this->project($project);
            $this->authorize($actor, 'inspectUnit', $project);
            $this->status->ensure($actor, $project, 'unit_create');
            $site = $this->site($project, $site);
            $label = $this->text($label, 'unit label', 100);
            $type = $this->text($type, 'unit type', 50);
            if (! in_array(mb_strtolower($type), $this->compatibleTypes($project), true)) {
                throw new DomainRuleException('Select the unit type approved for this project.');
            }
            if ($project->units()->whereRaw('lower(label) = ?', [mb_strtolower($label)])->exists()) {
                throw new DomainRuleException('This project already has a unit with that label.');
            }

            $unit = new ProjectUnit;
            $unit->forceFill([
                'project_id' => $project->id, 'site_id' => $site->id, 'label' => $label,
                'unit_type' => mb_strtolower($type), 'status' => ProjectUnitStatus::Planned,
            ])->save();
            $this->audit->write($actor, $project, 'unit_created', $unit, now('Asia/Manila')->toDateString(),
                new: ['label' => $label, 'status' => ProjectUnitStatus::Planned->value, 'site_id' => $site->id]);

            return $unit;
        });
    }

    public function inspect(User $actor, Project $project, ProjectSite $site, ProjectUnit $unit, string $inspectedOn, string $findings,
        ?string $operationKey = null): ProjectUnitInspection
    {
        return SiteOperation::write(fn () => $this->recordDecision($actor, $project, $site, $unit, $inspectedOn, $findings,
            ProjectUnitStatus::Ready, $operationKey), $operationKey === null ? null : 'project_unit_inspections_operation_unique');
    }

    public function reactivate(User $actor, Project $project, ProjectSite $site, ProjectUnit $unit, string $inspectedOn,
        string $findings, string $operationKey, int $inspectionCount, int $clearanceCount): ProjectUnitInspection
    {
        return SiteOperation::write(fn () => $this->recordDecision($actor, $project, $site, $unit, $inspectedOn, $findings,
            ProjectUnitStatus::Ready, $operationKey, $inspectionCount, $clearanceCount), 'project_unit_inspections_operation_unique');
    }

    public function retire(User $actor, Project $project, ProjectSite $site, ProjectUnit $unit, string $inspectedOn, string $findings): void
    {
        DB::transaction(fn () => $this->recordDecision($actor, $project, $site, $unit, $inspectedOn, $findings, ProjectUnitStatus::Inactive));
    }

    private function recordDecision(User $actor, Project $project, ProjectSite $site, ProjectUnit $unit, string $date,
        string $findings, ProjectUnitStatus $decision, ?string $operationKey = null,
        ?int $inspectionCount = null, ?int $clearanceCount = null): ProjectUnitInspection
    {
        $actor = $this->actor($actor);
        $project = $this->project($project);
        $this->authorize($actor, 'inspectUnit', $project);
        $site = $this->site($project, $site);
        $unit = $site->units()->where('project_id', $project->id)->lockForUpdate()->find($this->recordId($unit))
            ?? throw new DomainRuleException('This unit is unavailable.');
        $date = $this->date($date);
        $findings = $this->text($findings, 'inspection findings');
        $reactivating = $inspectionCount !== null;
        $values = $reactivating ? ['reactivate', $date, $findings, $inspectionCount, $clearanceCount] : [$date, $findings];
        $operation = $operationKey === null ? null : new SiteOperation($operationKey, $values);
        if ($operation !== null) {
            $previous = ProjectUnitInspection::query()->where('unit_id', $unit->id)
                ->where('inspected_by', $actor->id)->where('operation_key', $operation->key)->first();
            if ($previous !== null) {
                $operation->ensureMatches($previous->request_fingerprint);

                return $previous;
            }
        }

        $this->status->ensure($actor, $project, 'unit_or_damage');
        if ($reactivating) {
            $this->ensureReactivation($unit, $date, $inspectionCount);
        } elseif ($unit->status === ProjectUnitStatus::Inactive) {
            throw new DomainRuleException('This unit is retired. Use Reactivate Unit to record a new inspection.');
        }
        if ($unit->inspected_on !== null && $date < $unit->inspected_on->toDateString()) {
            throw new DomainRuleException('The date cannot precede the latest inspection.', field: 'inspected_on');
        }
        if ($decision === ProjectUnitStatus::Ready) {
            if ($this->openDamage($site)->exists()) {
                throw new DomainRuleException('Clear the site damage before marking a unit Ready.');
            }
            $cleared = ProjectSiteDamage::query()->where('site_id', $site->id)->whereNotNull('cleared_at')->count();
            if ($reactivating && $clearanceCount !== $cleared) {
                throw new DomainRuleException('Site damage clearance changed. Refresh the unit and review it again.');
            }
            if ($date < ($this->siteClearanceDate($site) ?? $date)) {
                throw new DomainRuleException('The inspection cannot precede site damage clearance.', field: 'inspected_on');
            }
        }

        $old = $unit->status;
        if (! $unit->forceFill(['status' => $decision, 'inspected_by' => $actor->id, 'inspected_on' => $date, 'inspection_findings' => $findings])->save()) {
            throw new DomainRuleException('The unit readiness decision could not be saved.');
        }
        $inspection = (new ProjectUnitInspection)->forceFill([
            'unit_id' => $unit->id, 'status' => $decision, 'inspected_by' => $actor->id,
            'inspected_on' => $date, 'findings' => $findings,
        ] + ($operation?->metadata() ?? []));
        if (! $inspection->save()) {
            throw new DomainRuleException('The unit inspection history could not be saved.');
        }
        $new = ['status' => $decision->value, 'findings' => $findings, 'inspection_id' => $inspection->id, 'site_id' => $site->id];
        if ($reactivating) {
            $new['reactivated'] = true;
        }
        if ($decision === ProjectUnitStatus::Ready) {
            // History timestamps have second precision. Record which clearance history this inspection followed.
            $new['cleared_damage_count'] = $cleared;
        }
        $this->audit->write($actor, $project, $decision === ProjectUnitStatus::Ready ? 'unit_inspected' : 'unit_retired',
            $unit, $date, old: ['status' => $old->value], new: $new);

        return $inspection;
    }

    private function ensureReactivation(ProjectUnit $unit, string $date, int $inspectionCount): void
    {
        if ($unit->status !== ProjectUnitStatus::Inactive) {
            throw new DomainRuleException('Only an Inactive unit can be reactivated.');
        }

        // Dates alone cannot distinguish two retirements or clearances on the same day.
        $history = ProjectUnitInspection::query()->where('unit_id', $unit->id)
            ->selectRaw('count(*) as total, max(inspected_on) as latest')->first();
        if ((int) $history->total !== $inspectionCount) {
            throw new DomainRuleException('Inspection history changed. Refresh the unit and review it again.');
        }
        if ($date < $history->latest) {
            throw new DomainRuleException('The date cannot precede the latest inspection or retirement.', field: 'inspected_on');
        }
    }
}
