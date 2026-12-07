{{-- Lets an administrator appoint an association president. --}}
@extends('layouts.app')

@section('title', 'Appoint President')
@section('main-class', 'admin-dashboard')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/dashboard.css') }}">
@endpush

@section('content')
    <h1 class="font-bold">Appoint President</h1>
    <p>{{ $association->name }}</p>
    <p>The appointment takes effect today in Manila. The previous term is retained with an exclusive end date.</p>

    @if ($errors->any())
        <div class="error" role="alert">
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.associations.president.update', $association) }}" class="association-form w-full">
        @csrf
        @method('PATCH')
        <label for="membership_id">Current member</label>
        <select id="membership_id" name="membership_id" required>
            <option value="">Select a President</option>
            @foreach ($memberships as $membership)
                <option value="{{ $membership->id }}" @selected(old('membership_id') == $membership->id)>
                    {{ trim($membership->first_name.' '.$membership->middle_name.' '.$membership->last_name) }} — Member #{{ $membership->id }}
                </option>
            @endforeach
        </select>
        <button type="submit" @disabled($memberships->isEmpty())>Appoint President</button>
    </form>

    <p><a href="{{ route('admin') }}">Back to dashboard</a></p>
@endsection
