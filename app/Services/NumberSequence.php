<?php

namespace App\Services;

use App\Models\SchoolSequence;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Gap-free, per-school document numbers (challan, receipt, family code, admission no.).
 *
 * The sequence row is locked with SELECT ... FOR UPDATE, so concurrent clerks never
 * get the same number. When called inside an outer transaction (the normal case),
 * a rollback of that transaction also rolls the counter back: no gaps.
 */
class NumberSequence
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function next(string $key, string $prefix = '', int $pad = 5, int $start = 1): string
    {
        return DB::transaction(function () use ($key, $prefix, $pad, $start) {
            $schoolId = $this->tenant->schoolOrFail()->getKey();

            // Create the counter if missing without failing on a concurrent insert.
            SchoolSequence::query()->insertOrIgnore([
                'school_id' => $schoolId,
                'key' => $key,
                'prefix' => $prefix,
                'next_value' => $start,
                'pad_length' => $pad,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $sequence = SchoolSequence::query()->where('key', $key)->lockForUpdate()->firstOrFail();
            $value = $sequence->next_value;
            $sequence->increment('next_value');

            return $prefix.str_pad((string) $value, $pad, '0', STR_PAD_LEFT);
        });
    }

    public function challanNo(\DateTimeInterface $date): string
    {
        $yy = $date->format('y');

        return $this->next("challan:{$yy}", "CH-{$yy}-", 6);
    }

    public function receiptNo(\DateTimeInterface $date): string
    {
        $yy = $date->format('y');

        return $this->next("receipt:{$yy}", "RC-{$yy}-", 6);
    }

    public function familyCode(): string
    {
        return $this->next('family', 'F-', 4);
    }

    public function admissionNo(): string
    {
        return $this->next('admission', '', 4, 1001);
    }
}
