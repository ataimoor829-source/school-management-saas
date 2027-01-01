<?php

namespace Database\Factories;

use App\Models\Family;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Family> */
class FamilyFactory extends Factory
{
    protected $model = Family::class;

    public function definition(): array
    {
        return [
            'family_code' => 'F-'.fake()->unique()->numerify('####'),
            'father_name' => 'Muhammad '.fake()->randomElement(['Aslam', 'Tariq', 'Imran', 'Khalid']).' '.fake()->randomElement(['Butt', 'Khan', 'Malik']),
            'father_cnic' => '35202'.fake()->numerify('########'),
            'primary_whatsapp_number' => '923'.fake()->numerify('#########'),
            'preferred_language' => 'ur',
        ];
    }
}
