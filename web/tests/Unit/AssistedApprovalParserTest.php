<?php

namespace Tests\Unit;

use App\Services\Project\ApprovalAssociationReview;
use App\Services\Project\ApprovalDocumentParser;
use PHPUnit\Framework\TestCase;

final class AssistedApprovalParserTest extends TestCase
{
    public function test_nested_tables_and_continued_schedules_preserve_quantities_and_scope(): void
    {
        $document = $this->parse([
            $this->text("I. Project Title: Tilapia\npond inputs\nFunding Agency: Synthetic Program"),
            $this->text('IV. Budgetary Requirements: PHP 9,000.50'),
            $this->text('Program Year: 2026'),
            $this->text('X. BUDGETARY REQUIREMENTS'),
            $this->text('J. Tilapia pond inputs (4 units)', kids: [
                $this->table([
                    ['Production Costs / Operating Expenses' => 5],
                    ['Description / Particular', 'Qty.', 'Unit', 'Unit Price (PHP)', 'Total Amount'],
                    ['Tilapia fingerlings', '1,000', 'Pcs.', '0.00', '0.00'],
                    ['Grower pellets', '12.500', 'bags', '10.00', '125.00'],
                    ['Nets', '4', 'units', '10.00', '40.00'],
                    ['Specifications', '', '', '', ''],
                    ['Sub-Total', '', '', '', '165.00'],
                ]),
            ]),
            $this->text('XII. Breakdown of Beneficiaries per Project'),
            $this->text('J. Tilapia pond inputs (4 units)'),
            $this->text('* First Pond Association (FPA) .... – 1 unit'),
            $this->text('* Other Pond Association (OPA) .... – 1 unit'),
            $this->table([
                ['Association', 'Fingerlings (pcs)', 'Grower pellets'],
                ['First Pond Association', '620', '3.125'],
                ['Association', 'Fingerlings (pcs)', 'Grower pellets'],
                ['First Pond Association', '620', '3.125'],
            ]),
            $this->text('XII. Breakdown of Beneficiaries per Project (continued)', 2),
            $this->table([['Other Pond Association', '380', '9.375']], 2),
        ]);
        $this->assertSame('Tilapia pond inputs', $document['metadata']['project_title']);
        $this->assertSame('9000.50', $document['metadata']['planned_budget']);
        $this->assertSame(3, $document['tables_detected']);
        $this->assertCount(2, $document['beneficiaries']);
        $this->assertSame(['J'], array_keys($document['components']));
        $this->assertSame('1000.000', $document['components']['J']['budget_lines']['fingerlings']['quantity']);
        $other = $document['components']['J']['members']['other pond association']['lines']['fingerlings'];
        $this->assertSame(['380.000', [2]], [$other['quantity'], $other['source_pages']]);

        $review = $this->review($document);
        $project = $review['projects'][0];
        $this->assertSame('exact_name', $review['association']['match_status']);
        $this->assertSame('1.000', $project['target_units']);
        $this->assertSame(['620.000', '3.125', null], array_column($project['lines'], 'quantity'));
        $this->assertTrue($project['lines'][0]['free_of_charge']);
        $this->assertSame(['duplicate_allocation', 'duplicate_allocation', 'missing_individual_quantity'], array_column($project['lines'], 'warning'));
        $this->assertSame(['documented', 'documented', 'unresolved'], array_column($project['lines'], 'status'));
        $serialized = json_encode($review, JSON_THROW_ON_ERROR);
        foreach (['Other Pond', 'OPA', '380.000', '1000.000', '250.000', '9000.50', 'Sub-Total', 'unit_price', 'budget_lines'] as $private) {
            $this->assertStringNotContainsString($private, $serialized);
        }
        $this->assertSame(['status' => 'association_unavailable'], $this->review($document, 'foreign'));
    }

    public function test_verified_acronym_requires_unique_authorized_evidence(): void
    {
        $document = $this->parse([
            $this->text('XII. Breakdown of Beneficiaries per Project'),
            $this->text('J. Tilapia pond inputs'),
            $this->table([['Association', 'Fingerlings (pcs)'], ['FPA', '100']]),
        ]);
        $review = $this->review($document);
        $this->assertSame('verified_acronym', $review['association']['match_status']);
        $this->assertSame('100.000', $review['projects'][0]['lines'][0]['quantity']);
        $scope = [
            ['id' => '1', 'name' => 'First Pond Association', 'acronym' => 'FPA'],
            ['id' => '2', 'name' => 'False Pond Association', 'acronym' => 'FPA'],
        ];
        $ambiguous = $this->review($document, '1', $scope);
        $this->assertSame('ambiguous', $ambiguous['association']['match_status']);
        $this->assertSame([], $ambiguous['projects']);
        $unmatched = $this->review($document, '1', [['id' => '1', 'name' => 'First Pond Association']]);
        $this->assertSame('unmatched', $unmatched['association']['match_status']);
        $this->assertSame(['select_beneficiary_manually'], $unmatched['warnings']);
    }

    public function test_conflicts_and_unsupported_commodities_require_manual_review(): void
    {
        $document = $this->parse([
            $this->text("Issue Date: 2026-06-15\nIssue Date: 2026-06-16"),
            $this->text('XII. Breakdown of Beneficiaries per Project'),
            $this->text('J. Tilapia pond inputs'),
            $this->table([
                ['Association', 'Fingerlings (pcs)'],
                ['First Pond Association', '100'], ['First Pond Association', '200'],
            ]),
            $this->text('K. Siganid production'),
            $this->table([['Association', 'Fingerlings (pcs)'], ['First Pond Association', '100']]),
        ]);
        $review = $this->review($document);
        $this->assertNull($review['document']['issue_date']);
        $this->assertContains('conflicting_document_metadata', $review['warnings']);
        $line = $review['projects'][0]['lines'][0];
        $this->assertSame([null, 'unresolved', 'conflicting_allocation'], [$line['quantity'], $line['status'], $line['warning']]);
        $this->assertSame(['Siganid'], $review['projects'][1]['unsupported_commodities']);
        $this->assertNull($review['projects'][1]['commodity']);
        $this->assertSame([], $review['projects'][1]['lines']);
    }

    public function test_explicit_shared_column_and_missing_individual_cells_are_distinct(): void
    {
        $document = $this->parse([
            $this->text('X. BUDGETARY REQUIREMENTS'),
            $this->text('J. Tilapia pond inputs'),
            $this->table([['Item Description', 'Qty. per beneficiary', 'Unit'], ['Plastic crates', '2', 'units']]),
            $this->text('XII. Breakdown of Beneficiaries per Project'),
            $this->text('J. Tilapia pond inputs'),
            $this->table([
                ['Association', 'Item Description', 'Quantity', 'Unit'],
                ['First Pond Association', 'Tilapia fingerlings', '', 'pcs'],
                ['Other Pond Association', 'Tilapia fingerlings', '800', 'pcs'],
            ]),
        ]);
        $service = new ApprovalAssociationReview;
        $matches = $service->beneficiaryMatches($document, [
            ['id' => '1', 'name' => 'First Pond Association'],
            ['id' => '2', 'name' => 'Unlisted Association'],
        ]);
        $this->assertSame(['exact_name', 'unmatched'], array_column($matches, 'match_status'));
        $this->assertSame(['First Pond Association', 'Unlisted Association'], array_column($matches, 'name'));
        $lines = $this->review($document)['projects'][0]['lines'];
        $this->assertSame([null, '2.000'], array_column($lines, 'quantity'));
        $this->assertSame(['unresolved', 'documented'], array_column($lines, 'status'));
        $this->assertSame('missing_individual_quantity', $lines[0]['warning']);
    }

    public function test_manual_review_results_for_invalid_empty_and_unrecognized_layouts(): void
    {
        $parser = new ApprovalDocumentParser;
        $this->assertSame(['invalid_extraction_json'], $parser->parse('{')['warnings']);
        $this->assertSame(['invalid_extraction_json'], $parser->parse('{"number of pages":1,"kids":[true]}')['warnings']);
        $this->assertSame(['invalid_extraction_json'], $this->parse([['type' => 'table', 'page number' => 1]])['warnings']);
        $this->assertSame(['page_limit_exceeded'], $parser->parse('{"number of pages":101,"kids":[]}')['warnings']);
        $this->assertSame(['no_readable_text'], $this->parse([['type' => 'image', 'page number' => 1]])['warnings']);
        $this->assertSame(['unsupported_document_layout'], $this->parse([$this->text('General correspondence')])['warnings']);
    }

    private function review(array $document, string $selected = '1', ?array $scope = null): array
    {
        return (new ApprovalAssociationReview)->forAssociation(
            $document, $scope ?? [['id' => '1', 'name' => 'first  pond association.', 'acronym' => 'F.P.A.']], $selected,
        );
    }

    private function parse(array $blocks): array
    {
        return (new ApprovalDocumentParser)->parse(json_encode([
            'number of pages' => 2,
            'kids' => $blocks,
        ], JSON_THROW_ON_ERROR));
    }

    private function text(string $content, int $page = 1, array $kids = []): array
    {
        return ['type' => 'paragraph', 'page number' => $page, 'content' => $content, 'kids' => $kids];
    }

    private function table(array $rows, int $page = 1): array
    {
        $width = 0;
        $formatted = [];
        foreach ($rows as $row) {
            $cells = [];
            $column = 1;
            foreach ($row as $label => $value) {
                $span = is_int($label) ? 1 : $value;
                $cells[] = [
                    'type' => 'table cell', 'column number' => $column, 'column span' => $span, 'row span' => 1,
                    'kids' => [$this->text(is_int($label) ? $value : $label, $page)],
                ];
                $column += $span;
            }
            $width = max($width, $column - 1);
            $formatted[] = ['type' => 'table row', 'cells' => $cells];
        }

        return ['type' => 'table', 'page number' => $page, 'number of columns' => $width, 'number of rows' => count($rows), 'rows' => $formatted];
    }
}
