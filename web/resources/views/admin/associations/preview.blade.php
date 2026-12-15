@extends($association ? 'layouts.field-officer' : 'layouts.admin')

@section('title', 'Review association roster')

@push('scripts')
    @vite('resources/js/roster-selection.js')
@endpush

@section('content')
    <div class="workspace-card workspace-form-card">
        <h1>Review association roster</h1>
        <p><strong>{{ $association?->name ?? $details['name'] }}</strong></p>
        @unless ($association)
            <dl class="admin-record-facts">
                @if (isset($details['acronym']))<div><dt>Acronym</dt><dd>{{ $details['acronym'] }}</dd></div>@endif
                <div><dt>Date established</dt><dd>{{ $details['established_on'] ?? 'Not recorded' }}</dd></div>
                <div><dt>Home barangay</dt><dd>{{ $barangay?->name ?? 'Unavailable' }} — {{ $barangay?->municipality?->name ?? 'Unavailable' }}</dd></div>
                <div><dt>First Field Officer</dt><dd>{{ $officer ? trim($officer->first_name.' '.$officer->last_name) : 'Unavailable' }}</dd></div>
                <div><dt>Issuing agency</dt><dd>{{ $details['issuing_agency'] }}</dd></div>
                <div><dt>Registration number</dt><dd>{{ $details['registration_number'] }}</dd></div>
            </dl>
        @endunless
        <p><strong>{{ $readyCount }} ready for approval</strong> · {{ $reviewCount }} require review</p>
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
        <form method="POST" action="{{ $association ? route('field-officer.associations.roster.store', $association) : route('admin.associations.store') }}" enctype="multipart/form-data" class="association-form" data-roster-selection>
            @csrf
            <input type="hidden" name="draft" value="{{ $draftToken }}">
            <input type="hidden" name="selection" value="">

            <p class="admin-record-note" id="roster-review-help">On a small screen, scroll within the table to review every column.</p>
            <x-admin.record-table label="Imported roster review" help="roster-review-help" class="admin-review-table">
                    @php($detailColumns = Arr::except($columns, ['first_name', 'middle_name', 'last_name']))
                    <thead>
                        <tr>
                            <th scope="col">CSV row</th>
                            <th scope="col">Approve</th>
                            <th scope="col">Member name</th>
                            @foreach ($detailColumns as $label)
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
                                <td>{{ implode(' ', array_filter([$row['data']['first_name'] ?? null, $row['data']['middle_name'] ?? null, $row['data']['last_name'] ?? null])) }}</td>
                                @foreach ($detailColumns as $key => $label)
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
            </x-admin.record-table>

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
                <button type="submit" formaction="{{ $association ? route('field-officer.associations.roster.correct', $association) : route('admin.associations.preview.correct') }}"
                    formenctype="application/x-www-form-urlencoded" formnovalidate>Apply correction</button>
            </fieldset>

            @unless ($association)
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

                <x-admin.project-field name="registration_attachment" label="Supporting file (optional)" type="file"
                    accept=".pdf,.jpg,.jpeg,.png" help="Choose a PDF, JPG, JPEG, or PNG up to 5 MB after making any roster corrections." />

            @endunless
            <button class="workspace-button" type="submit" @disabled($validCount < 15)>{{ $association ? 'Import roster' : 'Establish association' }}</button>
        </form>

        <p><a href="{{ $association ? route('field-officer.associations.roster.create', $association) : route('admin.associations.create') }}">{{ $association ? 'Upload a replacement CSV' : 'Edit details or upload a corrected CSV' }}</a></p>
    </div>
@endsection
