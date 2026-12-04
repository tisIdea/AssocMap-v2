@extends('layouts.workspace', ['workspaceNavigation' => config('workspaces.admin')])

@section('workspace-label', 'Administration')
@section('workspace-role', 'System Administrator')
@section('workspace-home', route('admin'))

@push('styles')
    @vite('resources/css/admin/dashboard.css')
    @vite('resources/css/admin/records.css')
@endpush
