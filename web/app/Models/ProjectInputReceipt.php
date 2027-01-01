<?php

namespace App\Models;

use App\Policies\ProjectRecordPolicy;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[UsePolicy(ProjectRecordPolicy::class)]
class ProjectInputReceipt extends Model
{
    use HasUuids, ScopesProjectRecords;

    public $timestamps = false;

    protected $fillable = ['received_on', 'quantity', 'receiver_name'];

    public function scopeEffective(Builder $query): void
    {
        $query->where('project_input_receipts.quantity', '>', 0)->whereDoesntHave('replacement')->whereHas('input', fn (Builder $input) => $input->whereNull('voided_at'));
    }

    public function reportedQuantity(): string
    {
        return match ($this->excess_status) {
            ReceiptExcessStatus::Pending, ReceiptExcessStatus::Returned, ReceiptExcessStatus::Withdrawn => (string) BigDecimal::of($this->quantity)->plus($this->excess_quantity),
            default => $this->quantity,
        };
    }

    protected function casts(): array
    {
        return [
            'covered_role' => AssociationPosition::class,
            'submitted_at' => 'datetime',
            'received_on' => 'date',
            'quantity' => 'decimal:3',
            'excess_quantity' => 'decimal:3',
            'excess_status' => ReceiptExcessStatus::class,
        ];
    }

    public function input(): BelongsTo
    {
        return $this->belongsTo(ProjectInput::class, 'input_id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function replacedReceipt(): BelongsTo
    {
        return $this->belongsTo(ProjectInputReceipt::class, 'replaces_receipt_id');
    }

    public function replacement(): HasOne
    {
        return $this->hasOne(ProjectInputReceipt::class, 'replaces_receipt_id');
    }

    public function issues(): HasMany
    {
        return $this->hasMany(ProjectIssue::class, 'receipt_id');
    }

    protected static function projectRecordVisibility(): ProjectRecordVisibility
    {
        return new ProjectRecordVisibility('input.project', AssociationPosition::Secretary, adminOnly: false, staffOnly: false);
    }
}
