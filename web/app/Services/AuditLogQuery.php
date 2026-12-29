<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class AuditLogQuery
{
    // Prefix keys from independent histories, including the original numeric position key.
    // Only the detail action reads change sets. Never select free-text reasons or contact data.
    public function history(): Builder
    {
        $sources = DB::table('audit_logs')->selectRaw('id::text as id, occurred_at, category, event, outcome, actor_id, actor_name, actor_role, subject_type, subject_id')
            ->unionAll(DB::table('project_audit_logs')->selectRaw("
                'project-'||id, submitted_at,
                case when record_type in ('projects','project_sites','project_units','project_photos','project_inputs','project_status_requests','project_unit_inspections') then 'projects' else 'operations' end,
                action, 'success', actor_id, null, actor_role, record_type, record_id"))
            ->unionAll(DB::table('account_lifecycle_events')->selectRaw("
                'account-'||id,created_at,case when application_id is null then 'accounts_access' else 'associations' end,
                action,case when outcome in ('failed','denied') then outcome else 'success' end, actor_id,null,null,
                case when application_id is not null then 'application' when membership_id is not null then 'membership' else 'user' end,coalesce(application_id,membership_id,user_id)"))
            ->unionAll(DB::table('membership_lifecycle_events')->selectRaw("
                'membership-'||id,submitted_at,'associations','membership_'||action,'success',actor_id,null,null,'membership',membership_id"))
            ->unionAll(DB::table('association_position_audits')->selectRaw("
                'position-'||id,created_at,'associations','position_changed','success',actor_id,null,null,'membership',membership_id"))
            ->unionAll(DB::table('field_officer_transfers')->selectRaw("
                'transfer-'||id,submitted_at,'accounts_access','field_officer_reassigned','success',admin_id,null,null,'association',association_id"))
            ->unionAll(DB::table('project_visits as v')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('project_audit_logs as a')
                ->whereColumn('a.record_id', 'v.id')->where('a.record_type', 'project_visits'))
                ->selectRaw("'visit-'||id,submitted_at,'operations','visit_recorded','success',field_officer_id,null,null,'project_visits',id"));
        foreach (['requested', 'decided', 'reviewed'] as $step) {
            $action = $step === 'decided' ? "'attendance_correction_'||decision" : "'attendance_correction_".$step."'";
            $sources->unionAll(DB::table('attendance_corrections')->whereNotNull($step.'_at')
                ->selectRaw("'".$step."-'||id,".$step."_at,'operations',".$action.",'success',".$step."_by,null,null,'attendance_correction',id"));
        }
        $history = DB::query()->fromSub($sources, 'activity')->leftJoin('users as u', 'activity.actor_id', '=', 'u.id')
            ->selectRaw("activity.id, occurred_at, category, event, outcome, actor_id, coalesce(actor_name,nullif(trim(concat_ws(' ',u.first_name,u.last_name)),'')) as actor_name,
                actor_role,subject_type,subject_id,initcap(replace(replace(replace(event,'.',' '),'_',' '),'-',' ')) as action");

        return DB::query()->fromSub($history, 'history');
    }

    public function filtered(array $filters): Builder
    {
        $query = $this->history();
        foreach (['category', 'outcome', 'event', 'actor_id'] as $key) {
            if (isset($filters[$key])) {
                $query->where($key, $filters[$key]);
            }
        }
        if (isset($filters['q'])) {
            $pattern = '%'.addcslashes($filters['q'], '\\%_').'%';
            $query->where(fn ($q) => $q->where('actor_name', 'ilike', $pattern)->orWhere('action', 'ilike', $pattern)->orWhere('event', 'ilike', $pattern));
        }
        foreach (['from', 'to'] as $key) {
            if (isset($filters[$key])) {
                $day = Carbon::parse($filters[$key], 'Asia/Manila')->startOfDay();
                $query->where('occurred_at', $key === 'from' ? '>=' : '<', ($key === 'from' ? $day : $day->addDay())->toIso8601String());
            }
        }
        if (isset($filters['anchor_at'])) {
            $query->where('occurred_at', '<=', $filters['anchor_at'].'+00:00');
        }

        return $query->orderByDesc('occurred_at')->orderByDesc('id');
    }

    public function detail(string $key): object
    {
        $entry = $this->history()->where('id', $key)->first();
        abort_unless($entry, 404);
        $id = Str::isUuid($key) ? $key : Str::after($key, '-');
        $values = match (Str::before($key, '-')) {
            'project' => DB::table('project_audit_logs')->where('id', $id)->first(['old_values', 'new_values', 'effective_on']),
            'transfer' => DB::table('field_officer_transfers')->where('id', $id)->selectRaw("json_build_object('field_officer_id',outgoing_officer_id) old_values,json_build_object('field_officer_id',incoming_officer_id) new_values")->first(),
            'position' => DB::table('association_position_audits')->where('id', $id)->selectRaw("json_build_object('position',previous_position) old_values,json_build_object('position',position) new_values")->first(),
            'decided' => DB::table('attendance_corrections')->where('id', $id)->where('decision', 'approved')->selectRaw("json_build_object('present',previous_present) old_values,json_build_object('present',proposed_present) new_values")->first(),
            default => Str::isUuid($key) ? DB::table('audit_logs')->where('id', $id)->first(['old_values', 'new_values']) : null,
        };
        foreach (['old_values', 'new_values'] as $side) {
            $valuesForSide = json_decode($values?->$side ?? '{}', true);
            $entry->$side = match (true) {
                Str::isUuid($key) => AuditRecorder::safeValues((array) $valuesForSide),
                Str::startsWith($key, 'project-') => $this->projectChanges((array) $valuesForSide),
                default => $valuesForSide,
            };
        }
        $entry->effective_on = $values->effective_on ?? null;
        $entry->occurred_at = Carbon::parse($entry->occurred_at)->toIso8601String();

        return $entry;
    }

    private function projectChanges(array $values): array
    {
        $safe = [];
        foreach (['published', 'voided', 'cleared', 'bfar_confirmed', 'conditions_reviewed', 'needs_reassessment', 'registered_existing', 'material_edit'] as $key) {
            if (is_bool($values[$key] ?? null)) {
                $safe[$key] = $values[$key];
            }
        }
        foreach (['status', 'cycle_status', 'decision', 'acceptance_method', 'covered_role', 'implementation_status', 'effective_capacity', 'severity', 'loss_state', 'weight_basis', 'excess_status', 'kind', 'unit_type', 'dimension_kind', 'funding_source', 'role'] as $key) {
            if (is_string($values[$key] ?? null) && preg_match('/\A[a-zA-Z _-]{1,45}\z/', $values[$key])) {
                $safe[$key] = $values[$key];
            }
        }
        foreach (['quantity', 'quantity_sold', 'quantity_used', 'unit_price', 'gross_revenue', 'amount', 'approved_quantity', 'stocked_count', 'target_units', 'cycle_number', 'length_m', 'depth_m', 'width_m', 'area_m2', 'diameter_m', 'line_count', 'line_length_m', 'total_length_m', 'excess_quantity', 'expected_kg', 'yield_kg', 'program_year', 'expected_kg_each', 'adjusted_expected_kg_each', 'adjusted_survival_fraction', 'adjusted_culture_duration_days', 'survival_fraction', 'culture_duration_days', 'entry_version'] as $key) {
            if (is_numeric($values[$key] ?? null)) {
                $safe[$key] = (string) $values[$key];
            }
        }
        foreach (['published_at', 'archived_at', 'voided_at', 'inspected_on', 'scheduled_on', 'harvest_date', 'received_on', 'started_on', 'resolved_on', 'end_date', 'sale_date', 'incurred_on'] as $key) {
            if (array_key_exists($key, $values) && ($values[$key] === null || (is_string($values[$key]) && preg_match('/^\d{4}-\d\d-\d\d[0-9T:Z .+-]*$/D', $values[$key])))) {
                $safe[$key] = $values[$key];
            }
        }
        if (is_string($values['scheduled_time'] ?? null) && preg_match('/\A\d\d:\d\d(:\d\d)?\z/', $values['scheduled_time'])) {
            $safe['scheduled_time'] = $values['scheduled_time'];
        }

        return $safe;
    }
}
