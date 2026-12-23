@extends('layouts.member')
@section('title', 'My Projects')

@section('content')
    @include('projects.directory', [
        'title' => 'My Projects',
        'description' => 'Approved livelihood projects for your current associations.',
        'indexRoute' => 'member.workspace.projects',
        'showRoute' => 'member.projects.show',
        'memberDirectory' => true,
    ])
@endsection
