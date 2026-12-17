@extends($association ? 'layouts.field-officer' : 'layouts.admin')

@section('title', 'Review association roster')

@unless ($association)
    @section('admin-mobile-context', 'Establish Association')
    @section('main-class', 'admin-association-page')
@endunless

@push('scripts')
    @vite('resources/js/roster-selection.js')
@endpush

@section('content')
    @if ($association)
    <div class="workspace-card workspace-form-card">
        <h1>Review association roster</h1>
        <p><strong>{{ $association->name }}</strong></p>
        <p><strong>{{ $readyCount }} ready for approval</strong> · {{ $reviewCount }} require review</p>
        <p>Approve at least 15 distinct members. Flagged rows count only after review is confirmed. Invalid or duplicate rows cannot be saved.</p>
    @else
        <x-admin.page-header title="Establish Association" :description="$details['name']" class="admin-association-heading" />
        @include('admin.associations.establishment-progress')
    @endif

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
        <form method="POST" action="{{ $association ? route('field-officer.associations.roster.store', $association) : route('admin.associations.store') }}"
            enctype="multipart/form-data" class="association-form" data-roster-selection
            @unless ($association) data-establishment-form data-start-step="3" @endunless>
            @csrf
            <input type="hidden" name="draft" value="{{ $draftToken }}">
            <input type="hidden" name="selection" value="">

            @unless ($association)
            <section class="admin-establishment-panel" data-establishment-step="3" aria-labelledby="roster-preview-heading">
                <header class="admin-establishment-panel-heading">
                    <h2 id="roster-preview-heading" data-step-heading tabindex="-1">Initial Roster</h2>
                    <p>Approve at least 15 distinct adults. Confirm flagged rows before including them in the roster.</p>
                </header>
                <div class="admin-establishment-panel-body">
                    <dl class="admin-establishment-roster-summary">
                        <div><dt>Ready for approval</dt><dd>{{ number_format($readyCount) }}</dd></div>
                        <div><dt>Require review</dt><dd>{{ number_format($reviewCount) }}</dd></div>
                        <div><dt>Invalid rows</dt><dd>{{ number_format(count($rows) - $validCount) }}</dd></div>
                    </dl>
            @endunless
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
                            <tr @if (! $association && ! $row['valid']) class="admin-establishment-invalid-row" @endif>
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

            <fieldset @unless ($association) class="admin-establishment-correction" data-establishment-correction @endunless>
                <legend>Correct a CSV row before approval</legend>
                <p>Enter the row number shown in the table and provide its birth date and optional sex. Apply the correction before approving the row.</p>
                @unless ($association)<div class="admin-form-grid">@endunless
                <div class="admin-field">
                <label for="correction_row">CSV row number</label>
                <input id="correction_row" name="correction_row" type="number" min="2" max="1001">
                </div>
                <div class="admin-field">
                <label for="preview_birth_date">Birth Date</label>
                <input id="preview_birth_date" name="birth_date" type="text" maxlength="10" placeholder="YYYY-MM-DD">
                </div>
                <div class="admin-field">
                <label for="preview_sex">Sex (optional)</label>
                <select id="preview_sex" name="sex">
                    <option value="">Not recorded</option>
                    @foreach ($sexOptions as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
                </div>
                @unless ($association)</div>@endunless
                <button type="submit" formaction="{{ $association ? route('field-officer.associations.roster.correct', $association) : route('admin.associations.preview.correct') }}"
                    formenctype="application/x-www-form-urlencoded" formnovalidate class="workspace-button workspace-button-secondary">Apply correction</button>
            </fieldset>

            @unless ($association)
                </div>
                <footer class="admin-establishment-actions">
                    <a class="workspace-button workspace-button-secondary" href="{{ route('admin.associations.create') }}">Edit details or replace CSV</a>
                    <button class="workspace-button" type="button" data-step-next @disabled($validCount < 15) hidden>Next: Review &amp; Approve</button>
                </footer>
            </section>
            <section class="admin-establishment-panel" data-establishment-step="4" aria-labelledby="review-establishment-heading">
                <header class="admin-establishment-panel-heading">
                    <h2 id="review-establishment-heading" data-step-heading tabindex="-1">Review &amp; Approve</h2>
                    <p>Verify the association, registration reference, and Field Officer before establishing the association.</p>
                </header>
                <div class="admin-establishment-panel-body">
                    <dl class="admin-establishment-review">
                        <div><dt>Area &amp; association</dt><dd>{{ $details['name'] }}{{ isset($details['acronym']) ? ' ('.$details['acronym'].')' : '' }}</dd>
                            <dd>{{ $barangay?->municipality?->name ?? 'Unavailable' }} · {{ $barangay?->name ?? 'Unavailable' }}</dd>
                            @if (isset($details['established_on']))<dd>Date established · {{ $details['established_on'] }}</dd>@endif
                        </div>
                        <div><dt>Registration</dt><dd>{{ $details['issuing_agency'] }} · {{ $details['registration_number'] }}</dd></div>
                        <div><dt>Field Officer</dt><dd>{{ $officer ? trim($officer->first_name.' '.$officer->last_name) : 'Unavailable' }}</dd></div>
                        <div><dt>Initial roster</dt><dd>{{ number_format($validCount) }} valid {{ Str::plural('row', $validCount) }} · 15 distinct approved members required</dd></div>
                    </dl>
                <div class="admin-field">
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
                <p class="admin-record-note">The selected President must be included in the approved roster.</p>
                </div>

                <x-admin.project-field name="registration_attachment" label="Supporting file (optional)" type="file"
                    accept=".pdf,.jpg,.jpeg,.png" help="Choose a PDF, JPG, JPEG, or PNG up to 5 MB after making any roster corrections." />
                </div>
                <footer class="admin-establishment-actions">
                    <button class="workspace-button workspace-button-secondary" type="button" data-step-back hidden>Back</button>
                    <button class="workspace-button" type="submit" @disabled($validCount < 15)>Approve &amp; Establish Association</button>
                </footer>
            </section>
            @else
                <button class="workspace-button" type="submit" @disabled($validCount < 15)>Import roster</button>
            @endunless
        </form>

    @if ($association)
        <p><a href="{{ route('field-officer.associations.roster.create', $association) }}">Upload a replacement CSV</a></p>
    </div>
    @endif
@endsection
