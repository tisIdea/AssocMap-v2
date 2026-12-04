@extends('layouts.workspace', ['workspaceNavigation' => config('workspaces.member')])
@section('workspace-label', 'Association workspace')
@section('workspace-role', 'Association Member')
@section('workspace-home', route('member.index'))
@push('styles')
    @vite('resources/css/admin/records.css')
@endpush
