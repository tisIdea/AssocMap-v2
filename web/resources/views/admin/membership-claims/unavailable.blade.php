@extends('layouts.admin')
@section('title', 'Request unavailable')
@section('content')
    <x-admin.page-header title="Request unavailable" />
    <p class="workspace-notice" role="alert">This request was already processed, changed or is no longer eligible for review.</p>
    <a class="workspace-button" href="{{ route('admin.claims.index') }}">Return to pending requests</a>
@endsection
