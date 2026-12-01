@extends('layouts.workspace')

@section('workspace-label', 'Administration')
@section('workspace-role', 'System Administrator')
@section('workspace-home', route('admin'))

@push('styles')
    @vite('resources/css/admin/dashboard.css')
    @vite('resources/css/admin/records.css')
@endpush

@section('workspace-navigation')
    <a class="workspace-nav-link" href="{{ route('admin.claims.index') }}" @if (request()->routeIs('admin.claims.*')) aria-current="page" @endif>
        <x-workspace-icon name="members" /> Membership claims
    </a>
    <a class="workspace-nav-link" href="{{ route('admin.invitations.index') }}" @if (request()->routeIs('admin.invitations.*')) aria-current="page" @endif>
        <x-workspace-icon name="officer" /> Field Officer invitations
    </a>
    <a class="workspace-nav-link" href="{{ route('admin') }}" @if (request()->routeIs('admin')) aria-current="page" @endif>
        <x-workspace-icon name="overview" /> Admin overview
    </a>
    <a class="workspace-nav-link" href="{{ route('admin.areas.index') }}" @if (request()->routeIs('admin.areas.*')) aria-current="page" @endif>
        <x-workspace-icon name="area" /> Areas
    </a>
    <a class="workspace-nav-link" href="{{ route('admin.associations.index') }}" @if (request()->routeIs('admin.associations.*')) aria-current="page" @endif>
        <x-workspace-icon name="association" /> Associations
    </a>
    <a class="workspace-nav-link" href="{{ route('admin.projects.index') }}" @if (request()->routeIs('admin.projects.*')) aria-current="page" @endif>
        <x-workspace-icon name="project" /> Projects
    </a>
@endsection
