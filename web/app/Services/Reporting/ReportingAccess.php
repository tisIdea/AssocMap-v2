<?php

namespace App\Services\Reporting;

use App\Models\AccountRole;
use App\Models\AssociationPosition;
use App\Models\Project;
use App\Models\User;
use App\Services\AssociationAccountAccess;

final class ReportingAccess
{
    public function scope(User $actor, array $filters): array
    {
        $staff = in_array($actor->recognizedRole(), [AccountRole::Admin, AccountRole::FieldOfficer], true);
        $duties = app(AssociationAccountAccess::class);
        $canFinance = $staff || $duties->projectDutyMemberships($actor, AssociationPosition::Treasurer)->exists();
        $canInventory = $staff || $duties->projectDutyMemberships($actor, AssociationPosition::Secretary)->exists();
        $types = config('reports.types');
        if (! $canFinance) {
            unset($types['sales']);
        }
        if (! $canInventory) {
            unset($types['delivery']);
        }
        abort_unless(isset($types[$filters['report']]), 403);

        $visible = Project::query()->visibleTo($actor)->whereNull('projects.archived_at')
            ->whereNotNull('projects.approval_document_id')
            ->join('associations as a', 'projects.association_id', '=', 'a.id')->whereNull('a.archived_at')
            ->join('barangays as b', 'b.id', '=', 'a.barangay_id')
            ->join('municipalities as m', 'm.id', '=', 'b.municipality_id')
            ->join('commodities as c', 'c.id', '=', 'projects.commodity_id')
            ->selectRaw("projects.id,projects.project_code,projects.project_name,projects.production_system,projects.implementation_status as status,
                a.id as association_id,a.name as association,m.id as municipality_id,m.name as municipality,c.id as commodity_id,c.name as commodity,
                (projects.created_at at time zone 'Asia/Manila')::date as registered,projects.actual_start_date,projects.end_date")
            ->orderBy('projects.project_code')->orderBy('projects.id')->toBase()->get()->keyBy('id');
        $options = [
            'municipality' => $visible->pluck('municipality', 'municipality_id')->sort(),
            'association' => $visible->pluck('association', 'association_id')->sort(),
            'project' => $visible->map(fn ($p) => $p->project_code.' - '.$p->project_name),
            'commodity' => $visible->pluck('commodity', 'commodity_id')->sort(),
        ];
        $projects = $visible;
        foreach ($options as $key => $choices) {
            if (! isset($filters[$key])) {
                continue;
            }
            abort_unless($choices->has($filters[$key]), 404);
            $projects = $projects->where($key === 'project' ? 'id' : $key.'_id', $filters[$key]);
        }
        if (isset($filters['status'])) {
            $projects = $projects->where('status', $filters['status']);
        }
        $scope = match ($actor->recognizedRole()) {
            AccountRole::Admin => 'Cebu program', AccountRole::FieldOfficer => 'Currently assigned associations',
            default => 'Current association',
        };

        return compact('projects', 'options', 'types', 'scope', 'staff', 'canFinance', 'canInventory');
    }
}
