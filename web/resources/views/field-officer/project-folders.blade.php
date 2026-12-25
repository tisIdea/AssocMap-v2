<nav class="admin-record-tabs field-association-tabs" role="tablist" aria-label="Assigned associations">
    <a href="{{ route($indexRoute, \Illuminate\Support\Arr::except($selectedFilters, 'association_id')) }}"
        role="tab" aria-selected="{{ $associationFilter ? 'false' : 'true' }}"
        @if (! $associationFilter) id="project-current-tab" aria-controls="project-folder-panel" aria-current="page" @endif>All Associations</a>
    @foreach ($associations as $association)
        @php($selected = $associationFilter?->is($association))
        <a href="{{ route($indexRoute, array_merge($selectedFilters, ['association_id' => $association->id])) }}"
            role="tab" aria-selected="{{ $selected ? 'true' : 'false' }}"
            @if ($selected) id="project-current-tab" aria-controls="project-folder-panel" aria-current="page" @endif>{{ $association->name }}</a>
    @endforeach
</nav>
