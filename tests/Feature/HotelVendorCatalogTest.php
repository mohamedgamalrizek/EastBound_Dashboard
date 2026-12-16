<?php

use App\Models\Hotel;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vendor;
use Inertia\Testing\AssertableInertia as Assert;

it('promotes a hotel vendor into the catalog and returns it to pending after deletion', function () {
    $vendor = Vendor::factory()->create(['name' => 'New Nile Hotel', 'type' => 'Hotel']);
    $this->actingAs(User::factory()->create(['role' => 'reservation']));
    $this->get(route('hotels.index'))->assertInertia(fn (Assert $page) => $page->has('pendingHotels', 1));
    $payload = ['name' => $vendor->name, 'city' => 'Luxor', 'country' => 'Egypt', 'category' => '5 Stars', 'room_categories' => ['Standard'], 'children_policy' => '', 'supplements' => []];
    $this->post(route('hotels.store'), $payload)->assertSessionHasNoErrors();
    $hotel = Hotel::where('name', $vendor->name)->firstOrFail();
    $this->get(route('hotels.index'))->assertInertia(fn (Assert $page) => $page->has('pendingHotels', 0));
    $this->post(route('hotels.store'), $payload)->assertSessionHasErrors('name');
    $this->delete(route('hotels.destroy', $hotel))->assertSessionHasNoErrors();
    expect($vendor->fresh())->not->toBeNull();
    $this->get(route('hotels.index'))->assertInertia(fn (Assert $page) => $page->has('pendingHotels', 1));
});

it('rejects hotels without a hotel vendor and protects hotels used by quotations', function () {
    $this->actingAs(User::factory()->create(['role' => 'reservation']));
    $payload = ['name' => 'Unregistered', 'city' => 'Luxor', 'country' => 'Egypt', 'category' => '5 Stars', 'room_categories' => ['Standard'], 'children_policy' => '', 'supplements' => []];
    $this->post(route('hotels.store'), $payload)->assertSessionHasErrors('name');
    $hotel = Hotel::factory()->create(['name' => 'Existing Hotel', 'city' => 'Luxor', 'room_categories' => ['Standard', 'Suite']]);
    Trip::factory()->create(['program' => [['kind' => 'hotel', 'name' => $hotel->name, 'rooms' => 'Standard Double']]]);
    $this->delete(route('hotels.destroy', $hotel))->assertSessionHasErrors('hotel');
    $this->post(route('hotels.store'), [...$payload, 'id' => $hotel->id, 'name' => $hotel->name, 'city' => 'Cairo'])->assertSessionHasErrors('city');
    $this->post(route('hotels.store'), [...$payload, 'id' => $hotel->id, 'name' => $hotel->name, 'room_categories' => ['Suite']])->assertSessionHasErrors('room_categories');
    $this->actingAs(User::factory()->create(['role' => 'rep']))->delete(route('hotels.destroy', $hotel))->assertForbidden();
});
