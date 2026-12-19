<?php

// Checks uploaded member rosters and flags records that need review.

namespace App\Services;

use App\Models\AssociationPosition;
use App\Models\Membership;
use App\Models\OfficerTerm;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class AssociationRosterService
{
    private const IDENTITY_COLUMNS = [
        'first_name' => 'First name',
        'middle_name' => 'Middle name',
        'last_name' => 'Last name',
        'suffix' => 'Suffix',
        'rsbsa_number' => 'RSBSA number',
        'fishr_number' => 'FishR number',
    ];

    public const COLUMNS = [...self::IDENTITY_COLUMNS, ...MembershipContactService::COLUMNS, ...MembershipDemographics::COLUMNS, 'position' => 'Position'];

    public function parse(string $path, ?string $associationId = null): array
    {
        if (! is_readable($path)) {
            throw ValidationException::withMessages(['members_csv' => 'The CSV could not be read.']);
        }

        $stream = fopen($path, 'r');
        if ($stream === false) {
            throw ValidationException::withMessages(['members_csv' => 'The CSV could not be read.']);
        }

        try {
            $header = $this->validateHeader($stream);

            return $this->refreshReview($this->readRows($stream, $header), $associationId);
        } finally {
            fclose($stream);
        }
    }

    public function approvedMembers(array $rows, array $approvedRows, array $reviewedRows, string $approvalDate, ?string $associationId = null): array
    {
        $approved = array_map('strval', $approvedRows);
        $reviewed = array_map('strval', $reviewedRows);
        if (count($approved) !== count(array_unique($approved))) {
            throw ValidationException::withMessages(['approved_rows' => 'Approve each CSV row only once.']);
        }

        // Validate the entire file again inside the transaction, including unselected rows.
        $rows = $this->analyze($rows, $approvalDate, $associationId);
        $errors = [];
        foreach ($rows as $row) {
            foreach ([...$row['errors'], ...$row['demographic_errors']] as $error) {
                $errors['rows.'.$row['row']][] = 'Row '.$row['row'].': '.$error;
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $selected = $this->selectValidPreviewRows($rows, $approved);
        $this->requireReviewablePreviewRows($rows, $reviewed);

        foreach ($selected as $row) {
            $this->requireConfirmedReview($row, $reviewed);
        }
        $rejectedSelections = array_filter($rows, fn (array $row) => in_array((string) $row['row'], $approved, true));
        $this->requireMinimumRoster($selected, $rows);

        return ['members' => $selected, 'position_errors' => array_merge(...array_column($rejectedSelections, 'position_errors'))];
    }

    public function refreshReview(array $rows, ?string $associationId = null): array
    {
        return array_map(function (array $row): array {
            $row['errors'] = [...$row['errors'], ...$row['position_errors']];
            if ($row['position_code'] !== null) {
                $row['data']['position'] = AssociationPosition::from($row['position_code'])->label();
            }

            return $row;
        }, $this->analyze($rows, now('Asia/Manila')->toDateString(), $associationId));
    }

    public function correctDemographics(array $rows, int $rowNumber, array $correction, ?string $associationId = null): array
    {
        $index = array_search($rowNumber, array_column($rows, 'row'), true);
        if ($index === false) {
            throw ValidationException::withMessages(['correction_row' => 'Select a CSV row from the current preview.']);
        }

        $rows[$index]['data']['birth_date'] = $correction['birth_date'] ?? null;
        $rows[$index]['data']['sex'] = $correction['sex'] ?? null;

        return $this->refreshReview($rows, $associationId);
    }

    /**
     * @param  resource  $stream
     */
    private function validateHeader($stream): array
    {
        $header = fgetcsv($stream, 0, ',', '"', '');
        $header = $this->removeHeaderBom($header);

        if (! $this->matchesRosterTemplate($header)) {
            throw ValidationException::withMessages([
                'members_csv' => 'Keep the original five CSV headings in order. Follow the template order for suffix and profile columns. Include position at most once. A blank position means Member.',
            ]);
        }

        return $header;
    }

    private function matchesRosterTemplate(array|false $header): bool
    {
        if ($header === false) {
            return false;
        }

        $requiredColumns = array_keys(array_diff_key(self::IDENTITY_COLUMNS, ['suffix' => true]));
        $headerWithoutSuffix = array_values(array_diff($header, ['suffix']));
        if (array_slice($headerWithoutSuffix, 0, count($requiredColumns)) !== $requiredColumns) {
            return false;
        }

        if (count($header) !== count(array_unique($header, SORT_REGULAR))) {
            return false;
        }
        $header = array_values(array_diff($header, ['position']));
        $columnsInTemplateOrder = array_values(array_intersect(array_keys(self::COLUMNS), $header));

        return $header === $columnsInTemplateOrder;
    }

    private function removeHeaderBom(array|false $header): array|false
    {
        if ($header === false) {
            return $header;
        }

        if (! isset($header[0])) {
            return $header;
        }

        if (str_starts_with($header[0], "\xEF\xBB\xBF")) {
            $header[0] = substr($header[0], 3);
        }

        return $header;
    }

    /**
     * @param  resource  $stream
     */
    private function readRows($stream, array $header): array
    {
        $rows = [];
        $rowNumber = 1;
        while (($values = fgetcsv($stream, 0, ',', '"', '')) !== false) {
            $rowNumber++;
            if ($rowNumber > 1001) {
                throw ValidationException::withMessages(['members_csv' => 'Upload at most 1,000 CSV rows.']);
            }
            if ($this->isBlankRow($values)) {
                continue;
            }

            $rows[] = $this->parseRow($values, $header, $rowNumber);
        }

        return $rows;
    }

    private function isBlankRow(array $values): bool
    {
        return count(array_filter($values, fn ($value) => trim((string) $value) !== '')) === 0;
    }

    private function parseRow(array $values, array $header, int $rowNumber): array
    {
        $errors = [];
        if (count($values) !== count($header)) {
            $errors[] = 'The row must have the same number of columns as the header.';
        }

        $data = [];
        foreach ($header as $index => $key) {
            $value = (string) ($values[$index] ?? '');
            if (! mb_check_encoding($value, 'UTF-8')) {
                $errors[] = 'Use UTF-8 text.';
                $value = '';
            }
            $data[$key] = trim($value);
        }

        return ['row' => $rowNumber, 'data' => $data, 'input_errors' => $errors];
    }

    private function selectValidPreviewRows(array $rows, array $approved): array
    {
        $indexed = array_column($rows, null, 'row');
        $selected = [];
        foreach ($approved as $rowNumber) {
            $row = $indexed[$rowNumber] ?? null;
            if (! empty($row['position_errors'])) {
                continue;
            }
            if (! ($row['valid'] ?? false)) {
                throw ValidationException::withMessages(['approved_rows' => 'Only valid, nonduplicate preview rows can be approved.']);
            }
            $selected[] = $row;
        }

        return $selected;
    }

    private function requireConfirmedReview(array $row, array $reviewed): void
    {
        if (! $row['requires_review']) {
            return;
        }

        if (! in_array((string) $row['row'], $reviewed, true)) {
            throw ValidationException::withMessages([
                'reviewed_rows' => 'Confirm distinct identity and any cross-association membership for row '.$row['row'].'.',
            ]);
        }
    }

    private function requireReviewablePreviewRows(array $rows, array $reviewed): void
    {
        $reviewable = array_filter($rows, fn (array $row) => $row['requires_review']);
        if (array_diff($reviewed, array_column($reviewable, 'row')) !== []) {
            throw ValidationException::withMessages(['reviewed_rows' => 'Confirm only valid rows flagged for review in the current preview.']);
        }
    }

    private function requireMinimumRoster(array $members, array $rows): void
    {
        if (count($members) >= 15) {
            return;
        }

        $errors = ['approved_rows' => 'At least 15 distinct, valid, reviewed members are required.'];
        foreach ($rows as $row) {
            if ($row['position_errors'] !== []) {
                $errors['rows.'.$row['row']] = $row['position_errors'];
            }
        }

        throw ValidationException::withMessages($errors);
    }

    private function analyze(array $rows, string $approvalDate, ?string $associationId): array
    {
        $rules = $this->validationRules();
        $demographicRules = MembershipDemographics::approvalRules($approvalDate);
        $rows = array_map(fn (array $row) => $this->normalizeRow($row, $rules, $demographicRules), $rows);
        $rows = $this->reviewActivationIdentities($rows, $associationId, $approvalDate);
        $positions = array_count_values(array_filter(array_column($rows, 'position_code')));
        $occupied = $this->occupiedPositions($positions, $associationId, $approvalDate);
        $rows = array_map(fn (array $row) => $this->reviewPosition($row, $positions, $occupied), $rows);
        $identifierCounts = [
            'rsbsa_number' => $this->identifierCounts($rows, 'rsbsa_number'),
            'fishr_number' => $this->identifierCounts($rows, 'fishr_number'),
        ];
        // Matching names and registry numbers are reviewed differently.
        $nameCounts = array_count_values(array_map(fn (array $row) => $this->nameKey($row['data']), $rows));
        $matches = $this->existingMatches($rows);

        return array_map(
            fn (array $row) => $this->reviewRow($row, $identifierCounts, $nameCounts, $matches),
            $rows,
        );
    }

    private function reviewActivationIdentities(array $rows, ?string $associationId, string $approvalDate): array
    {
        $identity = static fn (array $data): string => \App\Support\RosterIdentity::key($data).'|'.($data['birth_date'] ?? '');
        $counts = array_count_values(array_map(fn (array $row) => $identity($row['data']), $rows));
        $keys = array_map(fn (string $key) => explode('|', $key, 2)[0], array_keys($counts));
        $existing = $associationId === null ? [] : Membership::query()
            ->where('association_id', $associationId)
            ->where(fn ($query) => $query->whereNull('ended_on')->orWhere('ended_on', '>', $approvalDate))
            ->whereIn('identity_key', array_values(array_unique($keys)))
            ->get(['identity_key', 'birth_date'])
            ->mapWithKeys(fn (Membership $member) => [$member->identity_key.'|'.$member->birth_date?->toDateString() => true])
            ->all();

        return array_map(function (array $row) use ($identity, $counts, $existing): array {
            $key = $identity($row['data']);
            if (! empty($row['data']['birth_date']) && ($counts[$key] > 1 || isset($existing[$key]))) {
                $row['errors'][] = 'This name, suffix and birthdate duplicate a roster identity.';
            }

            return $row;
        }, $rows);
    }

    private function validationRules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:255', 'not_regex:/[\x00-\x1F\x7F]/u'],
            'middle_name' => ['nullable', 'string', 'max:255', 'not_regex:/[\x00-\x1F\x7F]/u'],
            'last_name' => ['required', 'string', 'max:255', 'not_regex:/[\x00-\x1F\x7F]/u'],
            'suffix' => ['nullable', 'string', 'max:30', 'not_regex:/[\x00-\x1F\x7F]/u'],
            'rsbsa_number' => ['nullable', 'string', 'max:100', 'not_regex:/[\x00-\x1F\x7F]/u'],
            'fishr_number' => ['nullable', 'string', 'max:100', 'not_regex:/[\x00-\x1F\x7F]/u'],
        ] + MembershipContactService::rules();
    }

    private function normalizeRow(array $row, array $rules, array $demographicRules): array
    {
        foreach (['first_name', 'middle_name', 'last_name'] as $key) {
            $row['data'][$key] = preg_replace('/\s+/u', ' ', trim((string) ($row['data'][$key] ?? '')));
        }
        $nullableColumns = [
            'middle_name', 'suffix', 'rsbsa_number', 'fishr_number',
            ...array_keys(MembershipContactService::COLUMNS),
            ...array_keys(MembershipDemographics::COLUMNS),
        ];
        foreach ($nullableColumns as $key) {
            $value = trim((string) ($row['data'][$key] ?? ''));
            $row['data'][$key] = $value === '' ? null : $value;
        }

        $validator = Validator::make($row['data'], $rules, MembershipContactService::MESSAGES);
        $row['input_errors'] ??= $row['errors'] ?? [];
        $row['errors'] = array_values(array_unique(array_merge($row['input_errors'], $validator->errors()->all())));
        // Recheck demographic errors so a corrected birth date or sex can clear them.
        $row['demographic_errors'] = Validator::make($row['data'], $demographicRules, MembershipDemographics::APPROVAL_MESSAGES)
            ->errors()->all();
        $row['data'] = $this->boundPreviewValues($row['data']);
        $row['position_code'] = AssociationPosition::fromCsv($row['data']['position'] ?? '')?->value;
        $row['position_errors'] = [];
        $row['review_reasons'] = [];

        return $row;
    }

    private function occupiedPositions(array $positions, ?string $associationId, string $date): array
    {
        $officerCodes = array_values(array_intersect(AssociationPosition::OFFICER_CODES, array_keys($positions)));
        if ($associationId === null || $officerCodes === []) {
            return [];
        }

        $roster = Membership::query()->where('memberships.association_id', $associationId)
            ->where(fn ($members) => $members->whereNull('ended_on')->orWhere('ended_on', '>', $date));
        $roles = (clone $roster)->join('association_roles', 'association_roles.id', '=', 'memberships.association_role_id')
            ->whereIn('association_roles.code', $officerCodes)->select('association_roles.code');
        $legacy = $roster->where('association_role_set', false)
            ->where('association_role_id', AssociationPosition::Member->id())
            ->whereIn('memberships.position', $officerCodes)->whereDoesntHave('officerTerms', fn ($terms) => $terms
                ->whereColumn('officer_terms.association_id', 'memberships.association_id')
                ->whereColumn('officer_terms.position', 'memberships.position'))
            ->select('memberships.position');
        $terms = OfficerTerm::query()->where('association_id', $associationId)->whereIn('position', $officerCodes)
            ->where(fn ($terms) => $terms->whereNull('ends_on')->orWhere(fn ($dated) => $dated
                ->where('ends_on', '>', $date)->whereColumn('ends_on', '>', 'starts_on')))
            ->select('position');

        return $roles->union($legacy)->union($terms)->pluck('code')->all();
    }

    private function reviewPosition(array $row, array $counts, array $occupied): array
    {
        $code = $row['position_code'];
        $rowNumber = $row['row'];
        if ($code === null) {
            $value = mb_substr($row['data']['position'], 0, 80);
            $row['position_errors'][] = "Row {$rowNumber}: Unknown position '{$value}'. Use President, Vice President, Secretary, Treasurer, or Member.";

            return $row;
        }
        if ($code === AssociationPosition::Member->value) {
            return $row;
        }
        $label = AssociationPosition::from($code)->label();
        // Reject every duplicate so CSV order cannot decide who gets the officer position.
        if ($counts[$code] > 1) {
            $row['position_errors'][] = "Row {$rowNumber}: {$label} is repeated in this file.";
        }
        if (in_array($code, $occupied, true)) {
            $row['position_errors'][] = "Row {$rowNumber}: {$label} already has a current or scheduled holder in this association.";
        }

        return $row;
    }

    private function boundPreviewValues(array $data): array
    {
        // Bound the preview and encrypted draft even for an invalid overlong row.
        foreach ($data as $key => $value) {
            if ($value === null) {
                continue;
            }

            $limit = MembershipContactService::LIMITS[$key] ?? match ($key) {
                'rsbsa_number', 'fishr_number' => 100,
                default => 255,
            };
            if ($key === 'position' && mb_strlen($value) > $limit) {
                $data[$key] = mb_substr($value, 0, $limit - 1).'…';

                continue;
            }
            $data[$key] = mb_substr($value, 0, $limit);
        }

        return $data;
    }

    private function identifierCounts(array $rows, string $key): array
    {
        return array_count_values(array_filter(
            array_column(array_column($rows, 'data'), $key),
            fn ($value) => $value !== null,
        ));
    }

    private function reviewRow(array $row, array $identifierCounts, array $nameCounts, array $matches): array
    {
        foreach ($identifierCounts as $key => $counts) {
            $row = $this->reviewIdentifier($row, $key, $counts, $matches[$key]);
        }

        $name = $this->nameKey($row['data']);
        if ($this->hasMatchingName($name, $nameCounts, $matches['names'])) {
            $row['review_reasons'][] = 'Matching first and last names found. Confirm this is a distinct person; names alone do not prove duplication.';
        }

        $row['requires_review'] = $row['review_reasons'] !== [];
        $row['valid'] = $row['errors'] === [] && $row['demographic_errors'] === [] && $row['position_errors'] === [];

        return $row;
    }

    private function reviewIdentifier(array $row, string $key, array $counts, array $matches): array
    {
        $identifier = $row['data'][$key];
        if ($identifier === null) {
            return $row;
        }

        if (($counts[$identifier] ?? 0) > 1) {
            $row['errors'][] = self::COLUMNS[$key].' is repeated within this roster. Correct the CSV.';
        }
        if (isset($matches[$identifier])) {
            $associations = implode(', ', array_unique($matches[$identifier]));
            $row['review_reasons'][] = self::COLUMNS[$key].' appears in '.$associations.'. Confirm membership in both associations.';
        }

        return $row;
    }

    private function hasMatchingName(string $name, array $counts, array $matches): bool
    {
        if (($counts[$name] ?? 0) > 1) {
            return true;
        }

        return isset($matches[$name]);
    }

    private function existingMatches(array $rows): array
    {
        $matches = ['rsbsa_number' => [], 'fishr_number' => [], 'names' => []];
        if ($rows === []) {
            return $matches;
        }

        foreach ($this->matchingMemberships($rows) as $member) {
            foreach (['rsbsa_number', 'fishr_number'] as $key) {
                if ($member->$key === null) {
                    continue;
                }

                $matches[$key][$member->$key][] = $member->association?->name ?? 'another association';
            }
            $matches['names'][$this->nameKey($member->getAttributes())] = true;
        }

        return $matches;
    }

    private function matchingMemberships(array $rows): Collection
    {
        $data = array_column($rows, 'data');
        $rsbsa = array_values(array_unique(array_filter(array_column($data, 'rsbsa_number'), fn ($value) => $value !== null)));
        $fishr = array_values(array_unique(array_filter(array_column($data, 'fishr_number'), fn ($value) => $value !== null)));
        $names = array_values(array_unique(array_map(fn (array $row) => $this->nameKey($row), $data)));

        return Membership::query()->select('association_id', 'first_name', 'last_name', 'rsbsa_number', 'fishr_number')
            ->with('association:id,name')
            ->where(function ($query) use ($rsbsa, $fishr, $names) {
                $query->whereIn('rsbsa_number', $rsbsa)->orWhereIn('fishr_number', $fishr)
                    ->orWhereIn(DB::raw("LOWER(TRIM(first_name)) || '|' || LOWER(TRIM(last_name))"), $names);
            })->get();
    }

    private function nameKey(array $data): string
    {
        return mb_strtolower(trim((string) $data['first_name'])).'|'.mb_strtolower(trim((string) $data['last_name']));
    }
}
