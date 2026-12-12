<?php

namespace Database\Factories;

use App\Models\AccessRole;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AccessRole>
 */
class AccessRoleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'key' => fake()->unique()->slug(2), 'name' => fake()->unique()->words(3, true), 'profile' => 'rep', 'permissions' => config('flow.permissions.rep'),
        ];
    }
}
