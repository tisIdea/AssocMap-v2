<?php

namespace App\Services;

use App\Models\Project;
use App\Models\User;
use App\Support\UuidRecord;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProjectStocking
{
    public function __construct(private AssociationWorkflowAccess $access, private ProductionCycles $cycles) {}

    public function record(User $user, Project $project, array $data): string
    {
        return DB::transaction(function () use ($user, $project, $data): string {
            $actor = $this->access->lockActor($user, 'field_officer', null);
            $project = $this->access->lockProject($project, exclusive: true);
            if ($actor->staff_role === null) {
                $this->access->requireOfficer($actor, $project->association_id, 'secretary');
            } else {
                $this->access->lockStaffAssignment($actor, $project->association_id);
            }
            $existing = DB::table('project_stockings')->where('project_id', $project->id)->where('stocking_key', $data['stocking_key'])->first();
            if ($existing !== null) {
                $selection = $existing->starts_cycle ? 'new' : (string) $existing->cycle_id;
                if ((string) $existing->delivery_id !== (string) $data['delivery_id'] || $existing->stocked_on !== $data['stocked_on']
                    || ! BigDecimal::of($existing->quantity)->isEqualTo($data['quantity']) || $selection !== (string) $data['cycle_selection']) {
                    throw ValidationException::withMessages(['stocking_key' => 'This key already belongs to a different stocking record.']);
                }

                return $existing->id;
            }
            $this->access->requireOpenProject($project);
            $delivery = $this->availableReceipts($project)->where('project_deliveries.id', $data['delivery_id'])->firstOrFail();
            ProjectSiteReadiness::requireReady($project, $delivery->site_id);
            if ($data['stocked_on'] < $delivery->delivered_on) {
                throw ValidationException::withMessages(['stocked_on' => 'Stocking cannot precede the actual delivery date.']);
            }
            if ($this->remaining($delivery->quantity, $delivery->stocked_quantity)->isLessThan($data['quantity'])) {
                throw ValidationException::withMessages(['quantity' => 'Stocking cannot exceed the remaining accepted quantity.']);
            }
            $cycle = $this->cycles->forStocking($project, $delivery, $data['stocked_on'], $data['cycle_selection']);
            $id = UuidRecord::insert(DB::table('project_stockings'), [
                'project_id' => $project->id, 'delivery_id' => $delivery->id, 'cycle_id' => $cycle,
                'recorded_by' => $actor->id, 'stocking_key' => $data['stocking_key'], 'stocked_on' => $data['stocked_on'],
                'quantity' => $data['quantity'], 'starts_cycle' => $data['cycle_selection'] === 'new',
            ]);
            $project->recordImplementationStart($data['stocked_on'], stocking: true);

            return $id;
        }, 3);
    }

    public function options(Project $project): Collection
    {
        return $this->availableReceipts($project)
            ->join('project_sites as site', 'site.id', '=', 'project_deliveries.site_id')->whereNull('site.archived_at')->where('site.readiness', 'ready')
            ->addSelect('site.name as site_name')->orderByDesc('project_deliveries.delivered_on')->orderByDesc('project_deliveries.id')->get()
            ->filter(function ($receipt) {
                $receipt->remaining = $this->remaining($receipt->quantity, $receipt->stocked_quantity);

                return $receipt->remaining->isPositive();
            });
    }

    private function availableReceipts(Project $project): Builder
    {
        return ProjectInputs::confirmed(DB::table('project_deliveries'))
            ->where('project_deliveries.project_id', $project->id)->whereNull('project_deliveries.cycle_id')
            ->whereNotNull('project_deliveries.site_id')->whereNotNull('project_deliveries.stock_type')->select('project_deliveries.*')
            ->selectSub(DB::table('project_stockings')->whereColumn('delivery_id', 'project_deliveries.id')
                ->selectRaw('coalesce(sum(quantity), 0)'), 'stocked_quantity');
    }

    private function remaining(string|float|int $quantity, string|float|int $stocked): BigDecimal
    {
        return BigDecimal::of($quantity)->minus(BigDecimal::of($stocked)->toScale(2, RoundingMode::HalfUp));
    }
}
