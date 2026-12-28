@extends('layouts.workspace')

@section('workspace-label', 'Administration')
@section('workspace-role', 'System Administrator')
@section('workspace-home', route('admin'))

@push('styles')
    @vite('resources/css/admin/dashboard.css')
    @vite('resources/css/admin/records.css')
@endpush

@section('workspace-navigation')
    <p class="workspace-nav-label">Overview</p>
    <a class="workspace-nav-link" href="{{ route('admin') }}" @if (request()->routeIs('admin')) aria-current="page" @endif>
        <x-workspace-icon name="overview" /> Dashboard
    </a>
    <a class="workspace-nav-link" href="{{ route('admin.areas.index') }}" @if (request()->routeIs('admin.areas.*')) aria-current="page" @endif>
        <x-workspace-icon name="area" /> Areas
    </a>
    <p class="workspace-nav-label">Associations</p>
    <a class="workspace-nav-link" href="{{ route('admin.associations.index') }}" @if (request()->routeIs('admin.associations.*')) aria-current="page" @endif>
        <x-workspace-icon name="association" /> Associations
    </a>
    <a class="workspace-nav-link" href="{{ route('admin.claims.index') }}" @if (request()->routeIs('admin.claims.*')) aria-current="page" @endif>
        <x-workspace-icon name="members" /> Membership claims
    </a>
    <a class="workspace-nav-link" href="{{ route('admin.invitations.index') }}" @if (request()->routeIs('admin.invitations.*')) aria-current="page" @endif>
        <x-workspace-icon name="officer" /> Field Officer invitations
    </a>
    <a class="workspace-nav-link" href="{{ route('admin.audit-logs.index') }}" @if (request()->routeIs('admin.audit-logs.*')) aria-current="page" @endif>
        <x-workspace-icon name="overview" /> Audit Log
    </a>
    <p class="workspace-nav-label">Projects</p>
    <a class="workspace-nav-link" href="{{ route('admin.projects.index') }}" @if (request()->routeIs('admin.projects.*')) aria-current="page" @endif>
        <x-workspace-icon name="project" /> Projects and monitoring
    </a>
    <a class="workspace-nav-link" href="{{ route('gis.index') }}" @if (request()->routeIs('gis.*')) aria-current="page" @endif>
        <x-workspace-icon name="area" /> GIS Mapping
    </a>
    <a class="workspace-nav-link" href="{{ route('public.map') }}">
        <x-workspace-icon name="area" /> Public project map
    </a>
@endsection
