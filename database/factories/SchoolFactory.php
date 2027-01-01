<?php

namespace Database\Factories;

use App\Enums\SchoolStatus;
use App\Models\School;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<School>
 */
class SchoolFactory extends Factory
{
    protected $model = School::class;

    public function definition(): array
    {
        $name = fake()->unique()->randomElement([
            'Al-Huda Grammar School', 'Iqra Model School', 'The Crescent School',
            'Bright Future Academy', 'Quaid Public School', 'Rehmat Ali Model School',
            'Allama Iqbal Grammar School', 'Faizan Public School',
        ]);

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(10, 99),
            'city' => 'Lahore',
            'status' => SchoolStatus::Active,
            'fee_due_day' => 10,
        ];
    }

    public function suspended(): static
    {
        return $this->state(['status' => SchoolStatus::Suspended]);
    }
}
