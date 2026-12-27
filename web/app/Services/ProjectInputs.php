<?php

namespace App\Services;

use App\Models\Project;
use App\Models\ProjectInputReceipt;
use Brick\Math\BigDecimal;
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

    public static function receiptEvents(): Builder
    {
        return ProjectInputReceipt::query()->effective()->toBase()
            ->join('project_inputs as input', 'input.id', '=', 'project_input_receipts.input_id')
            ->select('project_input_receipts.id', 'input.project_id', 'project_input_receipts.received_on',
                'project_input_receipts.quantity', 'input.item', 'input.unit');
    }

    public function inputId(Project $project, string $activity): string
    {
        return self::receiptEvents()->where('input.project_id', $project->id)
            ->where('project_input_receipts.id', $activity)->select('input.id')->value('input.id') ?? $activity;
    }

    public function records(Project $project): Builder
    {
        $receipts = ProjectInputReceipt::query()->effective()->toBase()
            ->whereColumn('project_input_receipts.input_id', 'project_inputs.id');

        return DB::table('project_inputs')->where('project_id', $project->id)->whereNull('voided_at')
            ->select('id', 'item', 'unit', 'approved_quantity')
            ->selectSub((clone $receipts)->selectRaw('sum(quantity)'), 'received_quantity')
            ->selectSub($receipts->where('quantity', '>', 0)->selectRaw('max(received_on)'), 'last_receipt_on');
    }

    public function progress(stdClass $input): stdClass
    {
        $received = BigDecimal::of($input->received_quantity ?? 0)->toScale(3);
        $approved = $input->approved_quantity === null ? null : BigDecimal::of($input->approved_quantity);
        $input->planned = $approved === null ? null : (string) $approved;
        $input->received = (string) $received;
        $input->remaining = $approved === null ? null : (string) BigDecimal::max('0.000', $approved->minus($received));
        $input->progress = match (true) {
            $received->isZero() => 'Not received',
            $approved === null => 'Received',
            $received->isLessThan($approved) => 'Partially received',
            $received->isGreaterThan($approved) => 'Excess received',
            default => 'Fully received',
        };

        foreach (['site_name', 'scheduled_on', 'deferred_reason', 'input_batch_id', 'stock_type', 'location', 'site_id'] as $field) {
            $input->{$field} = null;
        }
        $input->batch_count = $input->pending_submission_count = 0;
        $input->status = $received->isPositive() ? 'completed' : 'recorded';
        $input->is_input_plan = true;
        $input->from_approval = $approved !== null;
        $input->quantity = $input->planned;

        return $input;
    }

    public function receipts(Project $project, stdClass $input, bool $staff): Collection
    {
        $fields = ['project_input_receipts.id', 'received_on as delivered_on', 'project_input_receipts.quantity as quantity_display', 'input.unit'];
        if ($staff) {
            $fields[] = 'receiver_name';
        }

        return self::receiptEvents()->where('input.project_id', $project->id)->where('input.id', $input->id)
            ->select($fields)->orderByDesc('received_on')->orderByDesc('project_input_receipts.id')->get()
            ->each(function (stdClass $receipt): void {
                $receipt->cycle_id = null;
                $receipt->photos = collect();
            });
    }
}
