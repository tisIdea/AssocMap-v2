<?php

namespace App\Services;

use Brick\Math\BigDecimal;
use Illuminate\Support\Arr;
use stdClass;

final readonly class ProjectScheduleChange
{
    public function __construct(
        public ProjectActivityType $type,
        public array $data,
        public ?string $id = null,
    ) {}

    public function status(): string
    {
        return $this->data['status'] ?? 'completed';
    }

    public function completionDate(): ?string
    {
        return $this->data[$this->type->completionDateColumn()] ?? null;
    }

    public function preservesCompletion(stdClass $previous): bool
    {
        $dateColumn = $this->type->completionDateColumn();
        $keepsDateAndStatus = $previous->status === $this->status() && $previous->{$dateColumn} === $this->completionDate();

        return $keepsDateAndStatus && $this->keepsStockingType($previous);
    }

    private function keepsStockingType(stdClass $previous): bool
    {
        if ($this->type !== ProjectActivityType::Delivery || $previous->stock_type === null) {
            return true;
        }

        return ! array_key_exists('stock_type', $this->data)
            || StockingMaterial::formValue($previous->stock_type) === $this->data['stock_type'];
    }

    public function matchesDeliveryRetry(stdClass $receipt): bool
    {
        if ($receipt->planned_delivery_id !== null || $receipt->status !== $this->status()) {
            return false;
        }

        $fields = ['item', 'unit', 'delivered_on', 'scheduled_on', 'location'];
        $keepsDetails = array_all($fields, fn ($field) => $receipt->{$field} === ($this->data[$field] ?? null));
        $required = (bool) ($this->data['is_required'] ?? true);
        $stockType = $this->data['stock_type'] ?? null;

        return $keepsDetails
            && (string) $receipt->site_id === (string) ($this->data['site_id'] ?? null)
            && (bool) $receipt->is_required === $required
            && StockingMaterial::formValue($receipt->stock_type) === $stockType
            && BigDecimal::of($receipt->quantity)->isEqualTo($this->data['quantity']);
    }

    public function values(?stdClass $previous): array
    {
        $values = Arr::except($this->data, ['receipt_key', 'cycle_selection', 'input_plan'])
            + ['is_required' => $previous?->is_required ?? true];
        $values['status'] = $this->status();
        $values[$this->type->completionDateColumn()] = $this->completionDate();
        if ($this->type === ProjectActivityType::Delivery && isset($this->data['input_plan'])) {
            $values['is_input_plan'] = (bool) $this->data['input_plan'] || ($previous?->is_input_plan ?? false);
        }
        if ($this->type === ProjectActivityType::Delivery && $this->status() === 'cancelled') {
            $values['deferred_reason'] = null;
        }
        if ($this->status() === 'completed' && $previous?->scheduled_on !== null) {
            $values['scheduled_on'] = $previous->scheduled_on;
        }
        if (isset($values['stock_type'])) {
            $values['stock_type'] = StockingMaterial::from($values['stock_type'])->storageValue();
        }

        return $values;
    }
}
