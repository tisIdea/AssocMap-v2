<nav class="admin-record-tabs field-association-tabs" role="tablist" aria-label="Assigned associations">
    <a href="{{ route('field-officer.associations.index') }}" role="tab" aria-selected="{{ ! isset($selectedAssociation) ? 'true' : 'false' }}"
        @if (! isset($selectedAssociation)) id="field-association-current-tab" aria-controls="field-association-panel" aria-current="page" @endif>All Associations</a>
    @foreach ($assignedAssociations as $assigned)
        @php($selected = ($selectedAssociation ?? null) === $assigned->id)
        <a href="{{ route('field-officer.associations.show', $assigned) }}" role="tab" aria-selected="{{ $selected ? 'true' : 'false' }}"
            @if ($selected) id="field-association-current-tab" aria-controls="field-association-panel" aria-current="page" @endif>{{ $assigned->name }}</a>
    @endforeach
</nav>
