{{-- Shows the administrator dashboard. --}}
@extends('layouts.app')

@section('title', 'Administration')

@section('main-class', 'admin-dashboard')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/dashboard.css') }}">
@endpush

@section('content')
    <h1 class="font-bold">Administration</h1>
    <p>Welcome, {{ auth('web')->user()->first_name }}.</p>
    <p>You are signed in as a System Administrator.</p>
    @if (session('status'))
        <p class="status" role="status">{{ session('status') }}</p>
    @endif
    <p><a href="{{ route('admin.associations.create') }}">Establish association</a></p>

    <div class="association-table-wrapper w-full" role="region" aria-label="Association overview" tabindex="0">
        <table class="association-table">
            <caption>Associations</caption>
            <thead>
                <tr>
                    <th scope="col">Association</th>
                    <th scope="col">Barangay</th>
                    <th scope="col">Municipality</th>
                    <th scope="col">Project Status</th>
                    <th scope="col">Field Officer</th>
                    <th scope="col">President</th>
                    <th scope="col">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($associations as $association)
                    <tr>
                        <th scope="row">{{ $association->name }}</th>
                        <td data-label="Barangay">{{ $association->barangay->name }}</td>
                        <td data-label="Municipality">{{ $association->barangay->municipality->name }}</td>
                        <td data-label="Project status">Pending</td>
                        <td data-label="Field officer">
                            @if ($officer = $association->currentFieldAssignment?->officer)
                                {{ trim($officer->first_name.' '.$officer->last_name) }}
                            @else
                                No current Field Officer recorded
                            @endif
                        </td>
                        <td data-label="President">
                            @if ($president = $association->currentPresidentTerm?->membership)
                                {{ trim($president->first_name.' '.$president->last_name) }}
                            @else
                                No President recorded
                            @endif
                        </td>
                        <td data-label="Actions"><a href="{{ route('admin.associations.president.edit', $association) }}">Appoint President</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7">No associations recorded.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($associations->hasPages())
        <nav class="association-pagination" aria-label="Association pages">
            @if ($associations->onFirstPage())
                <span>Previous</span>
            @else
                <a href="{{ $associations->previousPageUrl() }}">Previous</a>
            @endif
            <span>Page {{ $associations->currentPage() }} of {{ $associations->lastPage() }}</span>
            @if ($associations->hasMorePages())
                <a href="{{ $associations->nextPageUrl() }}">Next</a>
            @else
                <span>Next</span>
            @endif
        </nav>
    @endif

    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit">Sign out</button>
    </form>
@endsection
