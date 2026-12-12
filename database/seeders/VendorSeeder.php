<?php

namespace Database\Seeders;

use App\Models\Trip;
use App\Models\Vendor;
use Illuminate\Database\Seeder;

class VendorSeeder extends Seeder
{
    public function run(): void
    {
        foreach (Trip::cursor() as $trip) {
            foreach ($trip->program ?? [] as $line) {
                if (($line['status'] ?? '') === 'booked' && ! empty($line['vendor'])) {
                    Vendor::firstOrCreate(['name' => trim($line['vendor'])], ['type' => ($line['kind'] ?? '') === 'hotel' ? 'Hotel' : 'Activity']);
                }
            }
        }
    }
}
