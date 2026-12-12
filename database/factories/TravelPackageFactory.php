<?php

namespace Database\Factories;

use App\Models\TravelPackage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TravelPackage>
 */
class TravelPackageFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => 'Classic Egypt', 'language' => 'English', 'destination' => 'Egypt', 'days' => 8, 'nights' => 7, 'adult_cents' => 100000, 'child_cents' => 50000, 'adult_cost_cents' => 60000, 'child_cost_cents' => 30000, 'program' => 'Cairo and Luxor', 'active' => true,
        ];
    }
}
