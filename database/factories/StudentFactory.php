<?php

namespace Database\Factories;

use App\Enums\StudentStatus;
use App\Models\Family;
use App\Models\SchoolClass;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Student> */
class StudentFactory extends Factory
{
    protected $model = Student::class;

    public function definition(): array
    {
        return [
            'family_id' => Family::factory(),
            'admission_no' => fake()->unique()->numerify('####'),
            'name' => fake()->randomElement(['Ahmed', 'Ayesha', 'Hamza', 'Fatima', 'Zainab', 'Ali']),
            'gender' => fake()->randomElement(['male', 'female']),
            'school_class_id' => SchoolClass::factory(),
            'admission_date' => '2025-04-01',
            'status' => StudentStatus::Active,
        ];
    }
}
