@extends('layouts.admin')

@section('title', 'Member details')

@section('content')
    <header class="dashboard-heading">
        <div>
            <h1>Member details</h1>
            <p>{{ implode(' ', array_filter([$membership->first_name, $membership->middle_name, $membership->last_name])) }}
                &middot; Member #{{ $membership->id }} &middot; {{ $association->name }}</p>
        </div>
        <a href="{{ route('admin.associations.members.index', $association) }}">Back to roster</a>
    </header>

    @if (session('status'))
        <p class="workspace-notice" role="status">{{ session('status') }}</p>
    @endif

    @php
        $number = old('contact_number', $membership->contact_number);
        $email = old('contact_email', $membership->contact_email);
        $address = old('residential_address', $membership->residential_address);
        $birthDate = old('birth_date', $membership->birth_date?->toDateString());
        $sex = old('sex', $membership->sex);
    @endphp

    <form class="association-form workspace-card workspace-form-card" method="POST" action="{{ route('admin.associations.members.update', [$association, $membership]) }}">
        @csrf
        @method('PATCH')

        <label for="birth_date">Birth Date</label>
        <input id="birth_date" name="birth_date" type="date" value="{{ is_string($birthDate) ? $birthDate : '' }}">
        @error('birth_date') <p class="error" role="alert">{{ $message }}</p> @enderror

        <label for="sex">Sex (optional)</label>
        <select id="sex" name="sex">
            <option value="">Not recorded</option>
            @foreach ($sexOptions as $value => $label)
                <option value="{{ $value }}" @selected($sex === $value)>{{ $label }}</option>
            @endforeach
        </select>
        @error('sex') <p class="error" role="alert">{{ $message }}</p> @enderror

        <label for="contact_number">Contact number</label>
        <input id="contact_number" name="contact_number" type="tel" maxlength="{{ $limits['contact_number'] }}"
            aria-describedby="contact-number-help"
            value="{{ is_string($number) ? $number : '' }}">
        <small id="contact-number-help">Use 0 or +63, with the area code for a landline.</small>
        @error('contact_number') <p class="error" role="alert">{{ $message }}</p> @enderror

        <label for="contact_email">Contact email</label>
        <input id="contact_email" name="contact_email" type="email" maxlength="{{ $limits['contact_email'] }}"
            aria-describedby="contact-email-help"
            value="{{ is_string($email) ? $email : '' }}">
        <small id="contact-email-help">Used for roster contact only.</small>
        @error('contact_email') <p class="error" role="alert">{{ $message }}</p> @enderror

        <label for="residential_address">Residential address</label>
        <textarea id="residential_address" name="residential_address" rows="3"
            maxlength="{{ $limits['residential_address'] }}">{{ is_string($address) ? $address : '' }}</textarea>
        @error('residential_address') <p class="error" role="alert">{{ $message }}</p> @enderror

        <div><button class="workspace-button" type="submit">Save member details</button></div>
    </form>
@endsection
