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
        'action' => 'requirements', 'nationality' => 'Egyptian', 'destination' => 'Cairo & Giza', 'arrival' => '2027-06-01',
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

it('lists assigned open clients with their latest real follow-up and scopes the list to the sales owner', function () {
    $this->travelTo(now()->setDate(2027, 5, 20)->startOfDay());
    $rep = User::factory()->create(['role' => 'rep']);
    $otherRep = User::factory()->create(['role' => 'rep', 'team' => 'English Sales']);
    $lead = Trip::factory()->for($rep, 'owner')->create(['stage' => 'changes', 'interest' => 'Nile cruise', 'history' => [
        ['at' => '2027-05-18T12:00:00Z', 'by' => $rep->name, 'message' => 'Sent the quotation', 'followup' => ['next_date' => '2027-05-19']],
        ['at' => '2027-05-19T12:00:00Z', 'by' => $rep->name, 'message' => 'Waiting for a reply', 'followup' => ['channel' => 'WhatsApp', 'outcome' => 'No reply yet', 'next_date' => '2027-05-20', 'next_step' => 'Call the client']],
        ['at' => '2027-05-19T13:00:00Z', 'by' => $rep->name, 'message' => 'Requirements saved'],
    ]]);
    $otherLead = Trip::factory()->for($otherRep, 'owner')->create(['stage' => 'accepted']);
    Trip::factory()->create(['owner_id' => null, 'stage' => 'new']);
    Trip::factory()->for($rep, 'owner')->create(['stage' => 'sales_order', 'order_code' => 'SO-1']);
    Trip::factory()->for($rep, 'owner')->create(['stage' => 'lost']);
    Trip::factory()->for($rep, 'owner')->create(['stage' => 'new'])->delete();

    $this->actingAs($rep)->get(route('trips.followups'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('FollowUps')
            ->where('showOwner', false)
            ->where('today', '2027-05-20')
            ->where('flow.counts.Follow-ups', 1)
            ->has('leads', 1)
            ->where('leads.0.id', $lead->id)
            ->where('leads.0.interest', 'Nile cruise')
            ->where('leads.0.latest_followup.message', 'Waiting for a reply')
            ->where('leads.0.latest_followup.followup.channel', 'WhatsApp')
            ->where('leads.0.latest_followup.followup.next_date', '2027-05-20')
            ->missing('leads.0.history'));

    $this->actingAs(User::factory()->create(['role' => 'manager']))->get(route('trips.followups'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('showOwner', true)->has('leads', 2)
            ->where('leads.1.id', $otherLead->id)
            ->where('leads.1.owner.team', 'English Sales')
            ->where('leads.1.latest_followup', null));
});

it('updates the open-client list after saving a follow-up from the table', function () {
    $rep = User::factory()->create(['role' => 'rep']);
    $lead = Trip::factory()->for($rep, 'owner')->create(['stage' => 'approved']);
    $url = route('trips.followups');

    $this->actingAs($rep)->from($url)->post(route('trips.update', $lead), [
        'action' => 'followup', 'channel' => 'Call', 'outcome' => 'Ready to pay',
        'note' => 'Client asked for payment details', 'next_date' => '2027-05-22', 'next_step' => 'Send bank details',
    ])->assertSessionHasNoErrors()->assertRedirect($url);

    $this->get($url)->assertInertia(fn (Assert $page) => $page
        ->where('leads.0.latest_followup.by', $rep->name)
        ->where('leads.0.latest_followup.message', 'Client asked for payment details')
        ->where('leads.0.latest_followup.followup.outcome', 'Ready to pay')
        ->where('leads.0.latest_followup.followup.next_step', 'Send bank details'));
});

it('keeps follow-ups out of accounting and rejects new records for unassigned leads and sales orders', function () {
    $rep = User::factory()->create(['role' => 'rep']);
    $order = Trip::factory()->for($rep, 'owner')->create(['stage' => 'sales_order', 'order_code' => 'SO-1']);
    $unassigned = Trip::factory()->create(['owner_id' => null, 'stage' => 'new']);
    $payload = ['action' => 'followup', 'note' => 'Called the client'];

    $this->actingAs(User::factory()->create(['role' => 'accounting']))->get(route('trips.followups'))->assertForbidden();
    $this->actingAs($rep)->post(route('trips.update', $order), $payload)->assertSessionHasErrors('action');
    $this->actingAs(User::factory()->create(['role' => 'gm']))->post(route('trips.update', $unassigned), $payload)
        ->assertSessionHasErrors('action');
});

it('keeps room categories and capacities when saving the quotation program', function () {
    $rep = User::factory()->create(['role' => 'rep']);
    $trip = Trip::factory()->for($rep, 'owner')->create(['nationality' => 'Egyptian']);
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
