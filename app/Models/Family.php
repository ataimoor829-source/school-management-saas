<?php

namespace App\Models;

use App\Enums\ChallanStatus;
use App\Enums\StudentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * The billing account: siblings share one guardian, one ledger and (by default) one challan.
 */
class Family extends TenantModel
{
    use SoftDeletes;

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }

    public function activeStudents(): HasMany
    {
        return $this->students()->where('status', StudentStatus::Active);
    }

    public function challans(): HasMany
    {
        return $this->hasMany(FeeChallan::class);
    }

    public function openChallans(): HasMany
    {
        return $this->challans()->whereIn('status', ChallanStatus::open());
    }

    public function payments(): HasMany
    {
        return $this->hasMany(FeePayment::class);
    }

    public function concessions(): HasMany
    {
        return $this->hasMany(FeeConcession::class);
    }

    public function scopeSearch(Builder $query, ?string $term): void
    {
        $term = trim((string) $term);

        if ($term === '') {
            return;
        }

        $digits = preg_replace('/\D/', '', $term);
        // Mobile numbers are stored as 923001234567; match "0300-1234567" and "+92 300..." too.
        $phoneDigits = preg_replace('/^(92|0)/', '', $digits);

        $query->where(function (Builder $q) use ($term, $digits, $phoneDigits) {
            $q->where('father_name', 'like', "%{$term}%")
                ->orWhere('family_code', 'like', "%{$term}%")
                ->orWhereHas('students', fn (Builder $s) => $s->where('name', 'like', "%{$term}%")
                    ->orWhere('admission_no', $term));

            if (strlen($digits) >= 4) {
                $q->orWhere('primary_whatsapp_number', 'like', "%{$phoneDigits}%")
                    ->orWhere('father_cnic', 'like', "{$digits}%");
            }
        });
    }

    /** Total still owed across open challans (whole PKR). */
    public function outstandingBalance(): int
    {
        return (int) $this->openChallans()->sum('balance');
    }

    /** Money paid in advance that hasn't been applied to any challan yet. */
    public function advanceBalance(): int
    {
        return (int) $this->payments()->whereNull('voided_at')->sum('unallocated_amount');
    }

    /** Net position: positive = owes the school, negative = in credit. */
    public function netBalance(): int
    {
        return $this->outstandingBalance() - $this->advanceBalance();
    }

    public function getGuardianDisplayNameAttribute(): string
    {
        return $this->guardian_name ?: $this->father_name;
    }
}
