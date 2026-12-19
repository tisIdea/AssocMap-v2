@extends('layouts.workspace', [
    'workspaceNavigation' => config('workspaces.admin'),
    'workspaceNavigationParameters' => ['admin.claims.index' => ['state' => 'needs-review']],
    'workspaceBadgeEndpoint' => route('admin.navigation-badges'),
])

@section('body-class', 'workspace-page workspace-admin workspace-compact')
@section('workspace-label', 'Administration')
@section('workspace-role', 'System Administrator')
@section('workspace-home', route('admin'))

@section('workspace-mobile-brand')
    <a class="workspace-mobile-brand" href="{{ route('admin') }}">AssocMap<small>@yield('admin-mobile-context', 'Administration')</small></a>
@endsection

@push('styles')
    @vite('resources/css/admin/dashboard.css')
    @vite('resources/css/admin/records.css')
@endpush
