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
            Commodity: Milkfish
            Production System: Floating cage
            Estimated Delivery Duration: Within 30 calendar days
            Planned Start: 2026-12-01
            No.   Particulars    Quantity   Unit     Unit Price     Total Amount
            1     Fingerlings    1,500      pieces   PHP 2.00       PHP 3,000
            2     Formulated feed    25.50      bags     1500.00        38250.00
            Grand Total                                             PHP 41,250
            TEXT);

        $this->assertSame([
            'project_name' => 'Alcantara Milkfish Grow-out',
            'commodity' => 'Milkfish',
            'production_system' => 'Floating cage',
            'estimated_delivery_duration' => 'Within 30 calendar days',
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
            'project_name' => null, 'commodity' => null, 'production_system' => null,
            'estimated_delivery_duration' => null, 'planned_inputs' => [],
        ], $fields);
    }
}
