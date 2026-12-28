<?php

namespace App\Services;

use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

class ProductionCycles
{
    public function __construct(private AssociationWorkflowAccess $access) {}

    public function startForDelivery(Project $project, stdClass $delivery, User $recorder): void
    {
        if ($delivery->stock_type === null) {
            return;
        }

        $commodity = $project->commodity()->sharedLock()->first();
        $expected = match (strtolower($commodity?->name ?? '')) {
            'milkfish', 'tilapia' => 'fingerlings',
            'seaweed' => 'seaweed_seedlings',
            default => null,
        };
        if ($expected !== null && $expected !== $delivery->stock_type) {
            throw ValidationException::withMessages(['stock_type' => 'Select stocking material for the project commodity.']);
        }

        $started = CarbonImmutable::parse($delivery->delivered_on, 'Asia/Manila');
        $inserted = DB::table('project_production_cycles')->insertOrIgnore([
            'project_id' => $project->id,
            'delivery_id' => $delivery->id,
            'started_on' => $delivery->delivered_on,
            'window_starts_on' => $commodity?->harvest_start_days === null ? null : $started->addDays($commodity->harvest_start_days)->toDateString(),
            'window_ends_on' => $commodity?->harvest_end_days === null ? null : $started->addDays($commodity->harvest_end_days)->toDateString(),
        ]);
        if ($inserted > 0) {
            // The existing delivery uniqueness constraint also makes the cycle audit safe on retries.
            $id = DB::table('project_production_cycles')->where('delivery_id', $delivery->id)->value('id');
            app(AuditRecorder::class)->record('operation.cycle_started', 'success', 'production_cycle', (string) $id, authenticatedActor: $recorder);
        }
    }

    public function configureDefault(User $actor, int $commodity, array $data): void
    {
        DB::transaction(function () use ($actor, $commodity, $data): void {
            $admin = $this->access->lockActor($actor, 'system_admin');
            $previous = DB::table('commodities')->where('id', $commodity)->lockForUpdate()->firstOrFail();
            $values = [
                'harvest_start_days' => $data['harvest_start_days'] ?? null,
                'harvest_end_days' => $data['harvest_end_days'] ?? null,
            ];
            DB::table('commodities')->where('id', $commodity)->update($values);
            $current = DB::table('commodities')->where('id', $commodity)->firstOrFail();
            if ($previous->harvest_start_days !== $current->harvest_start_days || $previous->harvest_end_days !== $current->harvest_end_days) {
                app(AuditRecorder::class)->record('operation.harvest_window_changed', 'success', 'commodity', (string) $commodity,
                    ['harvest_start_days' => $previous->harvest_start_days, 'harvest_end_days' => $previous->harvest_end_days],
                    ['harvest_start_days' => $current->harvest_start_days, 'harvest_end_days' => $current->harvest_end_days], $admin);
            }
        }, 3);
    }

    public function saveTarget(User $actor, Project $project, string $cycleId, array $data): void
    {
        DB::transaction(function () use ($actor, $project, $cycleId, $data): void {
            $recorder = $this->access->lockActor($actor, 'field_officer', null);
            $project = $this->access->lockProject($project, exclusive: true);
            $this->requireRecorder($recorder, $project);
            $this->access->requireOpenProject($project);
            $cycle = $this->find($project, $cycleId);

            $window = $this->targetWindow($cycle, $data);

            DB::table('project_production_cycles')->where('id', $cycle->id)->update($window + [
                'target_kg' => $data['target_kg'],
                'target_recorded_by' => $recorder->id,
                'target_recorded_at' => now(),
            ]);
            $current = $this->find($project, $cycleId);
            if ($cycle->target_kg !== $current->target_kg || $cycle->window_starts_on !== $current->window_starts_on || $cycle->window_ends_on !== $current->window_ends_on) {
                app(AuditRecorder::class)->record('operation.production_target_changed', 'success', 'production_cycle', (string) $cycle->id,
                    ['target_kg' => $cycle->target_kg], ['target_kg' => $current->target_kg], $recorder);
            }
        }, 3);
    }

    private function targetWindow(stdClass $cycle, array $data): array
    {
        $newStart = $data['window_starts_on'] ?? null;
        if ($newStart !== null && $newStart < $cycle->started_on) {
            throw ValidationException::withMessages(['window_starts_on' => 'The harvest window cannot begin before the cycle starts.']);
        }

        $start = $newStart ?? $cycle->window_starts_on;
        $end = $data['window_ends_on'] ?? $cycle->window_ends_on;
        $changed = $start !== $cycle->window_starts_on || $end !== $cycle->window_ends_on;
        if ($changed && $this->hasWindowWithHarvests($cycle)) {
            throw ValidationException::withMessages(['window_starts_on' => 'A harvest window used by recorded harvests is preserved.']);
        }

        return ['window_starts_on' => $start, 'window_ends_on' => $end];
    }

    private function hasWindowWithHarvests(stdClass $cycle): bool
    {
        return $cycle->window_starts_on !== null
            && DB::table('project_harvests')->where('cycle_id', $cycle->id)->exists();
    }

    public function find(Project $project, string|int $cycle): stdClass
    {
        return DB::table('project_production_cycles')->where('project_id', $project->id)->where('id', $cycle)->firstOrFail();
    }

    public function requireRecorder(User $actor, Project $project, ?string $date = null): void
    {
        if ($actor->staff_role !== null) {
            $this->access->requireStaffScope($actor, $project->association_id, $date);

            return;
        }

        $this->access->requireOfficer($actor, $project->association_id, 'treasurer');
    }

    public static function timing(?string $start, ?string $end, ?string $harvest, string $today): string
    {
        if ($start === null || $end === null) {
            return $harvest === null ? 'Awaiting harvest (window not set)' : 'Window not set';
        }
        if ($harvest === null) {
            return $today > $end ? 'Overdue' : 'Awaiting harvest';
        }

        return match (true) {
            $harvest < $start => 'Early',
            $harvest > $end => 'Late',
            default => 'On time',
        };
    }
}
