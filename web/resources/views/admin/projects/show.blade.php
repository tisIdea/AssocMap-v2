@extends('layouts.admin')
@section('title', $project->project_name)

@section('content')
    @include('projects.overview', ['indexRoute' => 'admin.projects.index', 'showRoute' => 'admin.projects.show'])
@endsection
