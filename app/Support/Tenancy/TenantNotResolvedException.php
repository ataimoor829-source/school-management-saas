<?php

namespace App\Support\Tenancy;

use RuntimeException;

class TenantNotResolvedException extends RuntimeException
{
    public function __construct(string $message = 'No school (tenant) is set for this operation.')
    {
        parent::__construct($message);
    }
}
