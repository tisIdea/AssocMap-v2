<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectPhoto extends Model
{
    use HasUuids;

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function scopePubliclyVisible(Builder $query): void
    {
        $query->whereNotNull('published_at')->whereHas('project', function (Builder $project): void {
            $project->whereNull('archived_at')->whereHas('association', function (Builder $association): void {
                $association->whereNull('archived_at')->whereHas('barangay.municipality', fn (Builder $municipality) => $municipality->where('is_active', true));
            });
        });
    }
}
