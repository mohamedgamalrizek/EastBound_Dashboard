<?php

use App\Models\Trip;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('saves the day-by-day itinerary in order on the lead file', function () {
    $rep = User::factory()->create(['role' => 'rep']);
    $trip = Trip::factory()->for($rep, 'owner')->create(['price_cents' => 120000]);
    $days = [
        ['city' => 'Cairo', 'title' => 'Meet at the airport', 'description' => 'Transfer to the hotel.', 'meals' => 'Dinner'],
        ['city' => 'Giza', 'title' => 'Visit the pyramids', 'description' => null, 'meals' => 'Breakfast'],
    ];
    $requirements = [
        'action' => 'requirements', 'destination' => 'Cairo & Giza', 'arrival' => '2027-06-01',
        'departure' => '2027-06-02', 'budget_cents' => 200000, 'hotel_level' => '5 Stars Luxury',
        'itinerary' => $days,
    ];

    $this->actingAs($rep)->post(route('trips.update', $trip), $requirements)->assertSessionHasNoErrors();
    expect($trip->fresh()->itinerary)->toEqual($days);
    expect($trip->fresh()->price_cents)->toBe(120000);

    $this->get(route('trips.show', $trip))->assertInertia(fn (Assert $page) => $page
        ->component('Trip')
        ->where('trip.itinerary.0.title', 'Meet at the airport')
        ->where('trip.itinerary.1.meals', 'Breakfast'));

    $trip->forceFill(['stage' => 'pending_approval'])->save();
    $this->post(route('trips.update', $trip), [...$requirements, 'itinerary' => []])->assertSessionHasErrors('action');
    expect($trip->fresh()->itinerary)->toEqual($days);
});

it('shows when a booked trip can issue a confirmation letter and when all bills are settled', function () {
    $rep = User::factory()->create(['role' => 'rep']);
    $trip = Trip::factory()->for($rep, 'owner')->create([
        'stage' => 'booked', 'price_cents' => 10000, 'order_code' => 'SO-TEST',
        'payments' => [['status' => 'confirmed', 'amount_cents' => 10000]],
        'program' => [['status' => 'booked', 'cost_cents' => 7000, 'installments' => [['paid' => false]]]],
    ]);

    $this->actingAs($rep)->get(route('trips.show', $trip))->assertInertia(fn (Assert $page) => $page
        ->where('trip.confirmation_ready', true)
        ->where('trip.all_paid', false)
        ->missing('trip.program.0.cost_cents')
        ->missing('trip.program.0.installments'));

    $trip->forceFill(['program' => [['status' => 'booked', 'installments' => [['paid' => true]]]]])->save();

    $this->get(route('trips.show', $trip))->assertInertia(fn (Assert $page) => $page
        ->where('trip.confirmation_ready', true)
        ->where('trip.all_paid', true));
});

it('records follow-up details and lets a manager reassign a lost lead', function () {
    $rep = User::factory()->create(['role' => 'rep']);
    $manager = User::factory()->create(['role' => 'manager']);
    $trip = Trip::factory()->for($rep, 'owner')->create();

    $this->actingAs($rep)->post(route('trips.update', $trip), [
        'action' => 'followup', 'note' => 'Client needs revised dates.', 'channel' => 'WhatsApp',
        'outcome' => 'Asked for changes', 'next_date' => '2027-05-20', 'next_step' => 'Send updated dates',
    ])->assertSessionHasNoErrors();

    expect($trip->fresh()->history[0]['followup']['next_step'])->toBe('Send updated dates');

    $this->post(route('trips.update', $trip), [
        'action' => 'lose', 'reason' => 'Dates not available', 'note' => 'Unable to travel in June.',
    ])->assertSessionHasNoErrors();
    expect($trip->fresh()->stage)->toBe('lost');

    $this->post(route('trips.update', $trip), ['action' => 'reopen', 'owner_id' => $rep->id])->assertForbidden();

    $this->actingAs($manager)->get(route('trips.index', ['view' => 'lost']))->assertInertia(fn (Assert $page) => $page
        ->component('Sales')
        ->where('trips.data.0.id', $trip->id));

    $this->post(route('trips.update', $trip), ['action' => 'reopen', 'owner_id' => $rep->id])->assertSessionHasNoErrors();
    expect($trip->fresh()->stage)->toBe('new');
});

it('keeps room categories and capacities when saving the quotation program', function () {
    $rep = User::factory()->create(['role' => 'rep']);
    $trip = Trip::factory()->for($rep, 'owner')->create();
    $roomList = [['category' => 'Garden view', 'type' => 'DBL'], ['category' => 'Standard', 'type' => 'SGL']];

    $this->actingAs($rep)->post(route('trips.update', $trip), [
        'action' => 'save', 'price_cents' => 120000,
        'program' => [[
            'kind' => 'hotel', 'city' => 'Cairo', 'name' => 'Nile Hotel',
            'date' => '2027-06-01', 'end' => '2027-06-03', 'pax' => 3,
            'rooms' => 'Garden view · DBL, Standard · SGL', 'room_list' => $roomList,
        ]],
    ])->assertSessionHasNoErrors();

    expect($trip->fresh()->program[0]['room_list'])->toEqual($roomList);
    expect($trip->fresh()->program[0]['rooms'])->toBe('Garden view · DBL, Standard · SGL');
});
