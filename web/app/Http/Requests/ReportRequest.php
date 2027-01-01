<?php

namespace App\Http\Requests;

use App\Models\AccountRole;
use App\Models\AccountStatus;
use App\Models\ProjectStatus;
use App\Services\AssociationAccountAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user('web');
        if (! $actor?->exists || $actor->status !== AccountStatus::Active || $this->session()->get('development_preview')) {
            return false;
        }

        return match ($actor->recognizedRole()) {
            AccountRole::Admin,AccountRole::FieldOfficer => true,
            AccountRole::AssociationMember => ! $this->routeIs('*.reports.export') && app(AssociationAccountAccess::class)->memberships($actor)->exists(),
            default => false,
        };
    }

    public function rules(): array
    {
        return [
            'role' => ['prohibited'],
            'q' => ['exclude_unless:tab,timeline', 'nullable', 'string', 'max:100'],
            'report' => ['sometimes', 'string', Rule::in(array_keys(config('reports.types')))],
            'tab' => ['sometimes', 'string', 'in:overview,reports,diagnostics,actions,timeline'],
            'period' => ['sometimes', 'string', 'in:monthly,quarterly,yearly'],
            'association' => ['nullable', 'uuid'], 'project' => ['nullable', 'uuid'],
            'municipality' => ['nullable', 'integer', 'min:1'], 'commodity' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::enum(ProjectStatus::class)],
            'from' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:0001-01-01', 'before_or_equal:9999-12-30'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:0001-01-01', 'before_or_equal:9999-12-30', ...($this->filled('from') ? ['after_or_equal:from'] : [])],
            'page' => ['sometimes', 'integer', 'min:1', 'max:5000'],
        ];
    }
}
