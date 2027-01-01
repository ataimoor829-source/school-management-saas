<?php

namespace App\Models;

class DataExport extends TenantModel
{
    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'completed_at' => 'datetime'];
    }
}
