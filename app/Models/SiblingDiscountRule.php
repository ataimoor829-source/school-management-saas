<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SiblingDiscountRule extends TenantModel
{
    protected function casts(): array
    {
        return ['sibling_position' => 'integer', 'value' => 'integer'];
    }

    public function feeHead(): BelongsTo
    {
        return $this->belongsTo(FeeHead::class);
    }
}
