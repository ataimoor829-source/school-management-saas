<?php

namespace App\Models;

use App\Enums\ChallanLineType;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FeeChallanItem extends TenantModel
{
    protected function casts(): array
    {
        return ['line_type' => ChallanLineType::class, 'amount' => 'integer', 'sort_order' => 'integer'];
    }

    public function challan(): BelongsTo
    {
        return $this->belongsTo(FeeChallan::class, 'fee_challan_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function feeHead(): BelongsTo
    {
        return $this->belongsTo(FeeHead::class);
    }

    public function concession(): BelongsTo
    {
        return $this->belongsTo(FeeConcession::class, 'fee_concession_id');
    }
}
