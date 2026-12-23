<?php

namespace App\Services\Project;

use App\Models\AccountRole;
use App\Models\Association;
use App\Models\Commodity;
use App\Models\Project;
use App\Models\ProjectFundingSource;
use App\Models\ProjectInput;
use App\Models\User;
use App\Support\ProjectSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Schema;

class ProjectDirectory
{
    public function data(User $actor, array $filters): array
    {
        $associations = Association::query()->visibleTo($actor)
            ->with('barangay.municipality')->orderBy('name')->orderBy('id')->get();
        $selected = $filters['association_id'] ?? null;
        $associationFilter = $selected === null ? null : $associations->find($selected);
        abort_if($selected !== null && $associationFilter === null, 404);

        $data = [
            'associations' => $associations,
            'associationFilter' => $associationFilter,
            'municipalities' => $associations->map(fn (Association $association) => $association->barangay?->municipality)
                ->filter()->unique('id')->sortBy('name'),
            'commodities' => collect(),
            'years' => collect(),
            'stats' => collect(),
            'search' => trim($filters['q'] ?? ''),
            'filters' => $filters,
            'projects' => new LengthAwarePaginator([], 0, 15),
        ];
        if (! ProjectSchema::available()) {
            return $data;
        }

        $scope = Project::query()->visibleTo($actor);
        $data['commodities'] = Commodity::query()
            ->whereIn('id', (clone $scope)->select('commodity_id'))->orderBy('name')->get(['id', 'name']);

        if ($actor->recognizedRole() === AccountRole::FieldOfficer) {
            $data['stats'] = (clone $scope)->groupBy('implementation_status')
                ->selectRaw('implementation_status, count(*) as total')->pluck('total', 'implementation_status');
        }

        $query = $scope->with(['association.barangay.municipality', 'association.currentFieldAssignment.officer:id,first_name,last_name', 'commodity:id,name']);
        if (Schema::hasTable('project_inputs')) {
            $years = ProjectInput::query()->whereNull('voided_at')->where('funding_source', ProjectFundingSource::Saad)
                ->whereNotNull('program_year');
            $data['years'] = (clone $years)->whereIn('project_id', Project::query()->visibleTo($actor)->select('id'))
                ->distinct()->orderByDesc('program_year')->pluck('program_year');
            $query->addSelect(['program_year' => (clone $years)->whereColumn('project_id', 'projects.id')
                ->when(isset($filters['program_year']), fn (Builder $inputs) => $inputs->where('program_year', $filters['program_year']))
                ->selectRaw('max(program_year)')]);
            $query->when(isset($filters['program_year']), fn (Builder $projects) => $projects
                ->whereIn('id', $years->where('program_year', $filters['program_year'])->select('project_id')));
        }

        $search = $data['search'];
        $data['projects'] = $query
            ->when($associationFilter, fn (Builder $projects) => $projects->where('association_id', $associationFilter->id))
            ->when(isset($filters['commodity_id']), fn (Builder $projects) => $projects->where('commodity_id', $filters['commodity_id']))
            ->when(isset($filters['municipality_id']), fn (Builder $projects) => $projects->whereHas('association.barangay',
                fn (Builder $barangays) => $barangays->where('municipality_id', $filters['municipality_id'])))
            ->when(isset($filters['status']), fn (Builder $projects) => $projects->where('implementation_status', $filters['status']))
            ->when(($filters['attention'] ?? null) === 'active', fn (Builder $projects) => $projects->activeForMonitoring())
            ->when(($filters['attention'] ?? null) === 'open-issues', fn (Builder $projects) => $projects->withOpenIssues())
            ->when($search !== '', fn (Builder $projects) => $projects->where(fn (Builder $matches) => $matches
                ->whereLike('project_code', "%{$search}%")->orWhereLike('project_name', "%{$search}%")
                ->orWhereHas('commodity', fn (Builder $commodities) => $commodities->whereLike('name', "%{$search}%"))
                ->orWhereHas('association', fn (Builder $associations) => $associations->whereLike('name', "%{$search}%")
                    ->orWhereHas('barangay', fn (Builder $barangays) => $barangays->whereLike('name', "%{$search}%")
                        ->orWhereHas('municipality', fn (Builder $municipalities) => $municipalities->whereLike('name', "%{$search}%"))))))
            ->orderByDesc('updated_at')->orderBy('id')->paginate(15)->appends($filters);

        return $data;
    }
}
