@extends('layouts.admin')

@section('title', $association->name)

@section('content')
    <p class="admin-record-back"><a href="{{ route('admin.associations.index') }}">Back to Associations</a></p>
    <header class="dashboard-heading">
        <div>
            <h1>{{ $association->name }}</h1>
            @if ($association->established_on)
                <p>Established {{ $association->established_on->format('M j, Y') }}</p>
            @endif
        </div>
    </header>

    <section class="workspace-card admin-record-panel" aria-labelledby="association-details-heading">
        <div class="admin-record-panel-heading"><h2 id="association-details-heading">Association details</h2></div>
        @include('admin.associations.register-details')
        <div class="admin-record-actions admin-record-panel-actions">
            <a class="workspace-button" href="{{ route('admin.associations.members.index', $association) }}"><x-workspace-icon name="members" /> View roster and edit members</a>
            <a href="{{ route('admin.associations.president.edit', $association) }}">Appoint President</a>
        </div>
    </section>
@endsection
