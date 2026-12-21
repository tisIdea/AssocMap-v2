<?php

namespace App\Services\Project;

use App\Services\ProjectApprovalExtraction;
use Illuminate\Support\Str;
use JsonException;
use UnexpectedValueException;

final class ApprovalDocumentParser
{
    private const SECTIONS = [
        'description' => 'description of the project|project description',
        'activities' => 'time\s*table of activities',
        'budget' => 'budgetary requirements|bill of materials|production costs(?:\s*/\s*operating expenses)?',
        'financial_summary' => 'summary of financial requirements',
        'beneficiaries' => 'breakdown of beneficiaries per project|individual allocation schedules?',
        'approval_record' => 'approval record',
    ];

    public function parse(string $json): array
    {
        try {
            $layout = (new OpenDataLoaderLayout)->decode($json);
        } catch (JsonException) {
            return OpenDataLoaderPdf::manualReview('invalid_extraction_json');
        } catch (UnexpectedValueException) {
            return OpenDataLoaderPdf::manualReview('page_limit_exceeded');
        }

        $blocks = $layout['blocks'];
        $tableCount = count(array_column($blocks, 'rows'));
        if (array_column($blocks, 'text') === []) {
            return OpenDataLoaderPdf::manualReview('no_readable_text');
        }

        $document = [
            'status' => 'suggestions_available',
            'metadata' => $this->metadata($blocks),
            'pages' => $layout['pages'],
            'tables_detected' => $tableCount,
            'sections' => [],
            'components' => [],
            'beneficiaries' => [],
            'beneficiary_details' => [],
            'warnings' => [],
        ];
        $this->readBlocks($blocks, $document);
        (new ApprovalScheduleNarrative)->apply($document);
        $this->finish($document);

        return $document;
    }

    private function metadata(array $blocks): array
    {
        $labels = [
            'project_title' => 'project (?:title|name)',
            'funding_agency' => 'funding agency',
            'proponents' => 'proponents?(?:\s*/\s*beneficiaries)?',
            'planned_budget' => 'budgetary requirements|total budget',
            'program_year' => 'program year',
            'reference_number' => 'approval reference(?: number)?',
            'issue_date' => 'issue date',
        ];
        $metadata = ['source_pages' => [], 'missing_fields' => [], 'conflicting_fields' => []];
        $front = [];
        foreach ($blocks as $block) {
            if (! isset($block['text'])) {
                continue;
            }
            if (preg_match('/^\s*[IVXLCDM]+\.\s+(?:rationale|objectives|description|time\s*table)\b/i', $block['text'])) {
                break;
            }
            $front[] = $block;
        }
        $prefix = '(?:[IVXLCDM]+\.\s*)?';
        $anyLabel = implode('|', $labels);
        foreach ($labels as $field => $pattern) {
            $values = [];
            foreach ($front as $index => $block) {
                $text = $block['text'];
                if (preg_match('~\A\s*'.$prefix.'(?:'.$pattern.')\s*:?\s*\z~iu', $text)) {
                    $following = $front[$index + 1] ?? null;
                    if ($following === null || preg_match('~^\s*(?:'.$prefix.'(?:'.$anyLabel.')\b|[IVXLCDM]+\.)~iu', $following['text'])) {
                        continue;
                    }
                    $text = rtrim($text, ": \n\r\t").': '.$following['text'];
                    $block['page'] = $following['page'];
                }
                preg_match_all('~(?:^|\R)\h*'.$prefix.'(?:'.$pattern.')\h*:\h*(.*?)(?=\R\h*'.$prefix.'(?:'.$anyLabel.')\h*:|\z)~isu', $text, $matches);
                foreach ($matches[1] as $raw) {
                    $value = $this->metadataValue($field, Str::squish($raw));
                    if ($value !== null) {
                        $values['#'.$value] = ['value' => $value, 'page' => $block['page']];
                    }
                }
            }
            $single = count($values) === 1 ? reset($values) : null;
            $metadata[$field] = $single === null ? null : ($field === 'program_year' ? (int) $single['value'] : $single['value']);
            if ($metadata[$field] !== null) {
                $metadata['source_pages'][$field] = [$single['page']];
            } else {
                $metadata[count($values) > 1 ? 'conflicting_fields' : 'missing_fields'][] = $field;
            }
        }

        return $metadata;
    }

    private function metadataValue(string $field, string $value): ?string
    {
        return match ($field) {
            'planned_budget' => ApprovalAllocationTables::decimal($value, 2),
            'program_year' => preg_match('/^[1-9]\d{3}$/D', $value) ? $value : null,
            'issue_date' => $this->issueDate($value),
            'reference_number' => preg_match('/^[\pL\d][\pL\d .\/-]{0,99}$/uD', $value) ? $value : null,
            default => $value !== '' && mb_strlen($value) <= 500 ? $value : null,
        };
    }

    private function issueDate(string $value): ?string
    {
        foreach (['Y-m-d', 'j F Y', 'd F Y', 'F j, Y'] as $format) {
            $date = \DateTimeImmutable::createFromFormat('!'.$format, $value);
            if ($date !== false && strcasecmp($date->format($format), $value) === 0) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }

    private function readBlocks(array $blocks, array &$document): void
    {
        $section = $component = null;
        $tables = new ApprovalAllocationTables;
        foreach ($blocks as $block) {
            $page = $block['page'];
            if (isset($block['rows'])) {
                $this->readTable($block['rows'], $page, $section, $component, $tables, $document);

                continue;
            }
            $text = Str::squish($block['text']);
            $nextSection = $this->section($text);
            if ($nextSection !== null) {
                if ($section !== $nextSection) {
                    $component = null;
                }
                $section = $nextSection;
                $document['sections'][$section][] = $page;
                $this->recordSubsection($document, $text, $page);

                continue;
            }
            if (! in_array($section, ['budget', 'beneficiaries'], true)) {
                continue;
            }
            if (preg_match('/^([A-Z])\.\s+(.{3,200})$/iu', $text, $heading)) {
                $component = strtoupper($heading[1]);
                $this->recordHeading($document, $component, $heading[2], $section, $page);
                $this->recordSubsection($document, $heading[2], $page);

                continue;
            }
            if ($section === 'beneficiaries' && $component !== null && preg_match('/(?:\.{3,}|…+)\s*[-–—]?\s*(.+)$/u', $text, $quantity, PREG_OFFSET_CAPTURE)) {
                $name = substr($text, 0, $quantity[0][1]);
                $this->addBeneficiary($document, $component, $name, $this->unitCount($quantity[1][0]), $page);

                continue;
            }
            $document['narrative'][] = compact('section', 'component', 'page', 'text');
        }
    }

    private function section(string $text): ?string
    {
        foreach (self::SECTIONS as $section => $pattern) {
            if (preg_match('~^[IVXLCDM]+\.\s+(?:'.$pattern.')\b~iu', $text)
                || preg_match('~^(?:'.$pattern.')\s*(?:\(continued\))?$~iuD', $text)) {
                return $section;
            }
        }

        return preg_match('/^(?:[IVXLCDM]{2,}\.\s+[A-Z]|[IVXLCDM]+\.\s+(?:rationale|objectives)\b)/i', $text) ? 'other' : null;
    }

    private function recordHeading(array &$document, string $id, string $heading, string $section, int $page): void
    {
        $component = &$document['components'][$id];
        $component ??= [
            'id' => $id, 'title' => $heading, 'source_pages' => [], 'document_units' => null,
            'commodity' => null, 'unsupported_commodity' => null, 'production_system' => null,
            'budget_lines' => [], 'shared_lines' => [], 'members' => [], 'schedule_totals' => [],
            'warnings' => [], 'kind' => null,
        ];
        if ($section === 'budget') {
            $component['title'] = $heading;
        }
        $component['source_pages'][] = $page;
        $this->recordUnits($component, $this->unitCount($heading));
        foreach (array_merge(ProjectApprovalExtraction::COMMODITIES, ['Siganid', 'Garungan']) as $commodity) {
            if (preg_match('/\b'.preg_quote($commodity, '/').'\b/i', $heading)) {
                $field = in_array($commodity, ProjectApprovalExtraction::COMMODITIES, true) ? 'commodity' : 'unsupported_commodity';
                if ($component[$field] !== null && $component[$field] !== $commodity) {
                    $component['warnings'][] = 'conflicting_commodity';
                }
                $component[$field] = $commodity;
            }
        }
        if (preg_match('/\bcages?\b/i', $heading)) {
            $component['production_system'] = 'Cage culture';
        } elseif (preg_match('/\bponds?\b/i', $heading)) {
            $component['production_system'] = 'Pond culture';
        }
        $component['kind'] ??= match (true) {
            preg_match('/\bharvest(?:ing)?\b/i', $heading) === 1 => 'harvest_coverage',
            preg_match('/\bexisting\b/i', $heading) === 1 => 'existing_production',
            preg_match('/^(?:production (?:inputs|costs)|feeds? for)\b/i', $heading) === 1 => 'production_inputs',
            default => 'production_unit',
        };
    }

    private function recordUnits(array &$component, ?string $quantity): void
    {
        if ($quantity === null || in_array('conflicting_component_units', $component['warnings'], true)) {
            return;
        }
        if ($component['document_units'] !== null && $component['document_units'] !== $quantity) {
            $component['warnings'][] = 'conflicting_component_units';
            $quantity = null;
        }
        $component['document_units'] = $quantity;
    }

    private function readTable(array $rows, int $page, ?string $section, ?string $component, ApprovalAllocationTables $tables, array &$document): void
    {
        if ($section === 'financial_summary') {
            foreach ($rows as $row) {
                $cells = $row['cells'];
                if (ApprovalAllocationTables::total($cells[1] ?? '')) {
                    $document['financial_summary_budget'] = ApprovalAllocationTables::decimal($cells[2] ?? '', 2);
                }
            }

            return;
        }
        if ($component === null || ! isset($document['components'][$component])) {
            return;
        }
        $entry = &$document['components'][$component];
        $columns = ($entry['table_page'][$section] ?? null) === $page - 1 ? ($entry['table_columns'][$section] ?? []) : [];
        $labels = $entry['table_labels'][$section] ?? [];
        foreach ($rows as $row) {
            if ($row['heading'] !== null) {
                $this->recordUnits($entry, $this->unitCount($row['heading']));
                $this->recordSubsection($document, $row['heading'], $page);

                continue;
            }
            $cells = $row['cells'];
            $header = $tables->columns($cells);
            if (isset($header['beneficiary']) || (isset($header['item']) && (isset($header['quantity']) || isset($header['per_beneficiary'])))) {
                $columns = $header;
                $labels = $cells;
                if (isset($header['beneficiary'])) {
                    $document['sections']['allocation_schedules'][] = $page;
                }

                continue;
            }
            if (isset($columns['beneficiary'])) {
                $this->allocationRow($document, $component, $cells, $columns, $labels, $page);
            } elseif (isset($columns['item'])) {
                $this->budgetRow($entry, $tables->input($cells, $columns, $component, $page), isset($columns['per_beneficiary']));
            }
        }
        if ($columns !== []) {
            $entry['source_pages'][] = $page;
            $entry['table_columns'][$section] = $columns;
            $entry['table_labels'][$section] = $labels;
            $entry['table_page'][$section] = $page;
        }
    }

    private function recordSubsection(array &$document, string $text, int $page): void
    {
        if (preg_match('/\bbill of materials\b/i', $text)) {
            $document['sections']['bill_of_materials'][] = $page;
        }
        if (preg_match('/\b(?:production costs|operating expenses)\b/i', $text)) {
            $document['sections']['production_costs'][] = $page;
        }
    }

    private function budgetRow(array &$entry, ?array $line, bool $shared): void
    {
        if ($line === null) {
            return;
        }
        $target = $shared ? 'shared_lines' : 'budget_lines';
        $key = ApprovalAllocationTables::itemKey($line['item']);
        $entry[$target][$key] = self::mergeLine($entry[$target][$key] ?? null, $line);
    }

    private function allocationRow(array &$document, string $component, array $cells, array $columns, array $labels, int $page): void
    {
        $name = $cells[$columns['beneficiary']] ?? '';
        if (ApprovalAllocationTables::total($name)) {
            foreach ($this->wideItems($document['components'][$component], $labels, $columns['beneficiary']) as $index => $line) {
                $document['components'][$component]['schedule_totals'][ApprovalAllocationTables::itemKey($line['item'])]
                    = ApprovalAllocationTables::decimal($cells[$index] ?? '');
            }

            return;
        }
        $units = ApprovalAllocationTables::decimal($cells[$columns['production_units'] ?? 0] ?? '');
        $beneficiary = $this->addBeneficiary($document, $component, $name, $units, $page, allowAcronym: true);
        if ($beneficiary === null) {
            return;
        }
        $entry = &$document['components'][$component];
        if (isset($columns['item'])) {
            $line = (new ApprovalAllocationTables)->input($cells, $columns, $component, $page);
            if ($line !== null) {
                self::recordLine($entry['members'][$beneficiary], $line);
            }

            return;
        }
        foreach ($this->wideItems($entry, $labels, $columns['beneficiary']) as $index => $item) {
            self::recordLine($entry['members'][$beneficiary], ApprovalAllocationTables::line(
                $item['item'], $cells[$index] ?? '', $item['unit'], $component, $page,
            ));
        }
    }

    private function wideItems(array $entry, array $labels, int $beneficiaryColumn): array
    {
        $items = [];
        foreach ($labels as $index => $label) {
            if ($index === $beneficiaryColumn) {
                continue;
            }
            $key = ApprovalAllocationTables::itemKey($label);
            $budget = $entry['budget_lines'][$key] ?? null;
            preg_match('/^(.*?)\s*\(([^)]+)\)$/u', $label, $measurement);
            $unit = (isset($measurement[2]) ? ApprovalAllocationTables::unit($measurement[2]) : null) ?? ($budget['unit'] ?? null);
            if ($budget !== null || isset($measurement[1])) {
                $items[$index] = ['item' => $budget['item'] ?? trim($measurement[1]), 'unit' => $unit];
            }
        }

        return $items;
    }

    private function addBeneficiary(array &$document, string $component, string $name, ?string $units, int $page, bool $allowAcronym = false): ?string
    {
        $name = ltrim(Str::squish($name), "*• \t");
        $acronym = null;
        if (preg_match('/^(.+?)\s*\(([A-Z][A-Z0-9.]{1,15})\)$/iu', $name, $parts)) {
            [, $name, $acronym] = $parts;
            $acronym = strtoupper(str_replace('.', '', $acronym));
        }
        $acronymOnly = $allowAcronym && preg_match('/^(?:[A-Z]\.?){2,15}$/D', $name);
        if (! $acronymOnly && (! preg_match('/^\pL[\pL\pN .,&’\'()\/-]{2,199}$/uD', $name)
            || ! preg_match('/\b(?:association|cooperative|organization|organisation|group|beneficiaries)\b/iu', $name))) {
            return null;
        }
        $key = ApprovalAssociationReview::associationName($name);
        $document['beneficiaries'][$key] ??= ['name' => $name, 'acronym' => null, 'acronym_only' => (bool) $acronymOnly];
        $beneficiary = &$document['beneficiaries'][$key];
        if ($acronym !== null && $beneficiary['acronym'] !== null && $acronym !== $beneficiary['acronym']) {
            $beneficiary['acronym_conflict'] = true;
        }
        $beneficiary['acronym'] ??= $acronymOnly ? strtoupper(str_replace('.', '', $name)) : $acronym;
        $member = &$document['components'][$component]['members'][$key];
        $member ??= ['units' => null, 'source_pages' => [], 'lines' => [], 'warnings' => []];
        $member['source_pages'][] = $page;
        if ($units !== null && ! in_array('conflicting_beneficiary_units', $member['warnings'], true)) {
            if ($member['units'] !== null && $member['units'] !== $units) {
                $member['warnings'][] = 'conflicting_beneficiary_units';
                $units = null;
            }
            $member['units'] = $units;
        }

        return $key;
    }

    public static function recordLine(array &$member, array $line): void
    {
        $key = ApprovalAllocationTables::itemKey($line['item']);
        $member['lines'][$key] = self::mergeLine($member['lines'][$key] ?? null, $line);
    }

    private static function mergeLine(?array $prior, array $line): array
    {
        if ($prior === null) {
            return $line;
        }
        $prior['source_pages'] = array_values(array_unique(array_merge($prior['source_pages'], $line['source_pages'])));
        if ($prior['quantity'] !== $line['quantity'] || $prior['unit'] !== $line['unit']
            || ApprovalAllocationTables::normalize($prior['item']) !== ApprovalAllocationTables::normalize($line['item'])) {
            $prior['quantity'] = null;
            $prior['warning'] = 'conflicting_allocation';
        } else {
            $prior['warning'] ??= 'duplicate_allocation';
        }

        return $prior;
    }

    private function unitCount(string $text): ?string
    {
        preg_match('/\b([\d,]+(?:\.\d+)?)\s+(?:(?:new|existing|fish)\s+)*(?:units?|cages?)\b/i', $text, $match);

        return ApprovalAllocationTables::decimal($match[1] ?? '');
    }

    private function finish(array &$document): void
    {
        unset($document['narrative']);
        unset($document['sections']['other']);
        foreach ($document['sections'] as &$pages) {
            $pages = array_values(array_unique($pages));
        }
        ksort($document['components']);
        foreach ($document['components'] as &$component) {
            unset($component['table_columns'], $component['table_labels'], $component['table_page']);
            $component['source_pages'] = array_values(array_unique($component['source_pages']));
            sort($component['source_pages']);
            if ($component['unsupported_commodity'] !== null || in_array('conflicting_commodity', $component['warnings'], true)) {
                $component['commodity'] = null;
            } elseif ($component['commodity'] === null) {
                $items = implode(' ', array_column($component['budget_lines'], 'item'));
                $species = array_values(array_filter(ProjectApprovalExtraction::COMMODITIES, fn (string $name) => preg_match('/\b'.$name.'\b/i', $items)));
                $component['commodity'] = count($species) === 1 ? $species[0] : null;
            }
            foreach ($component['schedule_totals'] as $key => $total) {
                $budget = $component['budget_lines'][$key]['quantity'] ?? null;
                if ($total !== null && $budget !== null && $total !== $budget) {
                    $component['warnings'][] = 'conflicting_schedule_totals';
                }
            }
        }
        $budget = $document['metadata']['planned_budget'];
        if ($budget !== null && isset($document['financial_summary_budget']) && $budget !== $document['financial_summary_budget']) {
            $document['metadata']['planned_budget'] = null;
            $document['metadata']['conflicting_fields'][] = 'planned_budget';
        }
        if ($document['metadata']['conflicting_fields'] !== []) {
            $document['warnings'][] = 'conflicting_document_metadata';
        }
        if ($document['components'] === [] || $document['beneficiaries'] === []) {
            $document['status'] = 'manual_review';
            $document['warnings'][] = 'unsupported_document_layout';
        }
    }
}
