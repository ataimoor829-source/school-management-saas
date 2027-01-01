<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case Cash = 'cash';
    case BankDeposit = 'bank_deposit';
    case BankTransfer = 'bank_transfer';
    case JazzCash = 'jazzcash';
    case Easypaisa = 'easypaisa';
    case Cheque = 'cheque';

    /** Only cash collections flow into the daily petty-cash register. */
    public function affectsCashInHand(): bool
    {
        return $this === self::Cash;
    }
}
