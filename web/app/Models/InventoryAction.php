<?php

namespace App\Models;

enum InventoryAction: string
{
    case Verify = 'verify';
    case CorrectVerify = 'correct_verify';
    case ReturnExcess = 'return_excess';
    case Resubmit = 'resubmit';
    case WithdrawExcess = 'withdraw_excess';
    case CorrectPurchase = 'correct_purchase';
    case WithdrawPurchase = 'withdraw_purchase';

    public function ability(): string
    {
        return match ($this) {
            self::Verify, self::CorrectVerify, self::ReturnExcess => 'reviewExcess',
            default => 'reviseInventory',
        };
    }

    public function needsQuantity(): bool
    {
        return in_array($this, [self::CorrectVerify, self::Resubmit, self::CorrectPurchase], true);
    }
}
