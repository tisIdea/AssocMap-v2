@extends('layouts.member')
@section('title', $project->project_name)

@if ($tab === 'issues')
    @section('workspace-current-route', 'member.workspace.issues')
@endif

@section('content')
    @include('projects.overview', ['indexRoute' => 'member.workspace.projects', 'showRoute' => 'member.projects.show'])
@endsection
