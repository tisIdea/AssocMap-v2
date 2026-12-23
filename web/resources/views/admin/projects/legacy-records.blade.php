@extends('layouts.admin')
@section('title', $project->project_name)

@section('content')
    <x-admin.page-header :title="$project->project_name" :back="route('admin.projects.show', $project)" back-label="Back to project overview" />
    @include('admin.projects.activity-records')
@endsection
