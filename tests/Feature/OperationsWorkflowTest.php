<?php

use App\Models\Trip;
use App\Models\User;
use App\Models\Vendor;
use Inertia\Testing\AssertableInertia as Assert;

it('books services pays installments and closes a fully settled past trip', function () {
    $reservation = User::factory()->create(['role' => 'reservation']);
    $accounting = User::factory()->create(['role' => 'accounting']);
    $rep = User::factory()->create(['role' => 'rep']);
    $trip = Trip::factory()->for($rep, 'owner')->create(['arrival' => '2020-01-01', 'departure' => '2020-01-10', 'stage' => 'sales_order', 'order_code' => 'SO-1', 'invoice_code' => 'INV-1', 'price_cents' => 10000, 'program' => [['name' => 'Hotel', 'kind' => 'hotel']], 'payments' => [['label' => 'Down payment', 'status' => 'confirmed', 'amount_cents' => 10000, 'due' => '2020-01-01']]]);
    $url = route('trips.update', $trip);
    $ordersUrl = route('trips.index', ['view' => 'orders']);
    $customersUrl = route('trips.index', ['view' => 'customers']);
    $this->actingAs($reservation)->post($url, ['action' => 'book', 'line' => 0, 'vendor' => 'Hotel Supplier', 'cost_cents' => 6000, 'confirmation' => 'ABC', 'due' => '2020-01-01'])->assertRedirect();
    expect($trip->fresh()->stage)->toBe('booked');
    $this->actingAs($accounting)->post($url, ['action' => 'close'])->assertSessionHasErrors('action');
    $this->post($url, ['action' => 'installments', 'line' => 0, 'installments' => [['amount_cents' => 3000, 'due' => '2020-01-01'], ['amount_cents' => 3000, 'due' => '2020-01-02']]])->assertRedirect();
    $this->post($url, ['action' => 'pay', 'line' => 0, 'installment' => 0])->assertRedirect();
    $this->post($url, ['action' => 'pay', 'line' => 0, 'installment' => 0])->assertConflict();
    $this->post($url, ['action' => 'close'])->assertSessionHasErrors('action');
    $this->get($ordersUrl)->assertInertia(fn (Assert $page) => $page
        ->where('trips.data.0.stage', 'booked')
        ->where('trips.data.0.all_paid', false));
    $this->post($url, ['action' => 'pay', 'line' => 0, 'installment' => 1])->assertRedirect();
    $this->get($ordersUrl)->assertInertia(fn (Assert $page) => $page
        ->where('trips.data.0.stage', 'booked')
        ->where('trips.data.0.all_paid', true));
    $this->get($customersUrl)->assertInertia(fn (Assert $page) => $page->has('trips.data', 0));
    $this->post($url, ['action' => 'close'])->assertRedirect();
    expect($trip->fresh()->stage)->toBe('completed');
    $this->get(route('trips.index', ['view' => 'payments']))->assertInertia(fn (Assert $page) => $page
        ->where('trips.data.0.id', $trip->id)
        ->where('trips.data.0.payments.0.status', 'confirmed'));
    $this->get(route('accounting.index', ['view' => 'invoices']))->assertInertia(fn (Assert $page) => $page
        ->where('trips.0.invoice_code', 'INV-1')
        ->where('trips.0.stage', 'completed'));
    $this->get(route('accounting.index', ['view' => 'bills']))->assertInertia(fn (Assert $page) => $page
        ->where('trips.0.program.0.installments.1.paid', true));

    $this->actingAs($rep);
    foreach (['quotations', 'orders', 'confirmed', 'customers'] as $view) {
        $this->get(route('trips.index', ['view' => $view]))->assertInertia(fn (Assert $page) => $page
            ->has('trips.data', 1)
            ->where('trips.data.0.id', $trip->id)
            ->where('trips.data.0.stage', 'completed'));
    }

    $pending = Trip::factory()->create(['stage' => 'sales_order', 'order_code' => 'SO-2', 'arrival' => '2027-01-01']);
    $this->actingAs($reservation)->get(route('trips.index', ['view' => 'reservations']))->assertInertia(fn (Assert $page) => $page
        ->has('trips.data', 2)
        ->where('trips.data.0.id', $pending->id)
        ->where('trips.data.1.id', $trip->id)
        ->where('trips.data.1.booked', 1));
});

it('hides costs from sales and forbids unauthorized booking', function () {
    $rep = User::factory()->create();
    $trip = Trip::factory()->create(['owner_id' => $rep->id, 'stage' => 'sales_order', 'order_code' => 'SO-2', 'program' => [['name' => 'Hotel', 'status' => 'booked', 'cost_cents' => 987654, 'vendor' => 'Private supplier', 'installments' => []]]]);
    $this->actingAs($rep)->get(route('trips.show', $trip))->assertOk()->assertDontSee('Private supplier')->assertDontSee('987654')
        ->assertInertia(fn (Assert $page) => $page->has('reservationVendors', 0)->has('reservationPartners', 0));
    $this->post(route('trips.update', $trip), ['action' => 'book', 'line' => 0])->assertForbidden();
    $this->post(route('trips.update', $trip), ['action' => 'pay', 'line' => 0, 'installment' => 0])->assertForbidden();
});

it('provides only supplier names to users who can book an open sales order', function () {
    Vendor::factory()->create(['name' => 'Hotel Supplier']);
    User::factory()->create(['role' => 'b2b', 'name' => 'Active Partner']);
    User::factory()->create(['role' => 'b2b', 'name' => 'Inactive Partner', 'active' => false]);
    $reservation = User::factory()->create(['role' => 'reservation']);
    $trip = Trip::factory()->create(['stage' => 'sales_order', 'order_code' => 'SO-TEST']);

    $this->actingAs($reservation)->get(route('trips.show', $trip))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('reservationVendors', ['Hotel Supplier'])
            ->where('reservationPartners', ['Active Partner'])
            ->where('trip.client_paid_in_full', false));
});

it('rejects unbalanced vendor schedules and premature closure', function () {
    $trip = Trip::factory()->create(['stage' => 'booked', 'order_code' => 'SO-3', 'program' => [['name' => 'Hotel', 'status' => 'booked', 'cost_cents' => 5000, 'installments' => [['amount_cents' => 5000, 'due' => '2027-06-01', 'paid' => false]]]], 'price_cents' => 10000, 'payments' => [['status' => 'due', 'amount_cents' => 10000]]]);
    $this->actingAs(User::factory()->create(['role' => 'accounting']))->post(route('trips.update', $trip), ['action' => 'installments', 'line' => 0, 'installments' => [['amount_cents' => 4000, 'due' => '2027-06-01']]])->assertSessionHasErrors('installments');
    $this->post(route('trips.update', $trip), ['action' => 'close'])->assertSessionHasErrors('action');
    expect($trip->fresh()->stage)->toBe('booked')->and($trip->fresh()->program[0]['installments'][0]['amount_cents'])->toBe(5000);
});

it('allows rescheduling unpaid vendor batches while preserving paid amounts and receipts', function () {
    $paid = ['amount_cents' => 3000, 'due' => '2026-12-01', 'paid' => true, 'paid_at' => '2026-12-01T10:00:00Z'];
    $trip = Trip::factory()->create(['stage' => 'booked', 'program' => [['status' => 'booked', 'cost_cents' => 10000, 'installments' => [$paid, ['amount_cents' => 7000, 'due' => '2026-12-10', 'paid' => false]]]]]);
    $data = ['action' => 'installments', 'line' => 0, 'installments' => [['amount_cents' => 3000, 'due' => '2026-12-01'], ['amount_cents' => 4000, 'due' => '2026-12-15'], ['amount_cents' => 3000, 'due' => '2026-12-20']]];
    $this->actingAs(User::factory()->create(['role' => 'accounting']))->post(route('trips.update', $trip), $data)->assertSessionHasNoErrors()->assertRedirect();
    expect($trip->fresh()->program[0]['installments'][0])->toBe($paid);
    expect($trip->fresh()->program[0]['installments'])->toHaveCount(3);
    $data['installments'][0]['amount_cents'] = 2000;
    $data['installments'][1]['amount_cents'] = 5000;
    $this->post(route('trips.update', $trip), $data)->assertSessionHasErrors('installments');
    expect($trip->fresh()->program[0]['installments'][0])->toBe($paid);
});
