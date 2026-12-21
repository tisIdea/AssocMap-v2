<?php

namespace App\Services\Project;

use Illuminate\Support\Str;

final class ApprovalScheduleNarrative
{
    public function apply(array &$document): void
    {
        $summary = null;
        foreach ($document['narrative'] ?? [] as $block) {
            ['section' => $section, 'component' => $id, 'text' => $text, 'page' => $page] = $block;
            if (preg_match('/^allocation summary for (.+)$/i', $text, $match)) {
                $name = preg_replace('/\s*\([A-Z][A-Z0-9.]+\)\s*$/i', '', $match[1]);
                $summary = ApprovalAssociationReview::associationName($name);
                if (! isset($document['beneficiaries'][$summary])) {
                    $summary = null;
                }

                continue;
            }
            if ($summary !== null && $section === 'beneficiaries') {
                $this->readSummary($document, $summary, $text, $page);

                continue;
            }
            if ($id === null) {
                continue;
            }
            $component = &$document['components'][$id];
            $this->sharedRule($component, $text, $page);
            $this->coverageRule($component, $text, $page);
            $this->namedAllocations($document, $id, $text, $page);
        }
    }

    private function sharedRule(array &$component, string $text, int $page): void
    {
        if (! preg_match('/\bEach (?:of the ([\pL\d-]+) )?(?:beneficiary|association(?:s named)?)(?: in (?:the )?(?:component|schedule) ([A-Z])(?: on page (\d+))?)? receives ([^.!?]+(?:\.\d+[^.!?]*)*)[.!?]/iu', $text, $match)) {
            return;
        }
        $members = $component['members'];
        if ($match[3] !== '') {
            $members = array_filter($members, fn (array $member) => in_array((int) $match[3], $member['source_pages'], true));
        }
        $count = $this->number($match[1]);
        if (($match[2] !== '' && strtoupper($match[2]) !== $component['id'])
            || ($match[1] !== '' && ($count === '' || (int) $count !== count($members)))) {
            $component['warnings'][] = 'ambiguous_shared_schedule';

            return;
        }
        $lines = $this->items($component, $match[4], $page);
        if ($lines === [] && $component['kind'] === 'production_unit'
            && preg_match('/^(\w+) complete (?:production )?(?:units?|cages?)$/i', $match[4], $count)) {
            $productionUnits = array_filter($component['budget_lines'], fn (array $line) => $line['unit'] === 'unit'
                && preg_match('/\bcage\b/i', $line['item']) && ! preg_match('/\bkit\b/i', $line['item']));
            if (count($productionUnits) === 1) {
                $line = reset($productionUnits);
                $lines[] = ApprovalAllocationTables::line($line['item'], $this->number($count[1]), 'unit', $component['id'], $page);
            }
        }
        foreach ($lines as $line) {
            foreach (array_keys($members) as $key) {
                ApprovalDocumentParser::recordLine($component['members'][$key], $line);
            }
        }
    }

    private function coverageRule(array &$component, string $text, int $page): void
    {
        if (! preg_match('/(associations in [^.]{1,160}) receive the (?:equipment|materials|inputs) in ([A-Z])\./i', $text, $match)
            || strtoupper($match[2]) !== $component['id']) {
            return;
        }
        preg_match_all('/\b[A-Z]\b/', $match[1], $ids);
        $component['coverage'] = ['components' => array_values(array_unique($ids[0])), 'page' => $page];
    }

    private function namedAllocations(array &$document, string $id, string $text, int $page): void
    {
        $component = &$document['components'][$id];
        foreach ($component['members'] as $key => &$member) {
            $name = preg_quote($document['beneficiaries'][$key]['name'], '/');
            if (! preg_match_all('/(?:^|[.!?]\s+)'.$name.'\s+receives\s+([^.!?]+(?:\.\d+[^.!?]*)*)[.!?]/iu', $text, $allocations)) {
                continue;
            }
            foreach ($allocations[1] as $allocation) {
                foreach ($this->items($component, $allocation, $page) as $line) {
                    ApprovalDocumentParser::recordLine($member, $line);
                }
            }
        }
    }

    private function items(array $component, string $text, int $page): array
    {
        $lines = [];
        foreach (preg_split('/,\s+|\s+and\s+/iu', $text) as $phrase) {
            if (! preg_match('/^(\d[\d,.]*|[\pL-]+)\s+(.+)$/u', trim($phrase), $parts)) {
                continue;
            }
            $quantity = $this->number($parts[1]);
            $item = $parts[2];
            $unit = null;
            if (preg_match('/^([\pL.]+)\s+of\s+(.+)$/iu', $item, $measurement)) {
                $unit = ApprovalAllocationTables::unit($measurement[1]);
                $item = $measurement[2];
            }
            $key = ApprovalAllocationTables::itemKey($item);
            $budget = $component['budget_lines'][$key] ?? null;
            if ($budget !== null && $quantity !== '') {
                $lines[] = ApprovalAllocationTables::line($budget['item'], $quantity, $unit ?? $budget['unit'], $component['id'], $page);
            }
        }

        return $lines;
    }

    private function number(string $text): string
    {
        $words = ['zero', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve',
            'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen', 'twenty'];
        $number = array_search(strtolower($text), $words, true);

        return $number === false ? (ApprovalAllocationTables::decimal($text) ?? '') : (string) $number;
    }

    private function readSummary(array &$document, string $beneficiary, string $text, int $page): void
    {
        $details = &$document['beneficiary_details'][$beneficiary];
        $fields = [
            'project_name' => 'project title|project name',
            'production_system' => 'production system|culture system',
            'commodity' => 'commodity|species',
            'project_duration' => 'project duration|project period',
        ];
        foreach ($fields as $field => $labels) {
            if (! preg_match('/(?:^|\.\s+)(?:'.$labels.'):\s*([^.]{1,200})/iu', $text, $match)) {
                continue;
            }
            $value = Str::squish($match[1]);
            if (isset($details[$field]) && strcasecmp($details[$field], $value) !== 0) {
                $details['conflicting_fields'][] = $field;
            }
            $details[$field] = $value;
            $details['source_pages'][] = $page;
        }
        if (preg_match('/\bschedules?\s+([A-Z](?:[,\s]+(?:and\s+)?[A-Z])+)\s+(?:cover|apply to|refer to)\s+the same production unit for\s+([^.!?]+)/iu', $text, $match)
            && ApprovalAssociationReview::associationName($match[2]) === $beneficiary) {
            preg_match_all('/\b[A-Z]\b/i', $match[1], $codes);
            $ids = array_map('strtoupper', $codes[0]);
            sort($ids);
            $details['related_components'][implode(',', $ids)] = $ids;
            $details['source_pages'][] = $page;
        }
    }
}
