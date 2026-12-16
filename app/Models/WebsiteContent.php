<?php

namespace App\Models;

use Database\Factories\WebsiteContentFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebsiteContent extends Model
{
    /** @use HasFactory<WebsiteContentFactory> */
    use HasFactory;

    public const SECTIONS = [
        'globals' => 'Site identity',
        'page' => 'Pages',
        'legal' => 'Legal',
        'destination' => 'Destinations',
        'city' => 'Cities',
        'tour' => 'Tours',
        'post' => 'Magazine',
        'faq' => 'FAQs',
        'testimonial' => 'Testimonials',
    ];

    public const FIXED_ENTRIES = [
        'globals' => ['globals' => 'Site identity'],
        'page' => [
            'home' => 'Home', 'about-us' => 'About us', 'destinations' => 'Destinations',
            'tours' => 'Tours', 'tailor-made' => 'Tailor-made', 'contact' => 'Contact',
            'magazine' => 'Magazine', 'faq' => 'FAQ', 'country' => 'Country template',
        ],
        'legal' => ['privacy' => 'Privacy policy', 'terms' => 'Terms and conditions'],
    ];

    protected $hidden = ['logo_path'];

    public function logoUrl(): ?string
    {
        return $this->logo_path ? route('website-studio.logo', ['filename' => basename($this->logo_path)]) : null;
    }

    protected function casts(): array
    {
        return ['payload' => 'array', 'published_at' => 'datetime', 'featured' => 'boolean'];
    }

    /** @param Builder<WebsiteContent> $query */
    #[Scope]
    protected function published(Builder $query): void
    {
        $query->where('published_at', '<=', now());
    }

    /** @return BelongsTo<TravelPackage, $this> */
    public function travelPackage(): BelongsTo
    {
        return $this->belongsTo(TravelPackage::class);
    }
}
