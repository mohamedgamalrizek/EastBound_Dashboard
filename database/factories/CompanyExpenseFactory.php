<?php

namespace Database\Factories;

use App\Models\CompanyExpense;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CompanyExpense>
 */
class CompanyExpenseFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(), 'date' => '2026-12-09', 'category' => 'Office rent', 'description' => 'Office rent', 'amount_cents' => 10000,
        ];
    }
}
