{{-- Retains a simple fallback view using the shared public layout and assets. --}}
@extends('layouts.public')

@section('title', 'Welcome — AssocMap')

@section('content')
    <section class="mx-auto max-w-3xl px-4 py-12">
        <h1>Welcome to AssocMap</h1>
        <p>Explore community livelihood associations and their projects.</p>
        <p><a href="{{ url('/') }}">Go to the home page</a></p>
    </section>
@endsection
