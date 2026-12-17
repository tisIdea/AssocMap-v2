<?php

namespace App\Services;

use App\Models\Project;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

class ProjectInputs
{
    public static function confirmed(Builder $query, string $table = 'project_deliveries'): Builder
    {
        return $query->where($table.'.status', 'completed')->where($table.'.is_input_plan', false);
    }

    public static function canReceive(stdClass $plan): bool
    {
        return $plan->input_batch_id === null && $plan->status === 'scheduled' && $plan->scheduled_on !== null && $plan->deferred_reason === null
            && ($plan->stock_type === null || $plan->site_id !== null);
    }

    public function records(Project $project): Builder
    {
        $receipts = self::confirmed(DB::table('project_deliveries as receipt'), 'receipt')
            ->whereColumn('receipt.project_id', 'project_deliveries.project_id')
            ->whereColumn('receipt.planned_delivery_id', 'project_deliveries.id');

        return DB::table('project_deliveries')->where('project_id', $project->id)->whereNull('planned_delivery_id')
            ->select('project_deliveries.*')
            ->selectSub(DB::table('project_deliveries as allocation')->whereColumn('allocation.approval_input_id', 'project_deliveries.id')
                ->selectRaw('count(*)'), 'batch_count')
            ->selectSub(DB::table('project_sites')->select('name')->whereColumn('id', 'project_deliveries.site_id'), 'site_name')
            ->selectSub(DB::table('project_receipt_submissions')->selectRaw('count(*)')->whereNull('confirmed_delivery_id')
                ->whereColumn('project_id', 'project_deliveries.project_id')
                ->whereColumn('planned_delivery_id', 'project_deliveries.id'), 'pending_submission_count')
            ->selectSub((clone $receipts)->selectRaw('sum(receipt.quantity)'), 'received_quantity')
            ->selectSub($receipts->selectRaw('max(receipt.delivered_on)'), 'last_receipt_on');
    }

    public function progress(stdClass $input): stdClass
    {
        $legacyReceipt = $input->status === 'completed' && ! $input->is_input_plan;
        $input->planned = $legacyReceipt ? null : (string) $this->decimal($input->quantity);
        $received = $this->decimal($legacyReceipt ? $input->quantity : $input->received_quantity);
        $input->received = (string) $received;
        $input->remaining = $legacyReceipt ? null : (string) $this->decimal($input->quantity)->minus($received);
        $input->progress = match (true) {
            $input->status === 'completed' => 'Received',
            $input->status === 'cancelled' => 'Cancelled',
            $input->deferred_reason !== null => 'Deferred',
            $input->scheduled_on === null => 'Unscheduled',
            $input->stock_type !== null && $input->site_id === null => 'Receiving site required',
            $received->isPositive() => 'Partially received',
            $input->scheduled_on < now('Asia/Manila')->toDateString() => 'Awaiting receipt',
            default => 'Scheduled',
        };

        return $input;
    }

    public function receipts(Project $project, stdClass $input, bool $withPhotos): Collection
    {
        $rows = self::confirmed(DB::table('project_deliveries'))->where('project_id', $project->id)
            ->where(fn (Builder $query) => $query->where('planned_delivery_id', $input->id)->orWhere('id', $input->id))
            ->select('project_deliveries.*')
            ->selectSub(DB::table('project_receipt_submissions')->select('receiver_name')
                ->whereColumn('confirmed_delivery_id', 'project_deliveries.id'), 'receiver_name')
            ->orderByDesc('delivered_on')->orderByDesc('id')->get();
        $photos = $withPhotos ? DB::table('project_delivery_photos')->whereIn('delivery_id', $rows->pluck('id'))
            ->orderBy('position')->get(['id', 'delivery_id', 'position'])->groupBy('delivery_id') : collect();

        return $rows->each(function (stdClass $receipt) use ($photos): void {
            $receipt->quantity_display = (string) $this->decimal($receipt->quantity);
            $receipt->photos = $photos->get($receipt->id, collect());
        });
    }

    private function decimal(string|float|int|null $quantity): BigDecimal
    {
        return BigDecimal::of($quantity ?? 0)->toScale(2, RoundingMode::HalfUp);
    }
}
