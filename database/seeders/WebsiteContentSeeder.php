<?php

namespace Database\Seeders;

use App\Models\WebsiteContent;
use Illuminate\Database\Seeder;

class WebsiteContentSeeder extends Seeder
{
    public function run(): void
    {
        foreach (WebsiteContent::FIXED_ENTRIES as $kind => $entries) {
            foreach ($entries as $slug => $title) {
                WebsiteContent::query()->firstOrCreate(
                    ['kind' => $kind, 'scope' => '', 'slug' => $slug],
                    ['title' => $title, 'payload' => []],
                );
            }
        }
    }
}
