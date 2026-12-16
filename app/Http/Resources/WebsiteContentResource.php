<?php

namespace App\Http\Resources;

use App\Models\WebsiteContent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin WebsiteContent */
class WebsiteContentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $payload = $this->kind === 'tour' ? $this->enquiryFields($this->payload) : $this->payload;
        $entry = [
            ...$payload,
            'slug' => $this->slug,
            'title' => $this->title,
            'summary' => $this->summary,
            'image' => $this->image,
        ];

        return match ($this->kind) {
            'page' => [...$entry, 'body' => $this->body, 'sections' => $payload['sections'] ?? []],
            'legal' => [...$entry, 'body' => $this->body],
            'destination', 'city' => [...$entry, 'name' => $this->title, 'description' => $this->body],
            'tour' => [
                ...$entry,
                'description' => $this->body,
                'destination' => $this->destination_slug,
                'city' => $this->city_slug,
                'type' => $this->tour_type,
                'featured' => $this->featured,
                'duration' => $this->duration,
                'itinerary' => $payload['itinerary'] ?? [],
                'price' => null,
                'bookingMode' => 'enquiry',
            ],
            'post' => [...$entry, 'category' => $this->category, 'content' => $this->body, 'publishedAt' => $this->published_at?->toIso8601String()],
            'faq' => [...$entry, 'question' => $this->title, 'answer' => $this->body, 'category' => $this->category],
            'testimonial' => [...$entry, 'name' => $this->title, 'quote' => $this->body],
            default => $entry,
        };
    }

    /**
     * Website tours are enquiries. Recursively exclude internal commercial data.
     *
     * @param  array<array-key, mixed>  $payload
     * @return array<array-key, mixed>
     */
    private function enquiryFields(array $payload): array
    {
        $clean = [];
        foreach ($payload as $key => $value) {
            if (is_string($key) && preg_match('/price|cost|margin|supplement|rates|cents|currency/i', $key)) {
                continue;
            }

            $clean[$key] = is_array($value) ? $this->enquiryFields($value) : $value;
        }

        return $clean;
    }
}
