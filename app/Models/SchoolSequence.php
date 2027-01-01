<?php

namespace App\Models;

class SchoolSequence extends TenantModel
{
    protected function casts(): array
    {
        return ['next_value' => 'integer', 'pad_length' => 'integer'];
    }
}
