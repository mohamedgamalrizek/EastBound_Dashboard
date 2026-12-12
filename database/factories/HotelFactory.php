<?php

namespace Database\Factories;

use App\Models\Hotel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Hotel>
 */
class HotelFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company(), 'city' => 'Cairo', 'country' => 'Egypt', 'category' => '5 Stars', 'room_categories' => ['Standard'], 'supplements' => [],
        ];
    }
}
