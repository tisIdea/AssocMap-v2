@extends('layouts.workspace', ['workspaceNavigation' => config('workspaces.field-officer')])

@section('workspace-label', 'Field Officer workspace')
@section('workspace-brand-label', 'Field Officer')
@section('workspace-role', 'Field Officer')
@section('workspace-home', route('field-officer.index'))

@push('styles')
    @vite('resources/css/admin/dashboard.css')
    @vite('resources/css/admin/records.css')
@endpush
