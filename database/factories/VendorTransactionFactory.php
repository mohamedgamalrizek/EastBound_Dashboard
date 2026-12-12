<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorTransaction;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VendorTransaction>
 */
class VendorTransactionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'vendor_id' => Vendor::factory(), 'user_id' => User::factory(), 'type' => 'Advance paid to vendor', 'amount_cents' => 10000, 'date' => '2026-12-09',
        ];
    }
}
