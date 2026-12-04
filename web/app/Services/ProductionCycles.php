<?php

namespace App\Services;

use App\Models\Commodity;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

class ProductionCycles
{
    public function __construct(private AssociationWorkflowAccess $access) {}

    public function linkDelivery(Project $project, stdClass $delivery, int|string|null $selection): void
    {
        if ($delivery->stock_type === null) {
            return;
        }
        if ($delivery->cycle_id !== null) {
            $this->preserveDeliveryCycle($delivery, $selection);

            return;
        }

        $commodity = $project->commodity()->sharedLock()->first();
        $expected = match (strtolower($commodity?->name ?? '')) {
            'milkfish', 'tilapia' => StockingMaterial::Fingerlings,
            'seaweed' => StockingMaterial::SeaweedPropagules,
            default => null,
        };
        if ($expected !== null && $expected->value !== StockingMaterial::formValue($delivery->stock_type)) {
            throw ValidationException::withMessages([
                'stock_type' => 'Use fingerlings for milkfish or tilapia and seaweed propagules for seaweed.',
            ]);
        }

        $cycleId = $selection === null || $selection === 'new'
            ? $this->startForDelivery($project, $delivery, $commodity)
            : $this->matchingCycle($project, $selection)->id;

        DB::table('project_deliveries')->where('id', $delivery->id)->update(['cycle_id' => $cycleId]);
    }

    public function preserveDeliveryCycle(stdClass $delivery, int|string|null $selection): void
    {
        if ($selection === null) {
            return;
        }

        $matches = $selection === 'new'
            ? DB::table('project_production_cycles')->where('id', $delivery->cycle_id)->where('delivery_id', $delivery->id)->exists()
            : (string) $selection === (string) $delivery->cycle_id;
        if (! $matches) {
            throw ValidationException::withMessages(['cycle_selection' => 'This delivery stays with its recorded production cycle.']);
        }
    }

    private function startForDelivery(Project $project, stdClass $delivery, ?Commodity $commodity): int
    {
        $started = CarbonImmutable::parse($delivery->delivered_on, 'Asia/Manila');

        return DB::table('project_production_cycles')->insertGetId([
            'project_id' => $project->id,
            'commodity_id' => $commodity?->id,
            'delivery_id' => $delivery->id,
            'started_on' => $delivery->delivered_on,
            'window_starts_on' => $commodity?->harvest_start_days === null ? null : $started->addDays($commodity->harvest_start_days)->toDateString(),
            'window_ends_on' => $commodity?->harvest_end_days === null ? null : $started->addDays($commodity->harvest_end_days)->toDateString(),
        ]);
    }

    public function deliveryOptions(Project $project): Collection
    {
        if ($project->commodity_id === null) {
            return collect();
        }

        return DB::table('project_production_cycles')->where('project_id', $project->id)
            ->where('commodity_id', $project->commodity_id)->orderByDesc('started_on')->orderByDesc('id')
            ->get(['id', 'started_on']);
    }

    private function matchingCycle(Project $project, int|string $cycleId): stdClass
    {
        $cycle = $this->find($project, $cycleId);
        if ($cycle->commodity_id === null || (int) $cycle->commodity_id !== (int) $project->commodity_id) {
            throw ValidationException::withMessages(['cycle_selection' => 'Select a cycle for the same project commodity.']);
        }

        return $cycle;
    }

    public function configureDefault(User $actor, int $commodity, array $data): void
    {
        DB::transaction(function () use ($actor, $commodity, $data): void {
            $this->access->lockActor($actor, 'system_admin');
            DB::table('commodities')->where('id', $commodity)->lockForUpdate()->firstOrFail();
            DB::table('commodities')->where('id', $commodity)->update([
                'harvest_start_days' => $data['harvest_start_days'] ?? null,
                'harvest_end_days' => $data['harvest_end_days'] ?? null,
            ]);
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

    public static function timing(?string $start, ?string $end, string $harvest): ?string
    {
        if ($start === null || $end === null) {
            return null;
        }

        return match (true) {
            $harvest < $start => 'Early',
            $harvest > $end => 'Late',
            default => 'On Time',
        };
    }
}
