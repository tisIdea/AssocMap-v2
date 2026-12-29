@extends('layouts.workspace', [
    'workspaceNavigation' => config('workspaces.admin'),
    'workspaceNavigationParameters' => ['admin.claims.index' => ['state' => 'needs-review']],
    'workspaceBadgeEndpoint' => route('admin.navigation-badges'),
])

@section('body-class')
    @parent workspace-admin
@endsection
@section('workspace-label', 'Administration')
@section('workspace-role', 'System Administrator')
@section('workspace-home', route('admin'))

@push('styles')
    @vite('resources/css/admin/dashboard.css')
    @vite('resources/css/admin/records.css')
@endpush
