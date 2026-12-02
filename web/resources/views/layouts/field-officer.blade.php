@extends('layouts.workspace')
@section('workspace-label', 'Field Operations')
@section('workspace-role', 'Field Officer')
@section('workspace-home', route('field-officer.index'))
@push('styles')
    @vite('resources/css/admin/dashboard.css')
    @vite('resources/css/admin/records.css')
@endpush
@section('workspace-navigation')
    <a class="workspace-nav-link" href="{{ route('field-officer.index') }}" @if (request()->routeIs('field-officer.*')) aria-current="page" @endif>Assigned associations</a>
    <a class="workspace-nav-link" href="{{ route('gis.index') }}" @if (request()->routeIs('gis.*')) aria-current="page" @endif>
        <x-workspace-icon name="area" /> GIS Mapping
    </a>
@endsection
