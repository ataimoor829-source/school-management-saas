<?php

namespace Database\Factories;

use App\Enums\FeeFrequency;
use App\Models\FeeHead;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<FeeHead> */
class FeeHeadFactory extends Factory
{
    protected $model = FeeHead::class;

    public function definition(): array
    {
        return [
            'code' => FeeHead::TUITION,
            'name' => 'Tuition Fee',
            'frequency' => FeeFrequency::Monthly,
            'is_discountable' => true,
            'sort_order' => 1,
        ];
    }

    public function code(string $code, FeeFrequency $frequency = FeeFrequency::Monthly, bool $discountable = false, ?array $months = null): static
    {
        return $this->state([
            'code' => $code,
            'name' => ucwords(strtolower(str_replace('_', ' ', $code))).' Fee',
            'frequency' => $frequency,
            'is_discountable' => $discountable,
            'billing_months' => $months,
        ]);
    }
}
