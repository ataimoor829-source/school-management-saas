<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class GradingScale extends TenantModel
{
    protected function casts(): array
    {
        return ['pass_percentage' => 'integer', 'is_default' => 'boolean'];
    }

    public function bands(): HasMany
    {
        return $this->hasMany(GradeBand::class)->orderByDesc('min_percentage');
    }

    public function bandFor(float $percentage): ?GradeBand
    {
        return $this->bands->first(fn (GradeBand $b) => $percentage >= (float) $b->min_percentage);
    }
}
