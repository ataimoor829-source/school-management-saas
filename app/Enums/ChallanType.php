<?php

namespace App\Enums;

enum ChallanType: string
{
    case Monthly = 'monthly';
    case Admission = 'admission';
    case AdHoc = 'ad_hoc';
    /** Imported opening arrears at onboarding. */
    case OpeningBalance = 'opening_balance';
}
