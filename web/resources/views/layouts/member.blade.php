@extends('layouts.workspace')
@section('workspace-label', 'Association member')
@section('workspace-role', 'Member account')
@section('workspace-home', route('member.index'))
@push('styles')
    @vite('resources/css/admin/records.css')
@endpush
@section('workspace-navigation')
    <a class="workspace-nav-link" href="{{ route('member.index') }}" aria-current="page">My memberships</a>
@endsection
