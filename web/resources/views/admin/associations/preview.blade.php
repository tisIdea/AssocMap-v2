{{-- Lets an administrator review the imported roster before saving. --}}
@extends('layouts.app')

@section('title', 'Review association roster')
@section('main-class', 'admin-dashboard')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/dashboard.css') }}">
@endpush

@section('content')
    <h1 class="font-bold">Review association roster</h1>
    <p><strong>{{ $details['name'] }}</strong></p>
    <dl>
        <dt>Date established</dt><dd>{{ $details['established_on'] ?? 'Not recorded' }}</dd>
        <dt>Home barangay</dt><dd>{{ $barangay?->name ?? 'Unavailable' }} — {{ $barangay?->municipality?->name ?? 'Unavailable' }}</dd>
        <dt>First Field Officer</dt><dd>{{ $officer ? trim($officer->first_name.' '.$officer->last_name) : 'Unavailable' }}</dd>
    </dl>
    <p>{{ $readyCount }} rows are ready for approval; {{ $reviewCount }} additional rows require review.</p>
    <p>Approve at least 15 distinct members. Flagged rows count only after review is confirmed. Invalid or duplicate rows cannot be saved.</p>

    @if ($errors->any())
        <div class="error" role="alert">
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.associations.store') }}" class="association-form">
        @csrf
        <input type="hidden" name="draft" value="{{ $draftToken }}">

        <div class="association-table-wrapper w-full" role="region" aria-label="Imported roster review" tabindex="0">
            <table class="association-table">
                <caption>Imported roster</caption>
                <thead>
                    <tr>
                        <th scope="col">CSV row</th>
                        <th scope="col">Approve</th>
                        @foreach ($columns as $label)
                            <th scope="col">{{ $label }}</th>
                        @endforeach
                        <th scope="col">Validation and review</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <th scope="row">{{ $row['row'] }}</th>
                            <td data-label="Approve">
                                @if ($row['valid'])
                                    <input type="checkbox" name="approved_rows[]" value="{{ $row['row'] }}"
                                           aria-label="Approve CSV row {{ $row['row'] }}"
                                           @checked(in_array((string) $row['row'], $approvedRows, true))>
                                @else
                                    Invalid
                                @endif
                            </td>
                            @foreach ($columns as $key => $label)
                                <td data-label="{{ $label }}">{{ $row['data'][$key] ?? '' }}</td>
                            @endforeach
                            <td data-label="Validation and review">
                                @foreach ($row['errors'] as $error)
                                    <p class="error">{{ $error }}</p>
                                @endforeach
                                @if ($row['requires_review'])
                                    @foreach ($row['review_reasons'] as $reason)
                                        <p>{{ $reason }}</p>
                                    @endforeach
                                    @if ($row['valid'])
                                        <label class="association-checkbox">
                                            <input type="checkbox" name="reviewed_rows[]" value="{{ $row['row'] }}"
                                                   @checked(in_array((string) $row['row'], $reviewedRows, true))>
                                            I confirmed row {{ $row['row'] }} is a distinct person and any membership in another association is valid.
                                        </label>
                                    @endif
                                @elseif ($row['valid'])
                                    Ready for approval
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <label for="president_row">Current President (optional)</label>
        <select id="president_row" name="president_row">
            <option value="">No President recorded</option>
            @foreach ($rows as $row)
                @if ($row['valid'])
                    <option value="{{ $row['row'] }}" @selected((string) $presidentRow === (string) $row['row'])>
                        Row {{ $row['row'] }} — {{ $row['data']['first_name'] }} {{ $row['data']['last_name'] }}
                    </option>
                @endif
            @endforeach
        </select>
        <p>The selected President must be included in the approved roster.</p>

        <button type="submit" @disabled($validCount < 15)>Establish association</button>
    </form>

    <p><a href="{{ route('admin.associations.create') }}">Edit details or upload a corrected CSV</a></p>
@endsection
