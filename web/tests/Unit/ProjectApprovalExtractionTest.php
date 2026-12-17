<?php

namespace Tests\Unit;

use App\Services\ProjectApprovalExtraction;
use PHPUnit\Framework\TestCase;

class ProjectApprovalExtractionTest extends TestCase
{
    public function test_it_extracts_labeled_fields_and_input_columns_and_omits_prices_and_dates(): void
    {
        $fields = new ProjectApprovalExtraction()->parse(<<<'TEXT'
            Project Title: Alcantara Milkfish Grow-out
            Project Acronym: AMG
            Commodity: Milkfish
            Production System: Floating cage
            Estimated Delivery Duration: Within 30 calendar days
            Overall Project Duration: 6 months
            Planned Start: 2026-12-01
            No.   Particulars    Quantity   Unit     Unit Price     Total Amount
            1     Fingerlings    1,500      pieces   PHP 2.00       PHP 3,000
            2     Formulated feed    25.50      bags     1500.00        38250.00
            Grand Total                                             PHP 41,250
            TEXT);

        $this->assertSame([
            'project_name' => 'Alcantara Milkfish Grow-out',
            'project_acronym' => 'AMG',
            'commodity' => 'Milkfish',
            'production_system' => 'Floating cage',
            'estimated_delivery_duration' => 'Within 30 calendar days',
            'project_duration' => '6 months',
            'planned_inputs' => [
                ['item' => 'Fingerlings', 'quantity' => '1500', 'unit' => 'pieces', 'stock_type' => 'fingerlings'],
                ['item' => 'Formulated feed', 'quantity' => '25.50', 'unit' => 'bags', 'stock_type' => null],
            ],
        ], $fields);
    }

    public function test_it_leaves_ambiguous_and_incomplete_values_for_manual_review(): void
    {
        $fields = new ProjectApprovalExtraction()->parse(<<<'TEXT'
            Commodity: Tilapia and Milkfish
            Production System: Cages / Ponds
            Delivery Period: Subject to availability
            ITEM   QTY   UNIT   TOTAL AMOUNT
            Nets   ask   pieces   2500
            TEXT);

        $this->assertSame([
            'project_name' => null, 'project_acronym' => null, 'commodity' => null, 'production_system' => null,
            'estimated_delivery_duration' => null, 'project_duration' => null, 'planned_inputs' => [],
        ], $fields);
    }

    public function test_it_counts_only_valid_rows_and_stops_at_fifty_across_tables(): void
    {
        $lines = [
            'Project Title: PHP 1,000',
            'Project Title:',
            'Seaweed Production',
            'Qty | Unit | Description',
            '0 | pieces | Empty stock',
            '1.005 | bags | Feed',
            '10 | 123 | Invalid unit',
            '10 | pieces | PHP 250',
            '1,000.25 | pieces | Seaweed seedlings',
            'Subtotal',
            '10 | pieces | Outside the table',
            'Item | Quantity | Unit',
        ];
        for ($index = 1; $index <= 50; $index++) {
            $lines[] = "Feed $index | 1 | bags";
        }

        $fields = new ProjectApprovalExtraction()->parse(implode("\n", $lines));
        $inputs = $fields['planned_inputs'];

        $this->assertSame('Seaweed Production', $fields['project_name']);
        $this->assertSame('Seaweed', $fields['commodity']);
        $this->assertCount(50, $inputs);
        $this->assertSame([
            'item' => 'Seaweed seedlings', 'quantity' => '1000.25', 'unit' => 'pieces', 'stock_type' => 'seaweed_propagules',
        ], $inputs[0]);
        $this->assertSame('Feed 49', $inputs[49]['item']);
    }
}
