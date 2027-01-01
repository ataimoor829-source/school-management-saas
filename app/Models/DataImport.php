<?php

namespace App\Models;

class DataImport extends TenantModel
{
    protected function casts(): array
    {
        return [
            'column_mapping' => 'array',
            'errors' => 'array',
            'total_rows' => 'integer',
            'imported_rows' => 'integer',
            'failed_rows' => 'integer',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }
}
