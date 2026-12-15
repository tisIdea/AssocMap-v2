@extends('layouts.admin')

@section('title', 'Add barangay')

@section('content')
    @php
        $back = $selectedMunicipality ? route('admin.areas.show', $selectedMunicipality) : route('admin.areas.index');
        $selectedMunicipalityId = old('municipality_id', $selectedMunicipality?->id);
    @endphp
    <x-admin.page-header title="Add barangay" :back="$back" :back-label="$selectedMunicipality ? 'Back to '.$selectedMunicipality->name : 'Back to Area Management'" />

    @if ($municipalities->isEmpty())
        <section class="workspace-card admin-record-panel">
            <p>There are no Cebu municipalities available for barangay registration.</p>
        </section>
    @else
        <form method="POST" action="{{ route('admin.areas.barangays.store') }}" class="workspace-card admin-record-panel">
            @csrf
            @if ($errors->any())
                <p role="alert" class="admin-form-alert">Review the highlighted fields.</p>
            @endif

            <div class="admin-form-grid">
                <x-admin.project-field name="municipality_id" label="Municipality" type="select" required>
                    <option value="">Select a municipality</option>
                    @foreach ($municipalities as $municipality)
                        <option value="{{ $municipality->id }}" @selected(is_scalar($selectedMunicipalityId) && (string) $selectedMunicipalityId === (string) $municipality->id)>{{ $municipality->name }}</option>
                    @endforeach
                </x-admin.project-field>
                <x-admin.project-field name="name" label="Official barangay name" maxlength="255" required />
                <x-admin.project-field name="psgc_code" label="PSGC code" help="Enter all 10 digits, including any leading zeros."
                    inputmode="numeric" pattern="[0-9]{10}" maxlength="10" required />
            </div>
            <div class="admin-record-actions admin-record-panel-actions">
                <button type="submit" class="workspace-button">Add barangay</button>
                <a href="{{ $back }}">Cancel</a>
            </div>
        </form>
    @endif
@endsection
