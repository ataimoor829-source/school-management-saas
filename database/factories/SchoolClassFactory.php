<?php

namespace Database\Factories;

use App\Models\SchoolClass;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SchoolClass> */
class SchoolClassFactory extends Factory
{
    protected $model = SchoolClass::class;

    public function definition(): array
    {
        $level = fake()->unique()->numberBetween(1, 10);

        return ['name' => "Class {$level}", 'level' => $level];
    }

    public function level(int $level): static
    {
        return $this->state(['name' => "Class {$level}", 'level' => $level]);
    }
}
