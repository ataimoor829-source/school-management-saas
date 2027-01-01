<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChallanBatch extends TenantModel
{
    public const PENDING = 'pending';

    public const PROCESSING = 'processing';

    public const COMPLETED = 'completed';

    public const FAILED = 'failed';

    protected function casts(): array
    {
        return [
            'billing_month' => 'date:Y-m-d',
            'issue_date' => 'date:Y-m-d',
            'due_date' => 'date:Y-m-d',
            'expected_count' => 'integer',
            'generated_count' => 'integer',
            'skipped_count' => 'integer',
            'failed_count' => 'integer',
            'total_amount' => 'integer',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function challans(): HasMany
    {
        return $this->hasMany(FeeChallan::class);
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function progress(): int
    {
        if ($this->expected_count === 0) {
            return $this->status === self::COMPLETED ? 100 : 0;
        }

        $done = $this->generated_count + $this->skipped_count + $this->failed_count;

        return (int) min(100, floor($done * 100 / $this->expected_count));
    }
}
