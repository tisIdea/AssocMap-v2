@extends('layouts.field-officer')
@section('title', 'Assigned Project Directory')

@section('content')
    @include('projects.directory', [
        'title' => 'Assigned Project Directory',
        'description' => 'Projects for your currently assigned associations.',
        'indexRoute' => 'field-officer.workspace.projects',
        'showRoute' => 'field-officer.projects.show',
        'createRoute' => 'field-officer.projects.create',
        'assignedDirectory' => true,
    ])
@endsection
