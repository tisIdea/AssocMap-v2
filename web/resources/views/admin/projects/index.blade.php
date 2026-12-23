@extends('layouts.admin')
@section('title', 'Approved Projects Directory')

@section('content')
    @include('projects.directory', [
        'title' => 'Approved projects directory',
        'description' => 'Externally approved BFAR SAAD projects registered in AssocMap.',
        'indexRoute' => 'admin.projects.index',
        'showRoute' => 'admin.projects.show',
        'createRoute' => 'admin.projects.create',
    ])
@endsection
