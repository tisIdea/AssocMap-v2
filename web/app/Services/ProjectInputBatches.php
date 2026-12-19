<?php

namespace App\Services;

use App\Models\AssociationPosition;
use App\Models\Project;
use App\Models\User;
use App\Support\UuidRecord;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

class ProjectInputBatches
{
    public function __construct(private AssociationWorkflowAccess $access) {}

    public static function requireIndividualPlan(stdClass $plan): void
    {
        if ($plan->input_batch_id !== null || ($plan->from_approval && DB::table('project_deliveries')->where('approval_input_id', $plan->id)->exists())) {
            throw ValidationException::withMessages(['batch' => 'Manage this input from its delivery batch.']);
        }
    }

    public function workspace(User $user, Project $project, ?string $batchId): array
    {
        return DB::transaction(function () use ($user, $project, $batchId): array {
            [$actor, $project] = $this->authorize($user, $project, write: false, admin: true);
            $batches = self::batches($project)->orderByDesc('id')->paginate(15)->withQueryString();
            $selected = $batchId === null ? null : self::batches($project)->find($batchId);
            abort_if($batchId !== null && $selected === null, 404);

            $receipts = $selected ? self::receipts($selected)->orderByDesc('id')->paginate(15, pageName: 'receipts_page')->withQueryString() : collect();
            $receiptIds = $selected ? $receipts->getCollection()->pluck('id') : [];

            return [
                'role' => $actor->staff_role, 'project' => $project, 'batches' => $batches, 'selected' => $selected,
                'approved' => $this->approved($project)->orderBy('id')->get(),
                'readySites' => ProjectSiteReadiness::sites($project)->where('readiness', 'ready')->orderBy('name')->get(['id', 'name']),
                'lines' => $selected ? self::lines($selected)->orderBy('id')->get() : collect(),
                'receipts' => $receipts,
                'receiptLines' => DB::table('project_batch_receipt_lines as line')->join('project_deliveries as delivery', 'delivery.id', '=', 'line.delivery_id')
                    ->whereIn('line.receipt_id', $receiptIds)->orderBy('line.delivery_id')->get(['line.*', 'delivery.item', 'delivery.unit'])->groupBy('receipt_id'),
                'photos' => DB::table('project_batch_receipt_photos')->whereIn('receipt_id', $receiptIds)->orderBy('position')->get(['receipt_id', 'position'])->groupBy('receipt_id'),
            ];
        }, 3);
    }

    public function schedule(User $user, Project $project, array $data): string
    {
        return DB::transaction(function () use ($user, $project, $data): string {
            [$actor, $project] = $this->authorize($user, $project, officerOnly: true);
            $existing = self::batches($project)->where('batch_key', $data['batch_key'])->first();
            if ($existing !== null) {
                $same = $existing->scheduled_on === $data['scheduled_on']
                    && (string) $existing->site_id === (string) ($data['site_id'] ?? null)
                    && $this->sameQuantities(self::lines($existing)->pluck('quantity', 'approval_input_id')->all(), $data['quantities']);
                $this->require($same, 'batch_key', 'This batch key already belongs to a different schedule.');

                return $existing->id;
            }

            $inputs = $this->approved($project)->whereIn('project_deliveries.id', array_keys($data['quantities']))->get();
            $this->require($inputs->count() === count($data['quantities']), 'quantities', 'Choose inputs from this project’s approved list.');
            $hasStock = $inputs->contains(fn (stdClass $input) => $input->stock_type !== null);
            $site = $data['site_id'] ?? null;
            if ($hasStock) {
                $this->require($inputs->every(fn (stdClass $input) => $input->stock_type !== null), 'quantities', 'Schedule installation materials and live inputs in separate batches.');
                $commodity = $project->commodity()->sharedLock()->value('name');
                foreach ($inputs as $input) {
                    StockingMaterial::requireCommodityMatch($commodity, $input->stock_type, 'quantities.'.$input->id);
                }
                ProjectSiteReadiness::requireReady($project, $site);
            } else {
                $this->require($site === null, 'site_id', 'Choose a receiving site only for live inputs.');
            }
            $id = UuidRecord::insert(self::batches($project), [
                'project_id' => $project->id, 'site_id' => $site, 'scheduled_by' => $actor->id,
                'batch_key' => $data['batch_key'], 'scheduled_on' => $data['scheduled_on'],
            ]);
            foreach ($inputs as $input) {
                $quantity = $data['quantities'][$input->id];
                $this->require($input->scheduled_on === null && $input->status === 'scheduled'
                    && $this->decimal($input->allocated_quantity)->plus($quantity)->isLessThanOrEqualTo($input->quantity),
                    'quantities.'.$input->id, 'The scheduled quantity exceeds the remaining approved quantity.');
                DB::table('project_deliveries')->insert([
                    'id' => (string) Str::uuid7(),
                    'project_id' => $project->id, 'input_batch_id' => $id, 'approval_input_id' => $input->id,
                    'recorded_by' => $actor->id, 'site_id' => $site, 'scheduled_on' => $data['scheduled_on'],
                    'item' => $input->item, 'unit' => $input->unit, 'stock_type' => $input->stock_type,
                    'quantity' => $quantity, 'is_input_plan' => true, 'is_required' => false, 'status' => 'scheduled',
                ]);
            }

            return $id;
        }, 3);
    }

    public function record(User $user, Project $project, string $batchId, array $data, ProjectReceiptPhotos $storage): string
    {
        DB::transaction(function () use ($user, $project, $batchId): void {
            [, $project] = $this->authorize($user, $project);
            self::batches($project)->where('id', $batchId)->firstOrFail();
        }, 3);

        return $storage->withUploads($data['photos'] ?? [], fn (array $photos): string => DB::transaction(
            fn (): string => $this->saveReceipt($user, $project, $batchId, $data, $photos),
            3,
        ));
    }

    private function saveReceipt(User $user, Project $project, string $batchId, array $data, array $photos): string
    {
        [$actor, $project] = $this->authorize($user, $project);
        $batch = self::batches($project)->where('id', $batchId)->firstOrFail();
        $existing = self::receipts($batch)->where('receipt_key', $data['receipt_key'])->first();
        if ($existing !== null) {
            $storedLines = $this->receiptLines($existing);
            $same = $existing->receiver_name === $data['receiver_name'] && $existing->delivered_on === $data['delivered_on']
                && $this->sameQuantities($storedLines->pluck('arrived_quantity', 'delivery_id')->all(), array_map(fn (array $line) => $line['arrived'], $data['lines']))
                && $this->sameQuantities($storedLines->pluck('accepted_quantity', 'delivery_id')->all(), array_map(fn (array $line) => $line['accepted'], $data['lines']));
            $storedHashes = self::photos($existing)->pluck('sha256')->all();
            $this->require($same && count($storedHashes) === count($photos) && array_diff($storedHashes, array_keys($photos)) === [],
                'receipt_key', 'This receipt key already belongs to a different receipt.');

            return $existing->id;
        }
        $this->require($batch->deferred_reason === null, 'receipt', 'Resume this batch before recording another receipt.');
        $this->validateBalances($batch, $data['lines']);

        $id = UuidRecord::insert(self::receipts($batch), [
            'batch_id' => $batch->id, 'recorded_by' => $actor->id, 'receipt_key' => $data['receipt_key'],
            'receiver_name' => $data['receiver_name'], 'delivered_on' => $data['delivered_on'],
        ]);
        foreach ($data['lines'] as $deliveryId => $line) {
            DB::table('project_batch_receipt_lines')->insert([
                'receipt_id' => $id, 'delivery_id' => $deliveryId,
                'arrived_quantity' => $line['arrived'], 'accepted_quantity' => $line['accepted'],
            ]);
        }
        $position = 0;
        foreach ($photos as $photo) {
            DB::table('project_batch_receipt_photos')->insert($photo + ['receipt_id' => $id, 'position' => ++$position]);
        }

        return $id;
    }

    public function confirm(User $user, Project $project, string $batchId, string $receiptId): bool
    {
        return DB::transaction(function () use ($user, $project, $batchId, $receiptId): bool {
            [$actor, $project] = $this->authorize($user, $project);
            $batch = self::batches($project)->where('id', $batchId)->firstOrFail();
            $receipt = self::receipts($batch)->where('id', $receiptId)->firstOrFail();
            if ($receipt->confirmed_at !== null) {
                return true;
            }
            if ($batch->site_id !== null && ! ProjectSiteReadiness::isReady($project, $batch->site_id)) {
                $this->defer($project, $batch);

                return false;
            }
            $this->require($batch->deferred_reason === null, 'receipt', 'Ask the assigned Field Officer to resume this batch.');
            $lines = $this->receiptLines($receipt)->map(fn (stdClass $line) => [
                'arrived' => $line->arrived_quantity, 'accepted' => $line->accepted_quantity,
            ])->all();
            $deliveries = $this->validateBalances($batch, $lines);
            foreach ($deliveries as $delivery) {
                $this->confirmLine($project, $actor, $receipt, $delivery, $lines[$delivery->id]['accepted']);
            }
            self::receipts($batch)->where('id', $receiptId)->update(['confirmed_at' => now(), 'confirmed_by' => $actor->id]);

            return true;
        }, 3);
    }

    public function resume(User $user, Project $project, string $batchId, string $scheduledOn): void
    {
        DB::transaction(function () use ($user, $project, $batchId, $scheduledOn): void {
            [, $project] = $this->authorize($user, $project, officerOnly: true);
            $batch = self::batches($project)->where('id', $batchId)->firstOrFail();
            $this->require($batch->deferred_reason !== null, 'batch', 'Only a deferred batch can be resumed.');
            ProjectSiteReadiness::requireReady($project, $batch->site_id);
            self::batches($project)->where('id', $batchId)->update(['scheduled_on' => $scheduledOn, 'deferred_reason' => null]);
            DB::table('project_deliveries')->where('input_batch_id', $batchId)->where('status', 'scheduled')
                ->update(['scheduled_on' => $scheduledOn, 'deferred_reason' => null]);
        }, 3);
    }

    private function defer(Project $project, stdClass $batch): void
    {
        $reason = 'Receiving site is no longer Ready.';
        self::batches($project)->where('id', $batch->id)->update(['deferred_reason' => $reason]);
        DB::table('project_deliveries')->where('input_batch_id', $batch->id)->where('status', 'scheduled')
            ->update(['deferred_reason' => $reason]);
    }

    private function validateBalances(stdClass $batch, array $lines): Collection
    {
        $deliveries = self::lines($batch)->whereIn('id', array_keys($lines))->get();
        $this->require($deliveries->count() === count($lines), 'lines', 'Choose lines in this delivery batch.');
        foreach ($deliveries as $delivery) {
            $line = $lines[$delivery->id];
            $remaining = $this->decimal($delivery->quantity)->minus($this->decimal($delivery->received_quantity));
            $arrived = $this->decimal($line['arrived']);
            $accepted = $this->decimal($line['accepted']);
            $this->require($arrived->isLessThanOrEqualTo($remaining) && $accepted->isLessThanOrEqualTo($arrived),
                'lines.'.$delivery->id.'.accepted', 'Accepted cannot exceed arrived, and arrived cannot exceed the pending balance.');
        }

        return $deliveries;
    }

    private function confirmLine(Project $project, User $actor, stdClass $receipt, stdClass $delivery, string|int|float $quantity): void
    {
        $quantity = $this->decimal($quantity);
        if ($quantity->isZero()) {
            return;
        }
        DB::table('project_deliveries')->insert([
            'id' => (string) Str::uuid7(),
            'project_id' => $project->id, 'planned_delivery_id' => $delivery->id, 'recorded_by' => $actor->id,
            'site_id' => $delivery->site_id, 'delivered_on' => $receipt->delivered_on, 'item' => $delivery->item,
            'unit' => $delivery->unit, 'stock_type' => $delivery->stock_type, 'quantity' => (string) $quantity,
            'status' => 'completed', 'is_required' => false,
        ]);
        if ($this->decimal($delivery->received_quantity)->plus($quantity)->isEqualTo($delivery->quantity)) {
            $lastDelivery = DB::table('project_deliveries')->where('planned_delivery_id', $delivery->id)->max('delivered_on');
            DB::table('project_deliveries')->where('id', $delivery->id)
                ->update(['status' => 'completed', 'delivered_on' => $lastDelivery, 'deferred_reason' => null]);
        }
    }

    private function authorize(User $user, Project $project, bool $write = true, bool $admin = false, bool $officerOnly = false): array
    {
        $roles = $officerOnly ? ['field_officer'] : ['field_officer', null];
        if ($admin) {
            $roles[] = 'system_admin';
        }
        $actor = $this->access->lockActor($user, ...$roles);
        $project = $this->access->lockProject($project, exclusive: $write);
        if ($actor->staff_role === null) {
            $this->access->requireOfficer($actor, $project->association_id, AssociationPosition::Secretary->value);
        } else {
            $this->access->lockStaffAssignment($actor, $project->association_id);
        }
        if ($write) {
            $this->access->requireOpenProject($project);
        }

        return [$actor, $project];
    }

    public function photo(User $user, Project $project, string $batch, string $receipt, int $position): stdClass
    {
        return DB::transaction(function () use ($user, $project, $batch, $receipt, $position): stdClass {
            [, $project] = $this->authorize($user, $project, write: false, admin: true);
            $batch = self::batches($project)->where('id', $batch)->firstOrFail();
            $receipt = self::receipts($batch)->where('id', $receipt)->firstOrFail();

            return self::photos($receipt)->where('position', $position)->firstOrFail(['storage_key', 'mime_type']);
        }, 3);
    }

    private static function batches(Project $project): Builder
    {
        return DB::table('project_input_batches')->where('project_id', $project->id);
    }

    private static function lines(stdClass $batch): Builder
    {
        return DB::table('project_deliveries')->where('input_batch_id', $batch->id)->select('project_deliveries.*')
            ->selectSub(ProjectInputs::confirmed(DB::table('project_deliveries as accepted'), 'accepted')
                ->whereColumn('accepted.planned_delivery_id', 'project_deliveries.id')->selectRaw('coalesce(sum(accepted.quantity), 0)'), 'received_quantity');
    }

    private function approved(Project $project): Builder
    {
        return DB::table('project_deliveries')->where('project_id', $project->id)->where('from_approval', true)
            ->select('project_deliveries.*')
            ->selectSub(DB::table('project_deliveries as allocated')->whereColumn('allocated.approval_input_id', 'project_deliveries.id')
                ->selectRaw('coalesce(sum(allocated.quantity), 0)'), 'allocated_quantity');
    }

    private static function receipts(stdClass $batch): Builder
    {
        return DB::table('project_batch_receipts')->where('batch_id', $batch->id);
    }

    private function receiptLines(stdClass $receipt): Collection
    {
        return DB::table('project_batch_receipt_lines')->where('receipt_id', $receipt->id)->get()->keyBy('delivery_id');
    }

    private static function photos(stdClass $receipt): Builder
    {
        return DB::table('project_batch_receipt_photos')->where('receipt_id', $receipt->id);
    }

    private function sameQuantities(array $existing, array $submitted): bool
    {
        return count($existing) === count($submitted) && array_all($existing, fn ($quantity, $id) => array_key_exists($id, $submitted) && $this->decimal($quantity)->isEqualTo($submitted[$id]));
    }

    private function decimal(string|float|int $quantity): BigDecimal
    {
        return BigDecimal::of($quantity)->toScale(2, RoundingMode::HalfUp);
    }

    private function require(bool $condition, string $field, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }
}
