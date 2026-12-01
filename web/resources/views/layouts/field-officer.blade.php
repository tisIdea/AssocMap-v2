@extends('layouts.workspace')
@section('workspace-label', 'Field Operations')
@section('workspace-role', 'Field Officer')
@section('workspace-home', route('field-officer.index'))
@push('styles')
    @vite('resources/css/admin/dashboard.css')
    @vite('resources/css/admin/records.css')
@endpush
@section('workspace-navigation')
    <a class="workspace-nav-link" href="{{ route('field-officer.index') }}" aria-current="page">Assigned associations</a>
@endsection
