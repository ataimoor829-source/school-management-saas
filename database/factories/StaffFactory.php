<?php

namespace Database\Factories;

use App\Models\Staff;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Staff> */
class StaffFactory extends Factory
{
    protected $model = Staff::class;

    public function definition(): array
    {
        return [
            'name' => fake()->randomElement(['Saima Iqbal', 'Kashif Mehmood', 'Farah Naz', 'Usman Ghani']),
            'designation' => 'Teacher',
            'staff_type' => 'teaching',
            'base_salary' => 30000,
            'is_active' => true,
        ];
    }
}
