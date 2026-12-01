@extends('layouts.admin')

@section('title', 'Establish association')

@section('content')
    <div class="workspace-card workspace-form-card">
        <h1>Establish association</h1>
        <p>Register the association, its first Field Officer, and at least 15 distinct members together.</p>

        @if ($errors->any())
            <div class="error" role="alert">
                <p>Please correct the following:</p>
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('admin.associations.preview') }}" enctype="multipart/form-data" class="association-form">
            @csrf

            <label for="name">Association name</label>
            <input id="name" name="name" value="{{ old('name') }}" maxlength="255" required autocomplete="organization">

            <label for="established_on">Date established</label>
            <input id="established_on" name="established_on" type="date" value="{{ old('established_on') }}" max="{{ $today }}">

            <label for="barangay_id">Home barangay</label>
            <select id="barangay_id" name="barangay_id" required>
                <option value="">Select a barangay</option>
                @foreach ($barangays as $barangay)
                    <option value="{{ $barangay->id }}" @selected(old('barangay_id') == $barangay->id)>
                        {{ $barangay->name }} — {{ $barangay->municipality->name }}
                    </option>
                @endforeach
            </select>

            <label for="field_officer_id">First Field Officer</label>
            <select id="field_officer_id" name="field_officer_id" required>
                <option value="">Select an eligible Field Officer</option>
                @foreach ($officers as $officer)
                    <option value="{{ $officer->id }}" @selected(old('field_officer_id') == $officer->id)>
                        {{ trim($officer->first_name.' '.$officer->last_name) }}
                    </option>
                @endforeach
            </select>
            @if ($officers->isEmpty())
                <p>No active Field Officer has capacity for an open-ended assignment.</p>
            @endif

            <label for="members_csv">Existing members CSV</label>
            <input id="members_csv" name="members_csv" type="file" accept=".csv,text/csv" required aria-describedby="csv-help">
            <p id="csv-help">Upload a UTF-8 CSV using the template: up to 2 MB and 1,000 rows. Review invalid rows, duplicate identifiers, and matching names before saving.</p>
            <p><a href="{{ route('admin.associations.template') }}">Download blank CSV template</a></p>
            <p>Keep RSBSA and FishR columns as text to preserve leading zeroes. Both are optional; leave missing identifiers blank.</p>
            <p>Contact number, contact email, and residential address are optional. Format contact numbers as text to preserve 0 or +63. The original five-column CSV still works.</p>
            <p>Use YYYY-MM-DD for birth dates. Each approved member must be at least 18. For sex, enter male or female, or leave it blank. Older CSVs without birth dates can be corrected in preview.</p>

            <button type="submit">Preview roster</button>
        </form>

        <p><a href="{{ route('admin') }}">Back to dashboard</a></p>
    </div>
@endsection
