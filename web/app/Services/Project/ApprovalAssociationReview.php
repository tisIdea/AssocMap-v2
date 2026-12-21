<?php

namespace App\Services\Project;

use App\Services\ProjectApprovalExtraction;

final class ApprovalAssociationReview
{
    /** Only association records already authorized by the caller may appear in the selector. */
    public function beneficiaryMatches(array $document, array $authorized, ?array $registry = null): array
    {
        return array_values(array_map(function (array $record) use ($document, $authorized, $registry): array {
            [$status] = $this->match($record, $registry ?? $authorized, $document['beneficiaries'] ?? []);

            return ['id' => $record['id'], 'name' => $record['name'], 'match_status' => $status];
        }, $authorized));
    }

    /**
     * @param  array<array{id: string, name: string, acronym?: string}>  $authorized  Server-authorized records only.
     */
    public function forAssociation(array $document, array $authorized, string $selectedId, ?array $registry = null): array
    {
        $selected = array_values(array_filter($authorized, fn (array $row) => $row['id'] === $selectedId));
        if (count($selected) !== 1) {
            return ['status' => 'association_unavailable'];
        }
        $association = $selected[0];
        $beneficiaries = $document['beneficiaries'] ?? [];
        if (($document['status'] ?? null) !== 'suggestions_available') {
            return OpenDataLoaderPdf::manualReview($document['warnings'][0] ?? 'unsupported_document_layout');
        }

        [$status, $keys] = $this->match($association, $registry ?? $authorized, $beneficiaries);
        $metadata = array_intersect_key($document['metadata'], array_flip(['reference_number', 'program_year', 'issue_date', 'funding_agency']));
        $foreign = array_diff_key($beneficiaries, array_flip($keys));
        $metadata['reference_number'] = $this->safeText($metadata['reference_number'], $foreign);
        $metadata['funding_agency'] = $this->safeText($metadata['funding_agency'], $foreign);
        $metadata['missing_fields'] = array_keys(array_filter($metadata, fn ($value) => $value === null));
        $review = [
            'status' => 'manual_review',
            'association' => ['id' => $selectedId, 'name' => $association['name'], 'match_status' => $status],
            'document' => $metadata,
            'projects' => [],
            'warnings' => $document['warnings'],
        ];
        if ($keys === []) {
            $review['warnings'][] = 'select_beneficiary_manually';

            return $review;
        }

        $review['association']['acronym'] = $beneficiaries[$keys[0]]['acronym_conflict'] ?? false
            ? null : $beneficiaries[$keys[0]]['acronym'];
        $details = $document['beneficiary_details'][$keys[0]] ?? [];
        $components = $this->selectedComponents($document['components'], $keys);
        foreach ($this->groups($components, $details) as $ids) {
            $review['projects'][] = $this->project($components, $ids, $details, $foreign);
        }
        if (count($review['projects']) > 1 || count($details['related_components'] ?? []) > 1) {
            $review['warnings'][] = 'review_component_relationships';
        }
        if (in_array('suggestions_available', array_column($review['projects'], 'status'), true)) {
            $review['status'] = 'suggestions_available';
        }

        return $review;
    }

    public static function associationName(string $name): string
    {
        $name = str_replace(["'", '’'], '', mb_strtolower($name));

        return trim(preg_replace('/[^\pL\pN&]+/u', ' ', $name));
    }

    private function match(array $association, array $registry, array $beneficiaries): array
    {
        $name = self::associationName($association['name']);
        $sameName = array_filter($registry, fn (array $row) => self::associationName($row['name']) === $name);
        if (count($sameName) !== 1) {
            return ['ambiguous', []];
        }
        $exact = isset($beneficiaries[$name]) && ! $beneficiaries[$name]['acronym_only'];
        $verified = $this->acronym($association['acronym'] ?? '');
        $acronym = $verified ?: ($exact ? $beneficiaries[$name]['acronym'] : null);
        if ($acronym === null) {
            return $exact ? ['exact_name', [$name]] : ['unmatched', []];
        }
        $otherAssociations = array_filter($registry, fn (array $row) => $row['id'] !== $association['id']
            && $this->acronym($row['acronym'] ?? '') === $acronym);
        $aliases = array_filter($beneficiaries, fn (array $row) => ! ($row['acronym_conflict'] ?? false) && $row['acronym'] === $acronym);
        $fullNames = array_filter($aliases, fn (array $row) => ! $row['acronym_only']);
        if ($exact) {
            if (($beneficiaries[$name]['acronym_conflict'] ?? false) || $otherAssociations !== []
                || array_diff_key($fullNames, [$name => true]) !== [] || (! isset($fullNames[$name]) && $beneficiaries[$name]['acronym'] !== null)) {
                return ['exact_name', [$name]];
            }

            return ['exact_name', array_merge([$name], array_keys(array_filter($aliases, fn (array $row) => $row['acronym_only'])))];
        }
        if ($otherAssociations !== [] || count($fullNames) > 1 || count($aliases) > 1) {
            return ['ambiguous', []];
        }
        if ($aliases !== [] && reset($aliases)['acronym_only']) {
            return ['verified_acronym', array_keys($aliases)];
        }

        return ['unmatched', []];
    }

    private function acronym(string $value): ?string
    {
        $value = strtoupper(str_replace(['.', ' '], '', trim($value)));

        return preg_match('/^[A-Z][A-Z0-9]{1,15}$/D', $value) ? $value : null;
    }

    private function selectedComponents(array $components, array $keys): array
    {
        $selected = [];
        foreach ($components as $id => $component) {
            $members = array_intersect_key($component['members'], array_flip($keys));
            if ($members === []) {
                continue;
            }
            $component['member'] = reset($members);
            if (count($members) > 1) {
                $component['member']['units'] = null;
                $component['member']['lines'] = [];
                $component['member']['warnings'][] = 'review_multiple_beneficiary_entries';
            }
            unset($component['members']);
            $selected[$id] = $component;
        }

        return $selected;
    }

    private function groups(array $components, array $details): array
    {
        $remaining = $components;
        $groups = [];
        $explicit = $details['related_components'] ?? [];
        if (count($explicit) > 1) {
            return array_map(fn (string $id) => [$id], array_keys($remaining));
        }
        foreach ($explicit as $ids) {
            if (count($ids) > 1 && array_diff($ids, array_keys($remaining)) === []) {
                $groups[] = $ids;
                $remaining = array_diff_key($remaining, array_flip($ids));
            }
        }
        foreach ($remaining as $id => $component) {
            if (! isset($remaining[$id])) {
                continue;
            }
            $coverage = $component['coverage']['components'] ?? [];
            $covered = array_intersect_key($remaining, array_flip($coverage));
            if ($component['kind'] !== 'harvest_coverage' || $covered === []) {
                continue;
            }
            $roots = array_filter($covered, fn (array $entry) => $entry['kind'] !== 'production_inputs' && $entry['kind'] !== 'harvest_coverage');
            if (count($roots) === 1) {
                $group = [...array_keys($covered), $id];
                $groups[] = $group;
                $remaining = array_diff_key($remaining, array_flip($group));
            }
        }
        foreach (array_keys($remaining) as $id) {
            $groups[] = [$id];
        }

        return $groups;
    }

    private function project(array $components, array $ids, array $details, array $foreign): array
    {
        $project = [
            'components' => [], 'project_name' => null, 'commodity' => null, 'production_system' => null,
            'project_duration' => null, 'target_units' => null, 'production_unit' => null, 'source_pages' => [],
            'lines' => [], 'missing_fields' => [], 'warnings' => [], 'unsupported_commodities' => [],
        ];
        $detailsApply = count($components) === 1 || in_array($ids, $details['related_components'] ?? [], true);
        $units = $mentionedUnits = $commodities = $systems = [];
        foreach ($ids as $id) {
            $component = $components[$id];
            $member = $component['member'];
            $project['components'][] = ['id' => $id, 'kind' => $component['kind'], 'source_pages' => array_values(array_unique($member['source_pages']))];
            $project['source_pages'] = array_merge($project['source_pages'], $member['source_pages']);
            $project['warnings'] = array_merge($project['warnings'], $component['warnings'], $member['warnings']);
            if ($component['unsupported_commodity'] !== null) {
                $project['unsupported_commodities'][] = $component['unsupported_commodity'];
            }
            $commodities[] = $component['commodity'];
            $systems[] = $component['production_system'];
            $mentionedUnits[] = $member['units'];
            if (in_array($component['kind'], ['production_unit', 'existing_production'], true)) {
                $units[] = $member['units'];
            }
        }

        $project['commodity'] = $this->consistent($commodities, $detailsApply ? ($details['commodity'] ?? null) : null);
        if (! in_array($project['commodity'], ProjectApprovalExtraction::COMMODITIES, true)) {
            $project['commodity'] = null;
        }
        $project['production_system'] = $this->consistent($systems, $detailsApply ? ($details['production_system'] ?? null) : null);
        $project['target_units'] = count($units) === 1 ? $units[0] : null;
        if (count(array_unique(array_filter($mentionedUnits))) > 1) {
            $project['target_units'] = null;
            $project['warnings'][] = 'conflicting_beneficiary_units';
        }
        $project['production_unit'] = match (strtolower($project['production_system'] ?? '')) {
            'cage culture' => 'cage',
            'pond culture' => 'pond',
            default => null,
        };
        if ($detailsApply) {
            $project['project_name'] = $this->safeText($details['project_name'] ?? null, $foreign);
            $duration = $details['project_duration'] ?? '';
            $project['project_duration'] = preg_match('/^\d{1,4}\s+(?:days?|weeks?|months?|years?)$/iD', $duration) ? $duration : null;
            $project['source_pages'] = array_merge($project['source_pages'], $details['source_pages'] ?? []);
            foreach ($details['conflicting_fields'] ?? [] as $field) {
                $project[$field] = null;
                $project['warnings'][] = 'conflicting_project_details';
            }
        }
        if (count(array_filter($units)) > 1 || ($units === [] && count($ids) > 0)) {
            $project['warnings'][] = 'review_production_unit_count';
        }
        if ($project['unsupported_commodities'] !== []) {
            $project['warnings'][] = 'unsupported_commodity';
            $project['commodity'] = null;
        } else {
            $this->reviewLines($project, $components, $ids, $foreign);
        }
        foreach (['project_name', 'commodity', 'production_system', 'project_duration', 'target_units'] as $field) {
            if ($project[$field] === null) {
                $project['missing_fields'][] = $field;
            }
        }
        foreach ($project['lines'] as $line) {
            $project['source_pages'] = array_merge($project['source_pages'], $line['source_pages']);
        }
        $project['source_pages'] = array_values(array_unique($project['source_pages']));
        sort($project['source_pages']);
        $project['warnings'] = array_values(array_unique($project['warnings']));
        $project['status'] = in_array('documented', array_column($project['lines'], 'status'), true)
            ? 'suggestions_available' : 'manual_review';

        return $project;
    }

    private function reviewLines(array &$project, array $components, array $ids, array $foreign): void
    {
        foreach ($ids as $id) {
            $component = $components[$id];
            $individual = $component['member']['lines'];
            $shared = $component['shared_lines'];
            foreach ($individual + $shared + $component['budget_lines'] as $key => $line) {
                if ($this->safeText($line['item'], $foreign) === null) {
                    $project['warnings'][] = 'review_allocation_description';

                    continue;
                }
                $documented = isset($individual[$key]) || isset($shared[$key]);
                $warning = $line['warning'] ?? null;
                $quantity = $documented ? $line['quantity'] : null;
                if (isset($individual[$key], $shared[$key]) && ($individual[$key]['quantity'] !== $shared[$key]['quantity']
                    || $individual[$key]['unit'] !== $shared[$key]['unit'])) {
                    $quantity = null;
                    $warning = 'conflicting_allocation';
                }
                $unit = $this->safeText($line['unit'], $foreign);
                if ($unit === null) {
                    $warning ??= 'missing_unit';
                }
                $warning ??= $quantity === null ? 'missing_individual_quantity' : null;
                $suggestion = [
                    'item' => $line['item'], 'quantity' => $quantity, 'unit' => $unit,
                    'category' => $line['category'], 'stock_type' => $line['stock_type'],
                    'free_of_charge' => $documented && ($component['budget_lines'][$key]['unit_price'] ?? null) === '0.00' ? true : null,
                    'source_allocation' => $line['source_allocation'], 'source_pages' => $line['source_pages'],
                    'status' => $quantity !== null && $unit !== null && $warning !== 'conflicting_allocation' ? 'documented' : 'unresolved',
                    'warning' => $warning,
                ];
                $this->addSuggestion($project, $suggestion);
            }
        }
        $project['lines'] = array_values($project['lines']);
    }

    private function addSuggestion(array &$project, array $suggestion): void
    {
        $key = ApprovalAllocationTables::itemKey($suggestion['item']);
        if (isset($project['lines'][$key])) {
            $prior = &$project['lines'][$key];
            // Repeated inputs across components require a reviewer to distinguish supplements from overlap.
            $prior['source_allocation'] .= ' + '.$suggestion['source_allocation'];
            $prior['source_pages'] = array_values(array_unique(array_merge($prior['source_pages'], $suggestion['source_pages'])));
            $prior['quantity'] = null;
            $prior['status'] = 'unresolved';
            $prior['warning'] = 'review_overlapping_allocations';
        } else {
            $project['lines'][$key] = $suggestion;
        }
        if ($project['lines'][$key]['warning'] !== null) {
            $project['warnings'][] = $project['lines'][$key]['warning'];
        }
    }

    private function consistent(array $values, ?string $explicit): ?string
    {
        $values[] = $explicit;
        $distinct = [];
        foreach (array_filter($values) as $value) {
            $distinct[strtolower($value)] = $value;
        }

        return count($distinct) === 1 ? reset($distinct) : null;
    }

    private function safeText(?string $text, array $foreign): ?string
    {
        if ($text === null) {
            return null;
        }
        $normalized = ' '.self::associationName($text).' ';
        foreach ($foreign as $beneficiary) {
            if (str_contains($normalized, ' '.self::associationName($beneficiary['name']).' ')
                || ($beneficiary['acronym'] !== null && preg_match('/\('.preg_quote($beneficiary['acronym'], '/').'\)/i', $text))) {
                return null;
            }
        }

        return $text;
    }
}
