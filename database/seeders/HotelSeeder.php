<?php

namespace Database\Seeders;

use App\Models\Hotel;
use Illuminate\Database\Seeder;

class HotelSeeder extends Seeder
{
    public function run(): void
    {
        $rows = [
            ['Marriott Mena House', 'Cairo', 'Egypt', '5 Stars', ['Pyramids View', 'Standard', 'Suite'], '0–5 free · 6–11 pay 50% (extra bed)', [['name' => 'Christmas Gala Dinner (24 Dec)', 'year' => 2026], ['name' => 'New Year Gala (31 Dec)', 'year' => 2026]]],
            ['Novotel Cairo El Borg', 'Cairo', 'Egypt', '4 Stars', ['Nile View', 'Standard'], '0–6 free · 7–11 pay 50%', [['name' => 'New Year Gala (31 Dec)', 'year' => 2026]]],
            ['Steigenberger Nile Palace', 'Luxor', 'Egypt', '5 Stars', ['Nile View', 'Standard', 'Suite'], '0–5 free · 6–11 pay 50%', [['name' => 'Christmas Gala Dinner (24 Dec)', 'year' => 2026]]],
            ['Sofitel Legend Old Cataract', 'Aswan', 'Egypt', '5 Stars', ['Nile View', 'Garden View', 'Suite'], '0–5 free · 6–11 pay 60%', [['name' => 'Festive season supplement', 'year' => 2026]]],
            ['Kempinski Amman', 'Amman', 'Jordan', '5 Stars', ['City View', 'Standard', 'Suite'], '0–5 free · 6–11 pay 50%', []],
            ['Mövenpick Resort Petra', 'Petra', 'Jordan', '5 Stars', ['Standard', 'Superior'], '0–5 free · 6–11 pay 50%', [['name' => 'Easter supplement', 'year' => 2027]]],
        ];
        foreach ($rows as [$name, $city, $country, $category, $rooms, $policy, $supplements]) {
            if (! Hotel::where('name', $name)->exists()) {
                (new Hotel)->forceFill(['name' => $name, 'city' => $city, 'country' => $country, 'category' => $category, 'room_categories' => $rooms, 'children_policy' => $policy, 'supplements' => $supplements])->save();
            }
        }
    }
}
