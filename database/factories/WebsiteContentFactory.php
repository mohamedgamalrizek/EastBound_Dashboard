<?php

namespace Database\Factories;

use App\Models\WebsiteContent;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<WebsiteContent> */
class WebsiteContentFactory extends Factory
{
    public function definition(): array
    {
        $title = fake()->unique()->words(3, true);

        return ['kind' => 'destination', 'slug' => Str::slug($title), 'title' => $title, 'payload' => []];
    }

    public function published(): static
    {
        return $this->state(fn (): array => ['published_at' => now()]);
    }
}
