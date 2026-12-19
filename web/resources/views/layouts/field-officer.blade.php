@extends('layouts.workspace', ['workspaceNavigation' => config('workspaces.field-officer')])

@section('body-class', 'workspace-page workspace-compact')
@section('workspace-label', 'Field Officer workspace')
@section('workspace-brand-label', 'Field Officer')
@section('workspace-role', 'Field Officer')
@section('workspace-home', route('field-officer.index'))

@section('workspace-mobile-brand')
    <a class="workspace-mobile-brand" href="{{ route('field-officer.index') }}">AssocMap<small>Field Officer</small></a>
@endsection

@push('styles')
    @vite('resources/css/admin/dashboard.css')
    @vite('resources/css/admin/records.css')
@endpush
