@extends('layouts.app')

@section('title', 'Public project map')
@section('body-class', 'public-map-page')
@section('main-class', 'public-map-main')

@section('content')
    <div class="public-map-header">
        <div class="public-map-brand">
            <img src="{{ asset('images/branding/AssocMap%20Logo.png') }}" alt="" width="40" height="40">
            <strong>AssocMap</strong>
        </div>
        <a href="{{ route('login') }}">Sign in</a>
    </div>
    <h1>Public project map</h1>
    <p>Published livelihood project sites. Select a site in the list to locate its pin.</p>
    <x-project-map label="Published project sites" :feed="route('public.project-sites')" />
@endsection
