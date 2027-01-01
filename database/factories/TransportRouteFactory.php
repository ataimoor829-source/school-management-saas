<?php

namespace Database\Factories;

use App\Models\TransportRoute;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TransportRoute> */
class TransportRouteFactory extends Factory
{
    protected $model = TransportRoute::class;

    public function definition(): array
    {
        return ['name' => 'Route '.fake()->unique()->numberBetween(1, 99), 'monthly_fee' => 2500];
    }
}
