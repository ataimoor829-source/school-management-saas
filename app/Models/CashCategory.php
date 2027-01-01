<?php

namespace App\Models;

use App\Enums\CashDirection;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CashCategory extends TenantModel
{
    public const FEE_COLLECTION = 'FEE_COLLECTION';

    public const SALARY = 'SALARY';

    public const SALARY_ADVANCE = 'SALARY_ADVANCE';

    public const FEE_REVERSAL = 'FEE_REVERSAL';

    public const ADVANCE_RECOVERY = 'ADVANCE_RECOVERY';

    protected function casts(): array
    {
        return ['direction' => CashDirection::class, 'is_system' => 'boolean', 'is_active' => 'boolean'];
    }

    public function entries(): HasMany
    {
        return $this->hasMany(CashEntry::class);
    }

    /** System categories the services post to; created on first use. */
    public static function system(string $code): self
    {
        $defaults = [
            self::FEE_COLLECTION => ['Fee Collection', 'فیس وصولی', CashDirection::In],
            self::SALARY => ['Staff Salary', 'تنخواہ', CashDirection::Out],
            self::SALARY_ADVANCE => ['Salary Advance', 'ایڈوانس تنخواہ', CashDirection::Out],
            self::FEE_REVERSAL => ['Voided Fee Receipt', 'منسوخ شدہ فیس رسید', CashDirection::Out],
            self::ADVANCE_RECOVERY => ['Advance Returned', 'ایڈوانس واپسی', CashDirection::In],
        ];

        [$name, $nameUr, $direction] = $defaults[$code];

        return static::query()->firstOrCreate(
            ['code' => $code],
            ['name' => $name, 'name_ur' => $nameUr, 'direction' => $direction, 'is_system' => true],
        );
    }
}
