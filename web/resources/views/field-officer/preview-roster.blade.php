@extends('layouts.field-officer')

@section('title', 'Import initial roster')
@section('main-class', 'staff-roster')

@push('scripts')
    @vite('resources/js/roster-selection.js')
@endpush

@section('content')
    @php
        $rosterUrl = route('field-officer.associations.members.index', $association);
        $uploadUrl = route('field-officer.associations.roster.create', $association);
        $detailColumns = Arr::except($columns, ['first_name', 'middle_name', 'last_name', 'rsbsa_number', 'birth_date']);
    @endphp

    <x-admin.page-header title="Import Initial Roster" :description="$association->name"
        :back="$rosterUrl" back-label="← Back to Member Roster" class="staff-roster-heading" />
    <x-admin.feedback heading="Review the roster selection." />
    @if ($validCount < 15)
        <div class="staff-roster-blocked" role="alert">
            <strong>Import Blocked</strong>
            <p>At least 15 valid members are required. This file contains {{ number_format($validCount) }} valid {{ Str::plural('row', $validCount) }}. Correct the flagged rows or replace the CSV.</p>
        </div>
    @endif

    <div class="staff-roster-upload-summary">
        <div class="staff-roster-file">
            <x-workspace-icon name="project" />
            <div><strong>Uploaded roster CSV</strong><small>{{ number_format(count($rows)) }} rows parsed</small></div>
            <a class="workspace-button workspace-button-secondary" href="{{ $uploadUrl }}">Replace CSV</a>
        </div>
        <div class="staff-roster-panel staff-roster-validation">
            <span>Validation Summary</span>
            <strong>{{ number_format($validCount) }} / 15 valid</strong>
            <small>{{ number_format($readyCount) }} ready · {{ number_format($reviewCount) }} require review · {{ number_format(count($rows) - $validCount) }} invalid</small>
        </div>
    </div>

    <noscript><p>Enable JavaScript to submit corrections or approvals.</p></noscript>
    <form method="POST" action="{{ route('field-officer.associations.roster.store', $association) }}"
        class="staff-roster-import" data-roster-selection>
        @csrf
        <input type="hidden" name="draft" value="{{ $draftToken }}">
        <input type="hidden" name="selection" value="">

        <section class="staff-roster-panel">
            <header class="staff-roster-panel-heading">
                <h2>Import Preview</h2>
                <p>Select the members to import. Confirm any rows flagged for review.</p>
            </header>
            <x-admin.record-table label="Imported roster review" class="admin-compact-table staff-roster-table staff-roster-preview-table">
                <thead role="rowgroup">
                    <tr role="row">
                        <th scope="col">Row</th>
                        <th scope="col">Full Name</th>
                        <th scope="col">RSBSA Number</th>
                        <th scope="col">Birth Date</th>
                        <th scope="col">Validation</th>
                    </tr>
                </thead>
                <tbody role="rowgroup">
                    @foreach ($rows as $row)
                        @php
                            $name = implode(' ', array_filter([$row['data']['first_name'] ?? null, $row['data']['middle_name'] ?? null, $row['data']['last_name'] ?? null]));
                        @endphp
                        <tr role="row" @class(['staff-roster-row-invalid' => ! $row['valid'], 'staff-roster-row-review' => $row['valid'] && $row['requires_review']])>
                            <td role="cell" class="staff-roster-preview-row">#{{ $row['row'] }}</td>
                            <th scope="row" role="rowheader">
                                {{ $name ?: 'Name missing' }}
                                <details>
                                    <summary>CSV details</summary>
                                    <dl>
                                        @foreach ($detailColumns as $key => $label)
                                            @if (filled($row['data'][$key] ?? null))
                                                <dt>{{ $label }}</dt><dd>{{ $row['data'][$key] }}</dd>
                                            @endif
                                        @endforeach
                                    </dl>
                                </details>
                            </th>
                            <td role="cell" class="staff-roster-identifier"><code>{{ $row['data']['rsbsa_number'] ?? '—' }}</code></td>
                            <td role="cell" class="staff-roster-preview-birth">{{ $row['data']['birth_date'] ?? '—' }}</td>
                            <td role="cell" class="staff-roster-preview-validation">
                                <x-admin.status :active="$row['valid'] && ! $row['requires_review']">
                                    {{ ! $row['valid'] ? 'Invalid' : ($row['requires_review'] ? 'Review' : 'Valid') }}
                                </x-admin.status>
                                @foreach ([...$row['errors'], ...$row['demographic_errors']] as $error)
                                    <p class="staff-roster-row-error">{{ $error }}</p>
                                @endforeach
                                @foreach ($row['review_reasons'] as $reason)
                                    <p>{{ $reason }}</p>
                                @endforeach
                                @if ($row['valid'])
                                    <label class="staff-roster-checkbox">
                                        <input type="checkbox" data-approve-row value="{{ $row['row'] }}"
                                            @checked(in_array((string) $row['row'], $approvedRows, true))>
                                        Include row {{ $row['row'] }}
                                    </label>
                                    @if ($row['requires_review'])
                                        <label class="staff-roster-checkbox">
                                            <input type="checkbox" data-review-row value="{{ $row['row'] }}"
                                                @checked(in_array((string) $row['row'], $reviewedRows, true))>
                                            Confirm distinct person and any valid membership in another association
                                        </label>
                                    @endif
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-admin.record-table>
            <footer class="staff-roster-footer">
                <p>{{ number_format(count($rows)) }} preview {{ Str::plural('row', count($rows)) }}</p>
                <div class="admin-record-actions">
                    <a class="workspace-button workspace-button-secondary" href="{{ $rosterUrl }}">Cancel</a>
                    <button class="workspace-button" type="submit" formnovalidate @disabled($validCount < 15)>Import Roster</button>
                </div>
            </footer>
        </section>

        <section class="staff-roster-panel staff-roster-correction" aria-labelledby="roster-correction-heading">
            <header class="staff-roster-panel-heading">
                <h2 id="roster-correction-heading">Correct a CSV Row</h2>
                <p>Use the row number from the preview to correct a birth date or sex.</p>
            </header>
            <div class="staff-roster-panel-body admin-form-grid">
                <x-admin.project-field name="correction_row" label="CSV row number" type="number" min="2" max="1001" />
                <x-admin.project-field name="birth_date" label="Birth Date" type="date" />
                <x-admin.project-field name="sex" label="Sex (optional)" type="select">
                    <option value="">Not recorded</option>
                    @foreach ($sexOptions as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-admin.project-field>
            </div>
            <footer class="staff-roster-footer staff-member-save">
                <button class="workspace-button workspace-button-secondary" type="submit" formnovalidate
                    formaction="{{ route('field-officer.associations.roster.correct', $association) }}">Apply Correction</button>
            </footer>
        </section>
    </form>
@endsection
