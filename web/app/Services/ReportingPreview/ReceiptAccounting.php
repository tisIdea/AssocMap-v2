<?php

namespace App\Services\ReportingPreview;

use Brick\Math\BigDecimal;

/** Receipt rules shared by the synthetic preview's delivery summaries. */
final class ReceiptAccounting
{
    public static function effective(array $receipts, array $inputsById, string $through): array
    {
        // A later correction replaces the original under the current-record reporting rule.
        $replaced = array_fill_keys(array_filter(array_column($receipts, 'replaces_receipt_id')), true);

        return array_values(array_filter($receipts, static function (array $receipt) use ($replaced, $inputsById, $through): bool {
            $input = $inputsById[$receipt['input_id']] ?? null;

            return $input !== null && ($input['voided_at'] ?? null) === null
                && ! isset($replaced[$receipt['id']])
                && BigDecimal::of((string) $receipt['quantity'])->isPositive()
                && $receipt['received_on'] <= $through;
        }));
    }

    public static function balance(int|float|string|null $approved, int|float|string $received): array
    {
        if ($approved === null) {
            return ['remaining' => null, 'progress' => 'Approved quantity unavailable'];
        }

        $amount = BigDecimal::of((string) $received);
        $balance = BigDecimal::of((string) $approved)->minus($amount);
        $progress = $amount->isZero() ? 'Not received' : match ($balance->compareTo(0)) {
            -1 => 'Excess received', 0 => 'Fully received', 1 => 'Partially received',
        };

        return ['remaining' => (string) $balance, 'progress' => $progress];
    }
}
