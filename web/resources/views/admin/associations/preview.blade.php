@extends('layouts.admin')

@section('title', 'Review association roster')

@push('scripts')
    @vite('resources/js/roster-selection.js')
@endpush

@section('content')
    <div class="workspace-card workspace-form-card">
        <h1>Review association roster</h1>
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

        <noscript><p>Enable JavaScript to submit corrections or approvals.</p></noscript>
        <form method="POST" action="{{ route('admin.associations.store') }}" class="association-form" data-roster-selection>
            @csrf
            <input type="hidden" name="draft" value="{{ $draftToken }}">
            <input type="hidden" name="selection" value="">

            <div class="association-table-wrapper" role="region" aria-label="Imported roster review" tabindex="0">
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
                                <td>
                                    @if ($row['valid'])
                                        <input type="checkbox" data-approve-row value="{{ $row['row'] }}"
                                               aria-label="Approve CSV row {{ $row['row'] }}"
                                               @checked(in_array((string) $row['row'], $approvedRows, true))>
                                    @else
                                        Invalid
                                    @endif
                                </td>
                                @foreach ($columns as $key => $label)
                                    <td>{{ $row['data'][$key] ?? '' }}</td>
                                @endforeach
                                <td>
                                    @foreach ([...$row['errors'], ...$row['demographic_errors']] as $error)
                                        <p class="error">{{ $error }}</p>
                                    @endforeach
                                    @if ($row['requires_review'])
                                        @foreach ($row['review_reasons'] as $reason)
                                            <p>{{ $reason }}</p>
                                        @endforeach
                                        @if ($row['valid'])
                                            <label class="association-checkbox">
                                                <input type="checkbox" data-review-row value="{{ $row['row'] }}"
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

            <fieldset>
                <legend>Correct a CSV row before approval</legend>
                <p>Enter the row number shown in the table and provide its birth date and optional sex. Apply the correction before approving the row.</p>
                <label for="correction_row">CSV row number</label>
                <input id="correction_row" name="correction_row" type="number" min="2" max="1001">
                <label for="preview_birth_date">Birth Date</label>
                <input id="preview_birth_date" name="birth_date" type="text" maxlength="10" placeholder="YYYY-MM-DD">
                <label for="preview_sex">Sex (optional)</label>
                <select id="preview_sex" name="sex">
                    <option value="">Not recorded</option>
                    @foreach ($sexOptions as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
                <button type="submit" formaction="{{ route('admin.associations.preview.correct') }}" formnovalidate>Apply correction</button>
            </fieldset>

            <label for="president_row">Current President (optional)</label>
            <select id="president_row" data-president-row>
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
    </div>
@endsection
