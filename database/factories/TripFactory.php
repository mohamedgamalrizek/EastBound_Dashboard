<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class TripFactory extends Factory
{
    public function definition(): array
    {
        return ['name' => fake()->name(), 'email' => fake()->safeEmail(), 'phone' => fake()->phoneNumber(), 'destination' => 'Cairo & Luxor', 'arrival' => '2027-06-01', 'departure' => '2027-06-10', 'adults' => 2, 'children' => 0, 'stage' => 'new', 'history' => []];
    }
}
