@extends('layouts.public')

@section('title', 'Public project map')
@section('content')
    <div class="public-map-main">
        <h1>Public project map</h1>
        <p>Published livelihood project sites. Select a site in the list to locate its pin.</p>
        <x-project-map label="Published project sites" :feed="route('public.project-sites')" />
    </div>
@endsection
