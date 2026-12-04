@extends('layouts.admin')
@section('title', 'Review membership claim')
@section('content')
    <p><a href="{{ route('admin.claims.index') }}">Back to membership claims</a></p>
    <h1>Review membership claim</h1>
    <p>{{ $claim->full_name }} &middot; {{ $claim->email }} &middot; {{ $claim->review_reason }}</p>
    @foreach ($errors->all() as $error) <p class="error" role="alert">{{ $error }}</p> @endforeach
    @if ($candidates->isEmpty())
        <p>No current, unclaimed roster entry matches this request.</p>
    @else
        <form class="workspace-card workspace-form-card association-form" method="POST" action="{{ route('admin.claims.approve', $claim->id) }}">
            @csrf
            <label for="membership_id">Matching roster entry</label>
            <select name="membership_id" id="membership_id" required>
                <option value="">Select the confirmed roster entry</option>
                @foreach ($candidates as $member)
                    <option value="{{ $member->id }}">
                        {{ $member->first_name }} 
                        {{ $member->middle_name }} 
                        {{ $member->last_name }} 
                        (#{{ $member->id }}) &middot; 
                        {{ $member->contact_email ?? 'No roster email' }}
                    </option>
                @endforeach
            </select>
            <label for="email">Confirmed email</label><input id="email" name="email" type="email" required maxlength="255">
            <p>Confirm the requester’s identity and the submitted mailbox before approving.</p>
            <button class="workspace-button" type="submit">Approve and send verification</button>
        </form>
    @endif
@endsection
