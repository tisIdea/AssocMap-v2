<?php

namespace App\Services;

use App\Models\Project;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProjectSiteReadiness
{
    public static function sites(Project $project): Builder
    {
        return DB::table('project_sites')->where('project_id', $project->id)->whereNull('archived_at');
    }

    public static function requireReady(Project $project, ?string $site): void
    {
        if (! self::isReady($project, $site)) {
            throw ValidationException::withMessages(['site_id' => 'Choose a Ready site on this project for live inputs.']);
        }
    }

    public static function isReady(Project $project, ?string $site): bool
    {
        return $site !== null && self::sites($project)->where('readiness', 'ready')->where('id', $site)->lockForUpdate()->first() !== null;
    }
}
