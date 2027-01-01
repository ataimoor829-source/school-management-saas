<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Subject extends TenantModel
{
    protected function casts(): array
    {
        return ['is_rtl' => 'boolean', 'is_active' => 'boolean'];
    }

    public function classes(): BelongsToMany
    {
        return $this->belongsToMany(SchoolClass::class, 'class_subjects')
            ->withPivot(['default_total_marks', 'sort_order']);
    }
}
