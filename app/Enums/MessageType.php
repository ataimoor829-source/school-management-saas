<?php

namespace App\Enums;

enum MessageType: string
{
    case FeeReminder = 'fee_reminder';
    case PaymentReceipt = 'payment_receipt';
    case AbsenceAlert = 'absence_alert';
    case Custom = 'custom';
}
