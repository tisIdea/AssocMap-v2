<?php

namespace Tests\Unit;

use App\Services\ReportingPreview\ReceiptAccounting;
use PHPUnit\Framework\TestCase;

final class ReportingPreviewReceiptAccountingTest extends TestCase
{
    public function test_effective_receipts_exclude_replaced_zero_and_voided_inputs(): void
    {
        $inputs = ['active' => ['voided_at' => null], 'voided' => ['voided_at' => '2026-01-01']];
        $receipts = [
            ['id' => 'original', 'input_id' => 'active', 'received_on' => '2026-01-01', 'quantity' => 30, 'replaces_receipt_id' => null],
            ['id' => 'correction', 'input_id' => 'active', 'received_on' => '2026-01-02', 'quantity' => 25, 'replaces_receipt_id' => 'original', 'excess_quantity' => 5, 'excess_status' => 'pending'],
            ['id' => 'zero', 'input_id' => 'active', 'received_on' => '2026-01-02', 'quantity' => 0, 'replaces_receipt_id' => null],
            ['id' => 'voided', 'input_id' => 'voided', 'received_on' => '2026-01-02', 'quantity' => 12, 'replaces_receipt_id' => null],
            ['id' => 'future', 'input_id' => 'active', 'received_on' => '2026-02-01', 'quantity' => 10, 'replaces_receipt_id' => null],
        ];

        $effective = ReceiptAccounting::effective($receipts, $inputs, '2026-01-31');
        $this->assertSame(['correction'], array_column($effective, 'id'));
        $this->assertSame(25, $effective[0]['quantity']);
    }

    public function test_unknown_approved_quantity_has_no_balance_or_progress_claim(): void
    {
        $this->assertSame(['remaining' => null, 'progress' => 'Approved quantity unavailable'], ReceiptAccounting::balance(null, 25));
    }

    public function test_balances_use_accepted_quantities_and_fixed_precision(): void
    {
        $this->assertSame(['remaining' => '0.2', 'progress' => 'Partially received'], ReceiptAccounting::balance('0.3', '0.1'));
        $this->assertSame(['remaining' => '-5', 'progress' => 'Excess received'], ReceiptAccounting::balance(20, 25));
        $this->assertSame(['remaining' => '0', 'progress' => 'Fully received'], ReceiptAccounting::balance(25, 25));
        $this->assertSame(['remaining' => '9999999999999.999', 'progress' => 'Partially received'], ReceiptAccounting::balance('10000000000000.000', '0.001'));
    }
}
