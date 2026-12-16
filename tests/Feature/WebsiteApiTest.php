<?php

use App\Models\WebsiteContent;

beforeEach(function () {
    config(['services.website.app_key' => null]);
});

it('matches the collection’s shared, page, legal and active content envelopes', function () {
    WebsiteContent::factory()->published()->create([
        'kind' => 'globals', 'slug' => 'globals',
        'payload' => ['brand' => ['name' => 'Eastbound'], 'header' => ['message' => 'Welcome'], 'navigation' => [['label' => 'Home', 'url' => '/']]],
    ]);
    WebsiteContent::factory()->published()->create([
        'kind' => 'page', 'slug' => 'home',
        'payload' => ['sections' => [['type' => 'hero', 'title' => 'Discover Egypt']]],
    ]);
    WebsiteContent::factory()->published()->create(['kind' => 'legal', 'slug' => 'privacy', 'body' => 'Our privacy policy.']);
    WebsiteContent::factory()->published()->create(['kind' => 'faq', 'body' => 'Private transfers are available.']);
    WebsiteContent::factory()->create(['kind' => 'faq']);
    WebsiteContent::factory()->published()->create(['kind' => 'testimonial', 'body' => 'An excellent experience.']);

    $this->getJson('/api/v1/website/globals')->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.brand.name', 'Eastbound')
        ->assertJsonPath('data.navigation.0.url', '/')
        ->assertJsonStructure(['data' => ['header', 'footer', 'contact']]);

    $this->getJson('/api/v1/website/pages/home')->assertOk()->assertJsonPath('data.page.sections.0.title', 'Discover Egypt');
    foreach (['about-us', 'destinations', 'tours', 'tailor-made', 'contact', 'magazine', 'faq', 'country'] as $slug) {
        $this->getJson('/api/v1/website/pages/'.$slug)->assertOk()->assertJsonPath('success', true)->assertJsonPath('data.page', null);
    }
    $this->getJson('/api/v1/website/pages/unknown')->assertNotFound()->assertJsonPath('success', false);
    $this->getJson('/api/v1/website/legal/privacy')->assertOk()->assertJsonPath('data.body', 'Our privacy policy.');
    $this->getJson('/api/v1/website/legal/terms')->assertNotFound();
    $this->getJson('/api/v1/website/faqs')->assertOk()->assertJsonCount(1, 'data.faqs')->assertJsonPath('data.faqs.0.answer', 'Private transfers are available.');
    $this->getJson('/api/v1/website/testimonials')->assertOk()->assertJsonPath('data.testimonials.0.quote', 'An excellent experience.');
});

it('discovers country and city slugs and scopes city details to their published destination', function () {
    WebsiteContent::factory()->published()->create(['slug' => 'egypt']);
    WebsiteContent::factory()->published()->create(['slug' => 'jordan']);
    WebsiteContent::factory()->create(['slug' => 'morocco']);
    WebsiteContent::factory()->published()->create(['kind' => 'city', 'slug' => 'cairo', 'scope' => 'egypt']);
    WebsiteContent::factory()->create(['kind' => 'city', 'slug' => 'luxor', 'scope' => 'egypt']);
    WebsiteContent::factory()->published()->create(['kind' => 'city', 'slug' => 'rabat', 'scope' => 'morocco']);

    $this->getJson('/api/v1/website/destinations')->assertOk()->assertJsonCount(2, 'data.destinations')->assertJsonPath('data.destinations.0.slug', 'egypt');
    $this->getJson('/api/v1/website/destinations/egypt')->assertOk()->assertJsonCount(1, 'data.destination.cities')->assertJsonPath('data.destination.cities.0.slug', 'cairo');
    $this->getJson('/api/v1/website/destinations/egypt/cities/cairo')->assertOk()->assertJsonPath('data.city.slug', 'cairo');
    $this->getJson('/api/v1/website/destinations/jordan/cities/cairo')->assertNotFound();
    $this->getJson('/api/v1/website/destinations/egypt/cities/luxor')->assertNotFound();
    $this->getJson('/api/v1/website/destinations/morocco/cities/rabat')->assertNotFound();
});

it('filters and paginates published enquiry-only tours without exposing commercial fields', function () {
    WebsiteContent::factory()->published()->create([
        'kind' => 'tour', 'slug' => 'nile-week', 'title' => 'Nile Week', 'destination_slug' => 'egypt',
        'city_slug' => 'cairo', 'tour_type' => 'package', 'featured' => true, 'duration' => 7,
        'payload' => [
            'price' => 1500, 'bookingMode' => 'instant', 'child_price' => 500, 'single_supplement' => 250,
            'supplier_cost' => 700, 'margin' => 200, 'itinerary' => [['title' => 'Arrive in Cairo', 'supplierCost' => 150]],
        ],
    ]);
    WebsiteContent::factory()->published()->create([
        'kind' => 'tour', 'slug' => 'museum-day', 'title' => 'Museum Day', 'destination_slug' => 'egypt',
        'city_slug' => 'cairo', 'tour_type' => 'day-tour', 'duration' => 1,
    ]);
    WebsiteContent::factory()->create(['kind' => 'tour', 'slug' => 'hidden']);

    $this->getJson('/api/v1/website/tours?page=1&per_page=1&sort=duration_asc')
        ->assertOk()->assertJsonPath('data.tours.0.slug', 'museum-day')->assertJsonPath('data.pagination.total', 2);
    $this->getJson('/api/v1/website/tours?destination=egypt&city=cairo&page=1&per_page=12')
        ->assertOk()->assertJsonCount(2, 'data.tours');
    $this->getJson('/api/v1/website/tours?destination=egypt&city=cairo&type=package&featured=1&search=Nile&duration_min=5&duration_max=8')
        ->assertOk()->assertJsonCount(1, 'data.tours')->assertJsonPath('data.tours.0.slug', 'nile-week')
        ->assertJsonPath('data.tours.0.price', null)->assertJsonPath('data.tours.0.bookingMode', 'enquiry');
    $this->getJson('/api/v1/website/tours/nile-week')
        ->assertOk()->assertJsonPath('data.tour.price', null)->assertJsonPath('data.tour.bookingMode', 'enquiry')
        ->assertJsonPath('data.tour.itinerary.0.title', 'Arrive in Cairo')
        ->assertJsonMissingPath('data.tour.child_price')->assertJsonMissingPath('data.tour.single_supplement')
        ->assertJsonMissingPath('data.tour.supplier_cost')->assertJsonMissingPath('data.tour.margin')
        ->assertJsonMissingPath('data.tour.itinerary.0.supplierCost');
    $this->getJson('/api/v1/website/tours/hidden')->assertNotFound();
    $this->getJson('/api/v1/website/tours?per_page=51&duration_min=0&sort=price')->assertUnprocessable()
        ->assertJsonValidationErrors(['per_page', 'duration_min', 'sort']);
    $this->getJson('/api/v1/website/tours?duration_min=9&duration_max=3')->assertUnprocessable()->assertJsonValidationErrors('duration_max');
});

it('lists matching magazine articles newest first and withholds future articles', function () {
    WebsiteContent::factory()->create([
        'kind' => 'post', 'slug' => 'old', 'title' => 'Egypt on the Nile', 'category' => 'Travel',
        'published_at' => now()->subDay(),
    ]);
    WebsiteContent::factory()->published()->create([
        'kind' => 'post', 'slug' => 'new', 'title' => 'Egypt by Train', 'category' => 'Travel', 'body' => '# Cairo to Luxor',
    ]);
    WebsiteContent::factory()->create([
        'kind' => 'post', 'slug' => 'future', 'title' => 'Egypt in Winter', 'category' => 'Travel',
        'published_at' => now()->addDay(),
    ]);
    WebsiteContent::factory()->published()->create(['kind' => 'post', 'slug' => 'food', 'title' => 'Egypt for Foodies', 'category' => 'Food']);

    $this->getJson('/api/v1/website/magazine?page=1&per_page=9&search=Egypt&category=Travel')
        ->assertOk()->assertJsonCount(2, 'data.posts')->assertJsonPath('data.posts.0.slug', 'new');
    $this->getJson('/api/v1/website/magazine/new')->assertOk()->assertJsonPath('data.post.content', '# Cairo to Luxor');
    $this->getJson('/api/v1/website/magazine/future')->assertNotFound();
});

it('accepts a website app key only when the integration is configured to require one', function () {
    config(['services.website.app_key' => 'website-key-for-test']);

    $this->getJson('/api/v1/website/globals')->assertUnauthorized();
    $this->getJson('/api/v1/website/globals', ['X-App-Key' => 'invalid'])->assertUnauthorized();
    $this->getJson('/api/v1/website/globals', ['X-App-Key' => 'website-key-for-test'])->assertOk()->assertJsonPath('success', true);
});
