<?php

use App\Models\TravelPackage;
use App\Models\User;
use App\Models\WebsiteContent;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

it('opens one Website Studio page for the manager and exposes only public package fields to the editor', function () {
    $manager = User::factory()->create(['role' => 'gm']);
    $package = TravelPackage::factory()->create(['active' => true]);
    TravelPackage::factory()->create(['active' => false]);

    $this->actingAs($manager)->get(route('website-studio.index', ['kind' => 'tour']))->assertInertia(fn (Assert $page) => $page
        ->component('WebsiteStudio')
        ->where('kind', 'tour')
        ->where('canEdit', true)
        ->has('packages', 1)
        ->where('packages.0.id', $package->id)
        ->missing('packages.0.adult_cents')
        ->missing('packages.0.adult_cost_cents'));
});

it('limits Website Studio to settings managers and read-only executives', function () {
    $rep = User::factory()->create(['role' => 'rep']);
    $ceo = User::factory()->create(['role' => 'ceo']);

    $this->get(route('website-studio.index'))->assertRedirect(route('login'));
    $this->actingAs($rep)->get(route('website-studio.index'))->assertForbidden();
    $this->post(route('website-studio.save'), [])->assertForbidden();
    $this->actingAs($ceo)->get(route('website-studio.index'))
        ->assertInertia(fn (Assert $page) => $page->where('canEdit', false));
    $this->post(route('website-studio.save'), [])->assertForbidden();
});

it('publishes website editorial changes and rejects stale saves or URL changes', function () {
    $this->actingAs(User::factory()->create(['role' => 'gm']));
    $payload = [
        'kind' => 'page', 'slug' => 'home', 'title' => 'Eastbound home', 'featured' => false, 'sort_order' => 0,
        'payload' => '{"sections":[{"type":"hero","title":"Explore Egypt"}]}',
    ];

    $this->post(route('website-studio.save'), $payload)->assertSessionHasNoErrors();
    $entry = WebsiteContent::query()->sole();
    expect($entry->published_at)->toBeNull();
    $this->getJson('/api/v1/website/pages/home')->assertJsonPath('data.page', null);

    $edit = [...$payload, 'id' => $entry->id, 'version' => $entry->version, 'published_at' => now()->subMinute()->format('Y-m-d\TH:i')];
    $this->post(route('website-studio.save'), $edit)->assertRedirect(route('website-studio.index', ['kind' => 'page', 'entry' => $entry->id]));
    $this->getJson('/api/v1/website/pages/home')->assertJsonPath('data.page.sections.0.title', 'Explore Egypt');
    $this->post(route('website-studio.save'), [...$edit, 'title' => 'Stale edit'])->assertSessionHasErrors('version');
    $this->post(route('website-studio.save'), [...$edit, 'version' => 2, 'slug' => 'contact'])->assertSessionHasErrors('version');
    expect($entry->fresh()->title)->toBe('Eastbound home');

    $this->post(route('website-studio.save'), [...$edit, 'version' => 2, 'published_at' => null])->assertSessionHasNoErrors();
    $this->getJson('/api/v1/website/pages/home')->assertJsonPath('data.page', null);
});

it('rejects unsupported slugs, malformed content and invalid country-city associations', function () {
    $this->actingAs(User::factory()->create(['role' => 'gm']));
    WebsiteContent::factory()->create(['kind' => 'destination', 'slug' => 'egypt']);
    WebsiteContent::factory()->create(['kind' => 'destination', 'slug' => 'jordan']);
    WebsiteContent::factory()->create(['kind' => 'city', 'slug' => 'petra', 'scope' => 'jordan']);
    $payload = ['kind' => 'page', 'slug' => 'home', 'title' => 'Home', 'featured' => false, 'sort_order' => 0, 'payload' => '{}'];

    $this->post(route('website-studio.save'), [...$payload, 'slug' => 'new-page'])->assertSessionHasErrors('slug');
    $this->post(route('website-studio.save'), [...$payload, 'payload' => '[]'])->assertSessionHasErrors('payload');
    $this->post(route('website-studio.save'), [...$payload, 'payload' => '{"sections":"not a list"}'])->assertSessionHasErrors('sections');
    $this->post(route('website-studio.save'), [
        ...$payload, 'kind' => 'tour', 'slug' => 'tour', 'tour_type' => 'package', 'duration' => 5,
        'destination_slug' => 'egypt', 'city_slug' => 'petra',
    ])->assertSessionHasErrors('city_slug');

    $this->post(route('website-studio.save'), [
        ...$payload, 'kind' => 'globals', 'slug' => 'globals',
        'payload' => '{"navigation":[{"label":"Invalid","url":"javascript:alert(1)"}]}',
    ])->assertSessionHasErrors('navigation.0.url');

    $this->post(route('website-studio.save'), [
        ...$payload, 'kind' => 'globals', 'slug' => 'globals',
        'payload' => '{"navigation":[{"label":"Home","url":"/"},{"label":"Destinations","url":"https://example.test/destinations"}]}',
    ])->assertSessionHasNoErrors();
    expect(WebsiteContent::query()->count())->toBe(4);
});

it('uploads a website logo, keeps drafts private and serves the published image through the existing globals response', function () {
    Storage::fake('local');
    $editor = User::factory()->create(['role' => 'gm']);
    $data = [
        'kind' => 'globals', 'slug' => 'globals', 'title' => 'Site identity',
        'featured' => false, 'sort_order' => 0,
        'payload' => '{"brand":{"name":"Eastbound","logo":"https://example.test/old.png"}}',
    ];

    $this->actingAs($editor)->post(route('website-studio.save'), [
        ...$data, 'logo' => UploadedFile::fake()->image('logo.png', 240, 160),
    ])->assertSessionHasNoErrors();

    $entry = WebsiteContent::query()->sole();
    $draftLogo = $entry->logo_path;
    $draftUrl = $entry->logoUrl();
    Storage::disk('local')->assertExists($draftLogo);
    $this->get($draftUrl)->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->app['auth']->forgetGuards();
    $this->get($draftUrl)->assertNotFound();
    $this->getJson('/api/v1/website/globals')->assertJsonPath('data.brand.logo', null);

    $this->actingAs($editor)->post(route('website-studio.save'), [
        ...$data, 'id' => $entry->id, 'version' => $entry->version,
        'published_at' => now()->subMinute()->format('Y-m-d\TH:i'),
        'logo' => UploadedFile::fake()->image('replacement.jpg', 240, 160),
    ])->assertSessionHasNoErrors();

    $entry->refresh();
    Storage::disk('local')->assertMissing($draftLogo);
    $this->app['auth']->forgetGuards();
    $this->get($draftUrl)->assertNotFound();
    $this->get($entry->logoUrl())->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $this->getJson('/api/v1/website/globals')
        ->assertJsonPath('data.brand.logo', $entry->logoUrl())
        ->assertJsonMissingPath('data.logo_path');
});

it('rejects non-image logo uploads and logo uploads for other content types', function () {
    Storage::fake('local');
    $editor = User::factory()->create(['role' => 'gm']);
    $data = [
        'kind' => 'globals', 'slug' => 'globals', 'title' => 'Site identity',
        'featured' => false, 'sort_order' => 0, 'payload' => '{}',
    ];

    $this->actingAs($editor)->post(route('website-studio.save'), [
        ...$data, 'logo' => UploadedFile::fake()->create('document.pdf', 5, 'application/pdf'),
    ])->assertSessionHasErrors('logo');
    $this->post(route('website-studio.save'), [
        ...$data, 'kind' => 'page', 'slug' => 'home', 'logo' => UploadedFile::fake()->image('logo.png'),
    ])->assertSessionHasErrors('logo');

    expect(WebsiteContent::query()->count())->toBe(0);
    expect(Storage::disk('local')->allFiles())->toBe([]);
});
