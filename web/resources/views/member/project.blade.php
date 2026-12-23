@extends('layouts.member')
@section('title', $project->project_name)

@section('content')
    @include('projects.overview', ['indexRoute' => 'member.workspace.projects', 'showRoute' => 'member.projects.show'])
@endsection
