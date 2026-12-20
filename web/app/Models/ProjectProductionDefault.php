<?php

namespace App\Models;

use App\Policies\ProjectCatalogPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[UsePolicy(ProjectCatalogPolicy::class)]
class ProjectProductionDefault extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = ['production_system', 'survival_fraction', 'expected_kg_each', 'culture_duration_days'];

    protected function casts(): array
    {
        return [
            'survival_fraction' => 'decimal:6',
            'expected_kg_each' => 'decimal:6',
            'culture_duration_days' => 'integer',
        ];
    }

    public function commodity(): BelongsTo
    {
        return $this->belongsTo(Commodity::class, 'commodity_id');
    }

    public function scopeVisibleTo(Builder $query, ?User $user): void
    {
        $query->whereHas('commodity', fn (Builder $commodity) => $commodity->visibleTo($user));
    }
}
