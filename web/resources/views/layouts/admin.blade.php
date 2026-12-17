@extends('layouts.workspace', ['workspaceNavigation' => config('workspaces.admin')])

@section('body-class', 'workspace-page workspace-admin')
@section('workspace-label', 'Administration')
@section('workspace-role', 'System Administrator')
@section('workspace-home', route('admin'))

@section('admin-mobile-brand')
    <a class="admin-mobile-brand" href="{{ route('admin') }}">AssocMap<small>@yield('admin-mobile-context', 'Administration')</small></a>
@endsection

@push('styles')
    @vite('resources/css/admin/dashboard.css')
    @vite('resources/css/admin/records.css')
@endpush
