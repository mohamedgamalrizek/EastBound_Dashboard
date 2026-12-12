<?php

use App\Models\Trip;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('completes the sales cycle and creates one order after confirming a proof', function () {
    Storage::fake('local');
    $rep = User::factory()->create(['role' => 'rep']);
    $manager = User::factory()->create(['role' => 'manager']);
    $accountant = User::factory()->create(['role' => 'accounting']);
    $trip = Trip::factory()->create();
    $url = route('trips.update', $trip);
    $this->actingAs($manager)->post($url, ['action' => 'assign', 'owner_id' => $rep->id])->assertRedirect();
    $this->actingAs($rep)->post($url, ['action' => 'save', 'price_cents' => 100001, 'program' => [['kind' => 'hotel', 'city' => 'Cairo', 'name' => 'Hotel', 'date' => '2027-06-01', 'end' => '2027-06-10', 'rooms' => '1 Double', 'pax' => 2]]])->assertRedirect();
    $this->post($url, ['action' => 'submit'])->assertRedirect();
    $this->actingAs($manager)->post($url, ['action' => 'return', 'note' => 'Please revise'])->assertRedirect();
    expect($trip->fresh()->stage)->toBe('changes');
    $this->actingAs($rep)->post($url, ['action' => 'submit'])->assertRedirect();
    $this->actingAs($manager)->post($url, ['action' => 'approve'])->assertRedirect();
    $this->actingAs($rep)->post($url, ['action' => 'accept'])->assertRedirect();
    expect(array_sum(array_column($trip->fresh()->payments, 'amount_cents')))->toBe(100001);
    $this->post($url, ['action' => 'upload', 'payment' => 0, 'proof' => UploadedFile::fake()->create('receipt.pdf', 10, 'application/pdf')])->assertRedirect();
    $path = $trip->fresh()->payments[0]['proof'];
    Storage::disk('local')->assertExists($path);
    $this->actingAs($accountant)->get(route('trips.proof', [$trip, 0]))->assertOk();
    $this->post($url, ['action' => 'confirm', 'payment' => 0])->assertRedirect();
    expect($trip->fresh()->stage)->toBe('sales_order')->and($trip->fresh()->order_code)->not->toBeNull()->and($trip->fresh()->invoice_code)->not->toBeNull();
    $code = $trip->fresh()->order_code;
    $this->post($url, ['action' => 'confirm', 'payment' => 0])->assertConflict();
    expect($trip->fresh()->order_code)->toBe($code);
});

it('isolates representatives and excludes partner accounts', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $trip = Trip::factory()->create(['owner_id' => $owner->id]);
    $this->actingAs($other)->get(route('trips.show', $trip))->assertNotFound();
    $this->post(route('trips.update', $trip), ['action' => 'save'])->assertNotFound();
    $this->get(route('trips.proof', [$trip, 0]))->assertNotFound();
    $this->actingAs(User::factory()->create(['role' => 'b2b']))->get(route('trips.index'))->assertForbidden();
});

it('rejects unauthorized actions and invalid state transitions', function () {
    $rep = User::factory()->create();
    $trip = Trip::factory()->create(['owner_id' => $rep->id]);
    $this->actingAs($rep)->post(route('trips.update', $trip), ['action' => 'approve'])->assertForbidden();
    $this->post(route('trips.update', $trip), ['action' => 'accept'])->assertSessionHasErrors('action');
    $this->actingAs(User::factory()->create(['role' => 'reservation']))->get(route('trips.show', $trip))->assertNotFound();
    expect($trip->fresh()->stage)->toBe('new');
});

it('validates program dates and payment totals', function () {
    $rep = User::factory()->create();
    $trip = Trip::factory()->create(['owner_id' => $rep->id]);
    $this->actingAs($rep)->post(route('trips.update', $trip), ['action' => 'save', 'price_cents' => 10000, 'program' => [['kind' => 'hotel', 'name' => 'Hotel', 'city' => 'Cairo', 'date' => '2027-05-01', 'end' => '2027-06-10', 'rooms' => 'Double', 'pax' => 2]]])->assertSessionHasErrors('program');
    $trip->forceFill(['stage' => 'accepted', 'price_cents' => 10000, 'payments' => [['label' => 'Deposit', 'amount_cents' => 10000, 'due' => '2027-05-01', 'status' => 'due']]])->save();
    $this->post(route('trips.update', $trip), ['action' => 'plan', 'payments' => [['label' => 'Deposit', 'amount_cents' => 9999, 'due' => '2027-05-01']]])->assertSessionHasErrors('payments');
    $this->post(route('trips.update', $trip), ['action' => 'upload', 'payment' => 0, 'proof' => UploadedFile::fake()->create('bad.html', 10, 'text/html')])->assertSessionHasErrors('proof');
    expect($trip->fresh()->payments[0]['status'])->toBe('due');
});

it('rejects a proof and permits a replacement without creating an order', function () {
    Storage::fake('local');
    $rep = User::factory()->create();
    $trip = Trip::factory()->create(['owner_id' => $rep->id, 'stage' => 'accepted', 'payments' => [['label' => 'Deposit', 'amount_cents' => 10000, 'due' => '2027-05-01', 'status' => 'uploaded', 'proof' => 'old.pdf']]]);
    $this->actingAs(User::factory()->create(['role' => 'accounting']))->post(route('trips.update', $trip), ['action' => 'reject', 'payment' => 0])->assertRedirect();
    expect($trip->fresh()->order_code)->toBeNull()->and($trip->fresh()->payments[0]['status'])->toBe('due');
    $this->actingAs($rep)->post(route('trips.update', $trip), ['action' => 'upload', 'payment' => 0, 'proof' => UploadedFile::fake()->create('new.pdf', 10, 'application/pdf')])->assertRedirect();
    expect($trip->fresh()->payments[0]['status'])->toBe('uploaded');
});

it('renders sales pages and keeps private storage paths out of responses', function () {
    $rep = User::factory()->create();
    $trip = Trip::factory()->create(['owner_id' => $rep->id, 'stage' => 'accepted', 'payments' => [['label' => 'Deposit', 'amount_cents' => 10000, 'due' => '2027-05-01', 'status' => 'uploaded', 'proof' => 'payment-proofs/secret.pdf']]]);
    $this->actingAs($rep)->get(route('trips.index'))->assertOk()->assertDontSee('secret.pdf');
    $this->get(route('trips.show', $trip))->assertOk()->assertDontSee('secret.pdf');
    $this->get(route('dashboard'))->assertOk()->assertDontSee($trip->name);
});

it('saves requirements only before submission and preserves program date consistency', function () {
    $rep = User::factory()->create();
    $trip = Trip::factory()->create(['owner_id' => $rep->id]);
    $data = ['action' => 'requirements', 'destination' => 'Cairo', 'arrival' => '2027-06-01', 'departure' => '2027-06-10', 'price_cents' => 500000, 'budget_cents' => 600000, 'hotel_level' => '4 Stars Superior', 'notes' => 'Early check-in'];
    $this->actingAs($rep)->post(route('trips.update', $trip), $data)->assertRedirect();
    expect($trip->fresh()->budget_cents)->toBe(600000)->and($trip->fresh()->hotel_level)->toBe('4 Stars Superior');
    $trip->forceFill(['program' => [['date' => '2027-06-02', 'end' => '2027-06-04']]])->save();
    $this->post(route('trips.update', $trip), [...$data, 'arrival' => '2027-06-03'])->assertSessionHasErrors('arrival');
    $trip->forceFill(['stage' => 'pending_approval'])->save();
    $this->post(route('trips.update', $trip), $data)->assertSessionHasErrors('action');
});

it('creates a lead with all trip requirements and exposes its separate interest', function (string $role) {
    $user = User::factory()->create(['role' => $role]);
    $data = ['name' => 'New traveler', 'email' => 'traveler@example.com', 'phone' => '+201000000000', 'language' => 'English', 'destination' => 'Egypt — Cairo & Luxor', 'arrival' => '2027-06-01', 'departure' => '2027-06-09', 'adults' => 2, 'children' => 1, 'price_cents' => 350050, 'budget_cents' => 400025, 'hotel_level' => '4 Stars Superior', 'interest' => 'History and Nile cruise', 'notes' => 'Early check-in and a child seat'];
    $this->actingAs($user)->post(route('trips.store'), $data)->assertSessionHasNoErrors()->assertRedirect();
    $this->assertDatabaseHas('trips', [...$data, 'owner_id' => $role === 'rep' ? $user->id : null]);
    $trip = Trip::sole();
    $this->get(route('trips.show', $trip))->assertOk()->assertInertia(fn ($page) => $page->where('trip.interest', $data['interest'])->where('trip.notes', $data['notes'])->where('trip.price_cents', 350050));
    $this->get(route('trips.index'))->assertOk()->assertInertia(fn ($page) => $page->where('trips.data.0.interest', $data['interest']));
})->with(['rep', 'manager', 'gm']);

it('rejects invalid requirements when creating a lead without saving a partial record', function () {
    $data = ['name' => 'New traveler', 'email' => 'traveler@example.com', 'phone' => '+201000000000', 'language' => 'English', 'destination' => 'Egypt', 'arrival' => '2027-06-09', 'departure' => '2027-06-01', 'adults' => 2, 'children' => 0, 'price_cents' => -100, 'budget_cents' => 12.5, 'hotel_level' => 'Unknown', 'interest' => str_repeat('a', 256), 'notes' => str_repeat('a', 10001)];
    $this->actingAs(User::factory()->create(['role' => 'rep']))->post(route('trips.store'), $data)->assertSessionHasErrors(['departure', 'price_cents', 'budget_cents', 'hotel_level', 'interest', 'notes']);
    $this->assertDatabaseCount('trips', 0);
});
