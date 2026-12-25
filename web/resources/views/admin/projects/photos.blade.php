@extends('layouts.admin')
@section('title', 'Project photos')
@push('scripts')
    @vite('resources/js/gis-workspace.js')
@endpush
@section('content')
    <x-admin.page-header title="Project photos" :back="route('admin.projects.show', $project)" back-label="Back to project" />
    <x-admin.feedback heading="The photo could not be saved." />
    <section class="workspace-card admin-record-panel">
        <h2 class="text-lg font-semibold">{{ $project->project_name }}</h2>
        @include('gis.photos', ['projectId' => $project->id, 'managePhotos' => $project->acceptsMonitoring()])
    </section>
@endsection
