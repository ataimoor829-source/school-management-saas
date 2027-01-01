<?php

namespace App\Models;

class Period extends TenantModel
{
    protected function casts(): array
    {
        return ['number' => 'integer', 'day_of_week' => 'integer', 'is_break' => 'boolean'];
    }
}
