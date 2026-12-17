@extends('layouts.admin')

@section('title', 'Add barangay')

@section('content')
    @php
        $back = $selectedMunicipality ? route('admin.areas.show', $selectedMunicipality) : route('admin.areas.index');
    @endphp
    <x-admin.page-header title="Add barangay" :back="$back" :back-label="$selectedMunicipality ? 'Back to '.$selectedMunicipality->name : 'Back to Area Management'" />

    <section class="workspace-card admin-record-panel">
        @include('admin.areas.barangay-form')
    </section>
@endsection
