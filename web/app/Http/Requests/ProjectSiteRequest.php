<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ProjectSiteRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user('web');
        $site = $this->route('site');
        abort_if($site !== null && ($site->archived_at !== null || $actor->cannot('view', $site)), 404);

        return $actor->can(match ($this->route()->getActionMethod()) {
            'setPublication' => in_array($this->input('published'), [false, 0, '0'], true) ? 'withdrawSite' : 'publishSite',
            'startInstallation', 'completeInstallation' => 'recordInstallation',
            'createUnit', 'inspectUnit', 'retireUnit' => 'inspectUnit',
            default => 'manageSite',
        }, $this->route('project'));
    }

    public function rules(): array
    {
        $date = ['date_format:Y-m-d', 'after_or_equal:0001-01-01', 'before_or_equal:'.now('Asia/Manila')->toDateString()];
        $text = ['required', 'string', 'not_regex:/\x00/'];
        $reason = ['nullable', 'string', 'max:2000', 'not_regex:/\x00/'];
        $inspection = ['inspected_on' => ['required', ...$date], 'findings' => [...$text, 'max:2000']];
        $operation = ['operation_key' => ['required', 'uuid']];

        return match ($this->route()->getActionMethod()) {
            'store' => [
                'name' => [...$text, 'max:150'],
                'barangay_id' => ['required', 'integer', 'min:1'],
                'longitude' => ['required', 'numeric', 'between:123.30,124.67'],
                'latitude' => ['required', 'numeric', 'between:9.41,11.35'],
            ] + $operation,
            'setPublication' => [
                'published' => ['required', 'boolean'],
                'checked_on' => [$this->boolean('published') ? 'required' : 'nullable', ...$date],
            ],
            'startInstallation', 'completeInstallation' => [
                'event_on' => ['required', ...$date],
                'fallback_reason' => $reason,
                'fo_unavailable_reason' => $reason,
            ],
            'flagDamage' => [
                'issue_id' => ['required', 'uuid'],
                'incident_on' => ['required', ...$date],
                'findings' => [...$text, 'max:2000'],
            ],
            'clearDamage' => $inspection + [
                'damage_id' => ['required', 'uuid'],
                'satisfactory' => ['required', 'accepted'],
            ],
            'createUnit' => [
                'label' => [...$text, 'max:100'],
                'unit_type' => [...$text, 'max:50'],
            ],
            'inspectUnit' => $inspection + $operation,
            'retireUnit' => $inspection,
        };
    }
}
