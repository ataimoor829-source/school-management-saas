<?php

namespace App\Models;

use App\Enums\FeeFrequency;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FeeHead extends TenantModel
{
    public const TUITION = 'TUITION';

    public const ADMISSION = 'ADMISSION';

    public const ANNUAL = 'ANNUAL';

    public const TRANSPORT = 'TRANSPORT';

    public const LATE_FEE = 'LATE_FEE';

    protected function casts(): array
    {
        return [
            'frequency' => FeeFrequency::class,
            'billing_months' => 'array',
            'is_discountable' => 'boolean',
            'is_system' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public static function byCode(string $code): ?self
    {
        return static::query()->where('code', $code)->first();
    }

    /** Is this head billed in the given calendar month (1-12)? */
    public function isBilledInMonth(int $month): bool
    {
        return match ($this->frequency) {
            FeeFrequency::Monthly => empty($this->billing_months) || in_array($month, $this->billing_months, true),
            FeeFrequency::Annual => in_array($month, $this->billing_months ?? [], true),
            default => false,
        };
    }

    public function structures(): HasMany
    {
        return $this->hasMany(FeeStructure::class);
    }
}
