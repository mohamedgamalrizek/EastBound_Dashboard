<?php

use App\Models\PartnerBooking;
use App\Models\Trip;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
});

it('shows financial metrics only to the general manager', function () {
    $trip = Trip::factory()->create(['stage' => 'booked', 'order_code' => 'SO-1', 'price_cents' => 10000, 'program' => [['status' => 'booked', 'cost_cents' => 9000, 'vendor' => 'Vendor', 'installments' => [['amount_cents' => 4000, 'due' => '2020-01-01', 'paid' => false], ['amount_cents' => 5000, 'due' => '2020-01-01', 'paid' => true]]]], 'payments' => [['status' => 'confirmed', 'amount_cents' => 3000]]]);
    $this->actingAs(User::factory()->create(['role' => 'gm']))->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page->where('metrics.revenue', 10000)->where('metrics.profit', 1000)->where('metrics.receivables', 7000)->where('metrics.payables', 4000)->where('metrics.overdue', 1)->has('tasks', 2)->has('pipeline', 9));
    $this->actingAs(User::factory()->create(['role' => 'rep']))->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page->where('metrics', null)->has('tasks', 0)->has('pipeline', 0));
});

it('builds representative tasks per actionable payment and isolates ownership', function () {
    $rep = User::factory()->create();
    Trip::factory()->create(['owner_id' => $rep->id, 'stage' => 'sales_order', 'payments' => [['label' => 'Deposit', 'status' => 'due', 'amount_cents' => 1000, 'due' => now()->subDay()->toDateString()], ['label' => 'Later', 'status' => 'due', 'amount_cents' => 2000, 'due' => now()->addDays(15)->toDateString()], ['label' => 'Submitted', 'status' => 'uploaded', 'amount_cents' => 2000, 'due' => now()->toDateString()]]]);
    Trip::factory()->create(['stage' => 'new']);
    $this->actingAs($rep)->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page->has('tasks', 1)->where('tasks.0.tag', 'Payment overdue'));
});

it('shows verification and close tasks only when accounting can act', function () {
    Trip::factory()->create(['stage' => 'accepted', 'payments' => [['label' => 'Deposit', 'status' => 'uploaded', 'amount_cents' => 5000]]]);
    Trip::factory()->create(['stage' => 'booked', 'departure' => '2020-01-02', 'price_cents' => 10000, 'program' => [['status' => 'booked', 'cost_cents' => 5000, 'installments' => [['paid' => true, 'amount_cents' => 5000, 'due' => '2020-01-01']]]], 'payments' => [['status' => 'confirmed', 'amount_cents' => 10000]]]);
    $this->actingAs(User::factory()->create(['role' => 'accounting']))->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page->has('tasks', 2)->where('tasks.0.tag', 'Verify payment')->where('tasks.1.tag', 'Ready to close'));
});

it('shows B2B sales their pending requests on My Tasks', function () {
    $sales = User::factory()->create(['role' => 'b2bsales']);
    $booking = PartnerBooking::factory()->create(['owner_id' => $sales->id]);
    PartnerBooking::factory()->create();
    $this->actingAs($sales)->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page->component('Dashboard')->has('tasks', 1)->where('tasks.0.tag', 'B2B request')->where('tasks.0.url', route('b2b.index', ['view' => 'bookings', 'booking' => $booking->id]))->where('metrics', null));
});

it('shows unassigned leads to managers and unbooked orders to reservation', function () {
    $rep = User::factory()->create(['team' => 'English Sales']);
    Trip::factory()->create();
    Trip::factory()->create(['owner_id' => $rep->id, 'stage' => 'sales_order', 'order_code' => 'SO-2', 'program' => [['name' => 'Hotel'], ['name' => 'Activity', 'status' => 'booked']]]);
    $this->actingAs(User::factory()->create(['role' => 'manager']))->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page->has('tasks', 1)->where('tasks.0.assign', true)->has('reps', 1));
    $this->actingAs(User::factory()->create(['role' => 'reservation']))->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page->has('tasks', 1)->where('tasks.0.tag', 'Book services')->where('metrics', null)->has('reps', 0));
});
