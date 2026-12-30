<?php

namespace App\Http\Requests;

use App\Models\Project;
use App\Models\ProjectStatus;
use App\Services\Project\ProjectSiteStatusDirectory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProjectSiteStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $allowed = $this->user('web')->can('viewSiteStatus', Project::class);
        abort_if(! $allowed && $this->route('site') !== null, 404);

        return $allowed;
    }

    public function rules(): array
    {
        // Old location bookmarks may contain map search and page parameters.
        if ($this->route('site') !== null) {
            return [];
        }

        return [
            'view' => ['sometimes', 'string', Rule::in(['map', 'table'])],
            'q' => ['nullable', 'string', 'max:100'],
            'association_id' => ['nullable', 'uuid'],
            'municipality_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', 'string', Rule::in([...ProjectStatus::cases(), 'In Preparation'])],
            'condition' => ['nullable', 'string', Rule::in(['Ready', 'Not Ready', 'Damaged'])],
            'installation' => ['nullable', 'string', Rule::in(['Not Started', 'In Progress', 'Completed'])],
            'flag' => ['nullable', 'string', Rule::in(ProjectSiteStatusDirectory::FLAGS)],
            'page' => ['sometimes', 'integer', 'min:1', 'max:2147483647'],
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->directoryUrl();
    }

    public function directoryUrl(): string
    {
        return route($this->routeIs('admin.*') ? 'admin.workspace.monitoring' : 'field-officer.project-status.index');
    }
}
