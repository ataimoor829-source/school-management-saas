<?php

namespace App\Models;

class Holiday extends TenantModel
{
    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d'];
    }
}
