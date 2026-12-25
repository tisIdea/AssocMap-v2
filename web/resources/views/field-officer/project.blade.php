@extends('layouts.field-officer')
@section('title', 'Assigned Project Directory')

@section('content')
    <div class="mb-5" data-project-folders>
        @include('field-officer.project-folders', [
            'indexRoute' => 'field-officer.workspace.projects',
            'associationFilter' => $project->association,
            'selectedFilters' => [],
        ])
    </div>

    <div id="project-folder-panel" role="tabpanel" aria-labelledby="project-current-tab">
        @include('projects.overview', ['indexRoute' => 'field-officer.workspace.projects', 'showRoute' => 'field-officer.projects.show'])
    </div>
@endsection
