<div class="grid justify-items-start gap-3">
    <p class="admin-record-note">No sites yet. Add the first site on the project map to begin readiness checks.</p>
    <a class="workspace-button" href="{{ route('project-map.index', ['mode' => 'add', 'project' => $project]) }}#location-details">
        <x-workspace-icon name="plus" /> Add Project Site
    </a>
</div>
