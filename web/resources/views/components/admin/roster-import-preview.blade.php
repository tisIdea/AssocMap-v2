@props(['rows', 'columns', 'approvedRows', 'reviewedRows', 'readyCount', 'reviewCount', 'validCount', 'replaceUrl', 'filename' => null])

@php
    $rowCount = count($rows);
    $invalidCount = $rowCount - $validCount;
    $nameColumns = ['first_name', 'middle_name', 'last_name', 'suffix'];
    $detailFields = ['fishr_number', 'contact_number', 'contact_email', 'sex', 'position', 'residential_address'];
    $minimumMet = $validCount >= 15;
@endphp

<div class="staff-roster roster-import-preview" data-roster-preview>
    <div class="staff-roster-upload-summary">
        <div class="staff-roster-file">
            <x-workspace-icon name="project" />
            <div class="roster-import-file-copy">
                <strong>Uploaded roster CSV</strong>
                <small>@if ($filename){{ $filename }} · @endif{{ number_format($rowCount) }} rows parsed</small>
            </div>
            <a class="workspace-button workspace-button-secondary" href="{{ $replaceUrl }}">Replace CSV</a>
        </div>
        <div class="staff-roster-panel staff-roster-validation">
            <span>Validation Summary</span>
            <x-admin.status :active="$minimumMet">{{ $minimumMet ? 'Minimum 15 met' : 'Minimum 15 required' }}</x-admin.status>
            <strong>{{ number_format($validCount) }} / 15 valid</strong>
            <small>{{ number_format($readyCount) }} ready · {{ number_format($reviewCount) }} require review · {{ number_format($invalidCount) }} invalid</small>
        </div>
    </div>

    @unless ($minimumMet)
        <p class="staff-roster-blocked" role="alert">Correct the flagged rows or replace the CSV to reach 15 distinct valid members.</p>
    @endunless

    <section class="staff-roster-panel" aria-labelledby="roster-import-preview-title">
        <header class="staff-roster-panel-heading roster-import-toolbar">
            <div>
                <h2 id="roster-import-preview-title">Import Preview</h2>
                <p>Select members to import and confirm any rows flagged for review.</p>
            </div>
            <div class="roster-import-filters" role="group" aria-label="Filter preview rows" data-roster-filters hidden>
                @foreach (['all' => ['All', $rowCount], 'ready' => ['Ready', $readyCount], 'review' => ['Review', $reviewCount], 'invalid' => ['Invalid', $invalidCount]] as $filter => [$label, $count])
                    <button type="button" data-roster-filter="{{ $filter }}" aria-pressed="{{ $filter === 'all' ? 'true' : 'false' }}">{{ $label }} ({{ number_format($count) }})</button>
                @endforeach
            </div>
        </header>

        <x-admin.record-table label="Imported roster review" class="roster-import-table">
            <thead role="rowgroup">
                <tr role="row">
                    <th scope="col" role="columnheader" class="roster-import-approve">
                        <label class="roster-import-check" data-roster-bulk hidden>
                            <input type="checkbox" data-roster-select-all aria-label="Select all eligible rows in this filter">
                            <span class="roster-import-mobile">Select eligible rows</span>
                        </label>
                    </th>
                    <th scope="col" role="columnheader">Row</th>
                    <th scope="col" role="columnheader">Full Name</th>
                    <th scope="col" role="columnheader">RSBSA Number</th>
                    <th scope="col" role="columnheader">Birth Date</th>
                    <th scope="col" role="columnheader">Validation</th>
                    <th scope="col" role="columnheader">Details</th>
                </tr>
            </thead>
            @foreach ($rows as $row)
                @php
                    $name = implode(' ', array_filter(Arr::only($row['data'], $nameColumns))) ?: 'Name missing';
                    $status = $row['valid'] ? ($row['requires_review'] ? 'review' : 'ready') : 'invalid';
                    $rowNumber = $row['row'];
                    $rsbsa = $row['data']['rsbsa_number'] ?? '—';
                    $birthDate = $row['data']['birth_date'] ?? '—';
                @endphp
                <tbody role="rowgroup" data-roster-row="{{ $status }}">
                    <tr role="row" class="roster-import-row">
                        <td role="cell" class="roster-import-approve">
                            @if ($row['valid'])
                                <label class="roster-import-check">
                                    <input type="checkbox" data-approve-row value="{{ $rowNumber }}" aria-label="Include {{ $name }}, row {{ $rowNumber }}"
                                        @checked(in_array((string) $rowNumber, $approvedRows, true))>
                                </label>
                            @endif
                        </td>
                        <td role="cell" class="roster-import-desktop">#{{ $rowNumber }}</td>
                        <th scope="row" role="rowheader" class="roster-import-name">
                            {{ $name }}
                            @if ($row['position_code'] && $row['position_code'] !== 'member')
                                <span class="roster-import-position">{{ $row['data']['position'] }}</span>
                            @endif
                            <small class="roster-import-mobile">#{{ $rowNumber }} · {{ $rsbsa }} · {{ $birthDate }}</small>
                        </th>
                        <td role="cell" class="roster-import-desktop"><code>{{ $rsbsa }}</code></td>
                        <td role="cell" class="roster-import-desktop">{{ $birthDate }}</td>
                        <td role="cell" class="roster-import-status">
                            <x-admin.status :active="$status === 'ready'" class="roster-import-status-{{ $status }}">
                                {{ ['ready' => 'Valid', 'review' => 'Review', 'invalid' => 'Invalid'][$status] }}
                            </x-admin.status>
                        </td>
                        <td role="cell" class="roster-import-row-action">
                            <button type="button" data-roster-details aria-controls="roster-csv-row-{{ $rowNumber }}" aria-expanded="false" hidden>
                                <span data-roster-details-label>CSV details</span><span class="roster-import-chevron" aria-hidden="true"></span>
                            </button>
                        </td>
                    </tr>
                    @if ($row['requires_review'] || ! $row['valid'] || !empty($row['email_warning']))
                        <tr role="row" class="roster-import-feedback">
                            <td role="cell" colspan="7">
                                @if (!empty($row['email_warning']))
                                    <p><strong>Shared or registered email.</strong> This warning allows import. If the address is still in use at sign-up, the member needs a different email and administrator review.</p>
                                @endif
                                @foreach ([...$row['errors'], ...$row['demographic_errors']] as $error)
                                    <p class="staff-roster-row-error">{{ $error }}</p>
                                @endforeach
                                @foreach ($row['review_reasons'] as $reason)
                                    <p>{{ $reason }}</p>
                                @endforeach
                                @if ($row['valid'] && $row['requires_review'])
                                    <label class="staff-roster-checkbox">
                                        <input type="checkbox" data-review-row value="{{ $rowNumber }}"
                                            @checked(in_array((string) $rowNumber, $reviewedRows, true))>
                                        I checked the records and confirmed this is a different person
                                    </label>
                                @endif
                            </td>
                        </tr>
                    @endif
                    <tr role="row" id="roster-csv-row-{{ $rowNumber }}" class="roster-import-details" hidden>
                        <td role="cell" colspan="7">
                            <dl>
                                @foreach ($detailFields as $key)
                                    <div class="roster-import-field-{{ $key }}">
                                        <dt>{{ $columns[$key] }}</dt>
                                        <dd>{{ $row['data'][$key] ?? '—' }}</dd>
                                    </div>
                                @endforeach
                            </dl>
                        </td>
                    </tr>
                </tbody>
            @endforeach
        </x-admin.record-table>

        <p class="admin-record-empty" data-roster-empty @if ($rowCount) hidden @endif>No rows match this view.</p>
        <footer class="staff-roster-footer roster-import-footer">
            <div class="roster-import-pagination">
                <p data-roster-count role="status">{{ number_format($rowCount) }} rows parsed</p>
                <button type="button" class="workspace-button workspace-button-secondary" data-roster-more hidden>Show more rows</button>
                <p data-roster-selection-hint aria-live="polite" hidden></p>
            </div>
            <div class="admin-record-actions">{{ $slot }}</div>
        </footer>
    </section>
</div>
