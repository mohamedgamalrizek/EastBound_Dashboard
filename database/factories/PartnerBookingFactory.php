<?php

namespace Database\Factories;

use App\Models\PartnerBooking;
use App\Models\TravelPackage;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PartnerBooking>
 */
class PartnerBookingFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->state(['role' => 'b2b']), 'travel_package_id' => TravelPackage::factory(), 'snapshot' => ['title' => 'Classic Egypt', 'adult_cents' => 100000, 'child_cents' => 50000], 'check_in' => '2027-12-01', 'adults' => 2, 'children' => 0, 'nationality' => 'Italian', 'total_cents' => 200000, 'cost_cents' => 120000, 'status' => 'Pending',
        ];
    }
}
