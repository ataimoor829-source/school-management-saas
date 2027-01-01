<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GradeBand extends TenantModel
{
    protected function casts(): array
    {
        return ['min_percentage' => 'decimal:2', 'max_percentage' => 'decimal:2'];
    }

    public function scale(): BelongsTo
    {
        return $this->belongsTo(GradingScale::class, 'grading_scale_id');
    }
}
