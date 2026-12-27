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
    $this->get(route('hotels.show', $hotel))->assertInertia(fn (Assert $page) => $page->where('hotel.vendor_id', $vendor->id));
    $this->get(route('accounting.index', ['view' => 'vendors', 'vendor' => $vendor->id]))
        ->assertInertia(fn (Assert $page) => $page->where('selectedVendorId', $vendor->id)->where('vendors.0.catalog_hotel_id', $hotel->id));
    $this->post(route('accounting.vendor'), ['id' => $vendor->id, 'name' => $vendor->name, 'type' => 'Other'])
        ->assertSessionHasErrors('type');
    $this->post(route('hotels.store'), $payload)->assertSessionHasErrors('name');
    $this->delete(route('hotels.destroy', $hotel))->assertSessionHasNoErrors();
    expect($vendor->fresh())->not->toBeNull();
    $this->get(route('hotels.index'))->assertInertia(fn (Assert $page) => $page->has('pendingHotels', 1));
    $this->get(route('accounting.index', ['view' => 'vendors']))
        ->assertInertia(fn (Assert $page) => $page->where('vendors.0.catalog_hotel_id', null));
});

it('rejects hotels without a hotel vendor and protects hotels used by quotations', function () {
    $this->actingAs(User::factory()->create(['role' => 'reservation']));
    $payload = ['name' => 'Unregistered', 'city' => 'Luxor', 'country' => 'Egypt', 'category' => '5 Stars', 'room_categories' => ['Standard'], 'children_policy' => '', 'supplements' => []];
    $this->post(route('hotels.store'), $payload)->assertSessionHasErrors('name');
    $hotel = Hotel::factory()->create(['name' => 'Existing Hotel', 'city' => 'Luxor', 'room_categories' => ['Standard', 'Suite']]);
    Trip::factory()->create(['program' => [['kind' => 'hotel', 'name' => mb_strtolower($hotel->name), 'rooms' => 'Standard Double']]])->delete();
    $this->delete(route('hotels.destroy', $hotel))->assertSessionHasErrors('hotel');
    $this->post(route('hotels.store'), [...$payload, 'id' => $hotel->id, 'name' => $hotel->name, 'city' => 'Cairo'])->assertSessionHasErrors('city');
    $this->post(route('hotels.store'), [...$payload, 'id' => $hotel->id, 'name' => $hotel->name, 'room_categories' => ['Suite']])->assertSessionHasErrors('room_categories');
    $this->actingAs(User::factory()->create(['role' => 'rep']))->delete(route('hotels.destroy', $hotel))->assertForbidden();
});

it('opens newly added hotels and persists contract seasons, room types and supplements', function () {
    $vendor = Vendor::factory()->create(['name' => 'River Hotel', 'type' => 'Hotel', 'country' => 'Jordan']);
    $this->actingAs(User::factory()->create(['role' => 'reservation']));
    $this->post(route('hotels.store'), ['name' => $vendor->name, 'city' => 'Amman'])->assertSessionHasNoErrors();
    $hotel = Hotel::where('name', $vendor->name)->sole();

    expect($hotel->country)->toBe('Jordan');
    $this->get(route('hotels.show', $hotel))->assertInertia(fn (Assert $page) => $page
        ->component('Hotels')
        ->where('hotel.id', $hotel->id)
        ->where('hotel.room_categories', ['Standard Room'])
        ->where('hotel.room_types.1.name', 'Double'));

    $contract = [
        'id' => $hotel->id,
        'name' => $hotel->name,
        'city' => 'Amman',
        'country' => 'Jordan',
        'category' => '5 Stars Deluxe',
        'room_categories' => ['Standard Room', 'Suite'],
        'room_types' => [['name' => 'Family', 'capacity' => 4]],
        'rate_periods' => [[
            'room' => 'Suite',
            'season' => 'Summer',
            'ranges' => [['from' => '2027-06-01', 'to' => '2027-06-15'], ['from' => '2027-07-01', 'to' => '2027-07-15']],
            'rates' => ['Family' => 8250],
        ]],
        'supplements' => [['name' => 'Gala', 'date' => '2027-07-12', 'basis' => 'pp', 'cost_cents' => 2500]],
    ];

    $this->from(route('hotels.show', $hotel))->post(route('hotels.store'), $contract)
        ->assertRedirect(route('hotels.show', $hotel))->assertSessionHasNoErrors();
    expect($hotel->fresh()->rate_periods)->toBe($contract['rate_periods'])
        ->and($hotel->fresh()->supplements)->toBe($contract['supplements']);

    $broken = $contract;
    $broken['rate_periods'][0]['ranges'][0]['to'] = '2027-05-31';
    $this->post(route('hotels.store'), $broken)->assertSessionHasErrors('rate_periods');

    $rep = User::factory()->create(['role' => 'rep']);
    $trip = Trip::factory()->create(['owner_id' => $rep->id, 'nationality' => 'Egyptian']);
    $this->actingAs($rep)->get(route('hotels.show', $hotel))->assertOk();
    $this->post(route('hotels.store'), $contract)->assertForbidden();
    $this->get(route('trips.show', $trip))->assertInertia(fn (Assert $page) => $page
        ->where('hotels.0.room_types.0.capacity', 4)
        ->where('hotels.0.rate_periods.0.rates.Family', 8250)
        ->where('hotels.0.supplements.0.cost_cents', 2500));
    $this->post(route('trips.update', $trip), [
        'action' => 'save',
        'price_cents' => 200000,
        'program' => [[
            'kind' => 'hotel', 'city' => 'Amman', 'name' => $hotel->name,
            'date' => '2027-06-01', 'end' => '2027-06-02', 'rooms' => 'Suite · Family',
            'room_list' => [['category' => 'Suite', 'type' => 'Family']], 'pax' => 4,
            'hotel_supplements' => ['Gala'],
        ]],
    ])->assertSessionHasNoErrors();
    expect($trip->fresh()->program[0]['room_list'][0]['type'])->toBe('Family');
});

it('prices activities by city for quotations and keeps the catalog read-only for sales', function () {
    $this->actingAs(User::factory()->create(['role' => 'reservation']));
    foreach (['Cairo' => 5500, 'Luxor' => 7200, 'Amman' => 8200] as $city => $cost) {
        $this->post(route('hotels.activity'), ['city' => $city, 'name' => 'City tour', 'cost_cents' => $cost])->assertSessionHasNoErrors();
    }
    $this->post(route('hotels.activity'), ['city' => 'Cairo', 'name' => 'City tour', 'cost_cents' => 7500])->assertSessionHasNoErrors();
    $this->assertDatabaseCount('activity_rates', 3);
    $this->assertDatabaseHas('activity_rates', ['city' => 'Cairo', 'cost_cents' => 7500]);

    $rep = User::factory()->create(['role' => 'rep']);
    $trip = Trip::factory()->create(['owner_id' => $rep->id]);
    $this->actingAs($rep)->post(route('hotels.activity'), ['city' => 'Cairo', 'name' => 'City tour', 'cost_cents' => 1])->assertForbidden();
    $this->get(route('trips.show', $trip))->assertInertia(fn (Assert $page) => $page
        ->has('activities', 3)
        ->where('activities.1.city', 'Cairo')
        ->where('activities.1.cost_cents', 7500));
});

it('deletes unused vendors separately while preserving suppliers and financial history', function () {
    $accounting = User::factory()->create(['role' => 'accounting']);
    $unused = Vendor::factory()->create();
    $linked = Vendor::factory()->create();
    $hotel = Hotel::factory()->create(['name' => $linked->name]);
    $paid = Vendor::factory()->create(['type' => 'Transport']);
    $reserved = Vendor::factory()->create(['type' => 'Activity']);
    $quoted = Vendor::factory()->create(['type' => 'Hotel']);
    Trip::factory()->create(['program' => [['kind' => 'activity', 'vendor' => $reserved->name]]]);
    Trip::factory()->create(['program' => [['kind' => 'hotel', 'name' => mb_strtolower($quoted->name)]]])->delete();
    $this->actingAs($accounting)->post(route('accounting.transaction', $paid), [
        'type' => 'Advance paid to vendor', 'amount_cents' => 100, 'date' => today()->toDateString(),
    ])->assertSessionHasNoErrors();

    foreach ([$linked, $paid, $reserved, $quoted] as $vendor) {
        $this->delete(route('accounting.destroyVendor', $vendor))->assertSessionHasErrors('vendor');
        $this->assertModelExists($vendor);
    }
    $this->actingAs(User::factory()->create(['role' => 'reservation']))
        ->delete(route('hotels.destroy', $hotel))->assertRedirect(route('hotels.index'));
    $this->assertModelExists($linked);
    $this->delete(route('accounting.destroyVendor', $unused))->assertForbidden();
    $this->actingAs($accounting)->delete(route('accounting.destroyVendor', $unused))
        ->assertRedirect(route('accounting.index', ['view' => 'vendors']));
    $this->assertModelMissing($unused);
});
