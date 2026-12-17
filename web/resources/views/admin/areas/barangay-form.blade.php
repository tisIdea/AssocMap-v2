@php
    $selectedMunicipalityId = old('municipality_id', $selectedMunicipality?->id);
@endphp

@if ($municipalities->isEmpty())
    <p class="admin-record-empty">There are no Cebu municipalities available for barangay registration.</p>
@else
    <form method="POST" action="{{ route('admin.areas.barangays.store') }}" class="admin-area-entry">
        @csrf
        @if ($errors->hasAny(['municipality_id', 'name', 'psgc_code']))
            <p role="alert" class="admin-form-alert">Review the highlighted fields.</p>
        @endif

        <x-admin.project-field name="municipality_id" label="Municipality" type="select" required>
            <option value="">Select a municipality</option>
            @foreach ($municipalities as $option)
                <option value="{{ $option->id }}" @selected(is_scalar($selectedMunicipalityId) && (string) $selectedMunicipalityId === (string) $option->id)>{{ $option->name }}</option>
            @endforeach
        </x-admin.project-field>
        <div class="admin-form-grid">
            <x-admin.project-field name="name" label="Official barangay name" maxlength="255" placeholder="e.g., Salagmaya" required />
            <x-admin.project-field name="psgc_code" label="PSGC code" help="Enter all 10 digits, including any leading zeros."
                inputmode="numeric" pattern="[0-9]{10}" maxlength="10" placeholder="e.g., 0722020008" required />
        </div>
        <div class="admin-record-actions admin-record-panel-actions">
            @if ($dialog ?? false)
                <button class="workspace-button workspace-button-secondary" type="button" data-area-dialog-cancel>Cancel</button>
            @elseif (isset($back))
                <a class="workspace-button workspace-button-secondary" href="{{ $back }}">Cancel</a>
            @endif
            <button type="submit" class="workspace-button">Save Barangay</button>
        </div>
    </form>
@endif
