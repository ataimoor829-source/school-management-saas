<?php

namespace App\Enums;

enum SchoolStatus: string
{
    case Trial = 'trial';
    case Active = 'active';
    case Suspended = 'suspended';   // e.g. subscription unpaid: read-only / blocked
    case Archived = 'archived';

    public function canAccess(): bool
    {
        return in_array($this, [self::Trial, self::Active], true);
    }
}
