<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class TransportRoute extends TenantModel
{
    protected function casts(): array
    {
        return ['monthly_fee' => 'integer', 'is_active' => 'boolean'];
    }

    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }
}
