<?php

namespace App\Enums;

enum FeeFrequency: string
{
    case Monthly = 'monthly';
    case Annual = 'annual';     // billed in configured months (e.g. April)
    case OneTime = 'one_time';  // e.g. admission fee, billed once per student
    case AdHoc = 'ad_hoc';      // added manually (fines, trips)
}
