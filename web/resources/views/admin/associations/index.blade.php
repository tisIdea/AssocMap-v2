@extends('layouts.admin')

@section('title', 'Associations')

@section('content')
    <header class="dashboard-heading">
        <div>
            <h1>Associations</h1>
        </div>
        <a class="workspace-button" href="{{ route('admin.associations.create') }}"><x-workspace-icon name="plus" /> Register Association</a>
    </header>

    @if ($associations->total() || $search !== '')
    <section class="workspace-card admin-record-panel" aria-labelledby="associations-heading">
        <x-admin.record-filters :action="route('admin.associations.index')" :search="$search" label="Search by association, municipality, or barangay" />

        <div class="admin-record-panel-heading">
            <h2 id="associations-heading">Association register</h2>
            <p>{{ $associations->total() }} {{ Str::plural('association', $associations->total()) }}</p>
        </div>
        @if ($associations->isEmpty())
            <p class="admin-record-empty">{{ $search !== '' ? 'No associations match your search.' : 'No associations have been registered yet.' }}</p>
        @else
            <ul class="admin-record-list" role="list">
                @foreach ($associations as $association)
                    <li class="admin-record-row">
                        <a class="admin-record-name" href="{{ route('admin.associations.show', $association) }}">{{ $association->name }}</a>
                        @include('admin.associations.register-details')
                    </li>
                @endforeach
            </ul>
        @endif
        <x-admin.record-pagination :records="$associations" label="Association register pages" />
    </section>
    @endif
@endsection
