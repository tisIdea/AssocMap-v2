@extends('layouts.field-officer')
@section('title', $project->project_name)

@section('content')
    @include('projects.overview', ['indexRoute' => 'field-officer.workspace.projects', 'showRoute' => 'field-officer.projects.show'])
@endsection
