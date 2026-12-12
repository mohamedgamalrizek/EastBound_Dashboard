<?php

use App\Models\PartnerBooking;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

it('renders the new executive pages and rejects all executive writes', function () {
    $this->actingAs(User::factory()->create(['role' => 'ceo']));
    foreach (['company', 'sales', 'requests'] as $view) {
        $this->get(route('insights.index', ['view' => $view]))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Insights'));
    }
    foreach (['overview', 'reservation'] as $view) {
        $this->get(route('b2b.index', ['view' => $view]))->assertOk();
    }
    $this->post(route('insights.website'), ['name' => 'Blocked'])->assertForbidden();
    $this->post(route('b2b.tailorMade'), [])->assertForbidden();
});

it('records partial receipts without settling the invoice and rejects overpayment', function () {
    Storage::fake('local');
    $booking = PartnerBooking::factory()->create(['status' => 'Approved']);
    $this->actingAs(User::factory()->create(['role' => 'accounting']));
    $payload = fn (int $amount): array => ['amount_cents' => $amount, 'date' => today()->toDateString(), 'method' => 'Cash', 'receipt' => UploadedFile::fake()->create('receipt.pdf', 10, 'application/pdf')];
    $this->post(route('b2b.payment', $booking), $payload(50000))->assertSessionHasNoErrors();
    expect($booking->fresh()->receivedCents())->toBe(50000)->and($booking->fresh()->paid_at)->toBeNull();
    $this->post(route('b2b.payment', $booking), $payload(150001))->assertSessionHasErrors('amount_cents');
    expect($booking->fresh()->receivedCents())->toBe(50000);
    $this->post(route('b2b.payment', $booking), $payload(150000))->assertSessionHasNoErrors();
    expect($booking->fresh()->receivedCents())->toBe(200000)->and($booking->fresh()->paid_at)->not->toBeNull();
});

it('reserves partner credit at sales approval and prevents exceeding the limit', function () {
    $partner = User::factory()->create(['role' => 'b2b', 'payment_terms' => 'Credit', 'credit_limit_cents' => 300000]);
    $first = PartnerBooking::factory()->create(['user_id' => $partner->id]);
    $second = PartnerBooking::factory()->create(['user_id' => $partner->id]);
    $this->actingAs(User::factory()->create(['role' => 'b2bsales']));
    $payload = ['action' => 'approve', 'pay_due' => today()->addDays(10)->toDateString()];
    $this->post(route('b2b.decision', $first), $payload)->assertSessionHasNoErrors();
    $this->post(route('b2b.decision', $second), $payload)->assertSessionHasErrors('credit');
    expect($first->fresh()->status)->toBe('Reservation')->and($second->fresh()->status)->toBe('Pending');
});
