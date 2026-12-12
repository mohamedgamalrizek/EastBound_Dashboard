<?php

use App\Models\PartnerBooking;
use App\Models\TravelPackage;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

it('runs a partner booking through approval and collection with frozen prices', function () {
    Storage::fake('local');
    $partner = User::factory()->create(['role' => 'b2b']);
    $sales = User::factory()->create(['role' => 'b2bsales']);
    $accounting = User::factory()->create(['role' => 'accounting']);
    $package = TravelPackage::factory()->create();
    $this->actingAs($partner)->post(route('b2b.book', $package), ['check_in' => now()->addDays(30)->toDateString(), 'adults' => 2, 'children' => 1, 'nationality' => 'Italian', 'total_cents' => 1, 'user_id' => $sales->id])->assertRedirect();
    $booking = PartnerBooking::sole();
    expect($booking->total_cents)->toBe(250000)->and($booking->user_id)->toBe($partner->id);
    $package->forceFill(['adult_cents' => 300000])->save();
    $this->actingAs($sales)->post(route('b2b.decision', $booking), ['action' => 'approve', 'pay_due' => now()->addDays(10)->toDateString()])->assertRedirect();
    expect($booking->fresh()->status)->toBe('Reservation');
    expect($booking->fresh()->invoice_code)->toBeNull();
    $this->actingAs(User::factory()->create(['role' => 'reservation']))->post(route('b2b.decision', $booking), ['action' => 'confirm', 'reservation_note' => 'Hotel confirmed ABC'])->assertSessionHasNoErrors()->assertRedirect();
    expect($booking->fresh()->invoice_code)->not->toBeNull()->and($booking->fresh()->total_cents)->toBe(250000);
    $this->post(route('b2b.payment', $booking), [])->assertForbidden();
    $this->actingAs($accounting)->post(route('b2b.payment', $booking), ['amount_cents' => 250000, 'date' => today()->toDateString(), 'method' => 'Bank transfer', 'receipt' => UploadedFile::fake()->create('receipt.pdf', 10, 'application/pdf')])->assertSessionHasNoErrors()->assertRedirect();
    $this->post(route('b2b.payment', $booking), ['amount_cents' => 250000, 'date' => today()->toDateString(), 'method' => 'Bank transfer', 'receipt' => UploadedFile::fake()->create('receipt.pdf', 10, 'application/pdf')])->assertConflict();
    expect($booking->fresh()->paid_at)->not->toBeNull();
});

it('isolates partner records and hides all internal costs', function () {
    $partner = User::factory()->create(['role' => 'b2b']);
    TravelPackage::factory()->create();
    $own = PartnerBooking::factory()->create(['user_id' => $partner->id]);
    PartnerBooking::factory()->create();
    $this->actingAs($partner)->get(route('b2b.index', ['view' => 'bookings']))->assertInertia(fn (Assert $page) => $page->component('B2b')->has('bookings', 1)->where('bookings.0.id', $own->id)->missing('bookings.0.cost_cents'));
    $this->get(route('b2b.index', ['view' => 'packages']))->assertInertia(fn (Assert $page) => $page->missing('packages.0.adult_cost_cents')->missing('packages.0.child_cost_cents'));
    $this->get(route('b2b.index', ['view' => 'partners']))->assertForbidden();
    $this->get(route('b2b.index', ['view' => 'collections']))->assertForbidden();
    $this->post(route('b2b.package'), [])->assertForbidden();
    $this->post(route('b2b.decision', $own), ['action' => 'approve'])->assertForbidden();
});

it('rejects short notice invalid travelers and inactive packages', function () {
    $package = TravelPackage::factory()->create();
    $partner = User::factory()->create(['role' => 'b2b']);
    $this->actingAs($partner)->post(route('b2b.book', $package), ['check_in' => now()->toDateString(), 'adults' => 0, 'children' => -1])->assertSessionHasErrors(['check_in', 'adults', 'children', 'nationality']);
    $package->forceFill(['active' => false])->save();
    $this->post(route('b2b.book', $package), ['check_in' => now()->addDays(8)->toDateString(), 'adults' => 1, 'children' => 0, 'nationality' => 'Italian'])->assertNotFound();
    expect(PartnerBooking::count())->toBe(0);
});

it('requires review details and prevents changing a rejected booking', function () {
    $booking = PartnerBooking::factory()->create();
    $this->actingAs(User::factory()->create(['role' => 'b2bsales']))->post(route('b2b.decision', $booking), ['action' => 'approve'])->assertSessionHasErrors('pay_due');
    $this->post(route('b2b.decision', $booking), ['action' => 'reject'])->assertSessionHasErrors('reason');
    $this->post(route('b2b.decision', $booking), ['action' => 'reject', 'reason' => 'Not available on these dates'])->assertRedirect();
    $this->post(route('b2b.decision', $booking), ['action' => 'approve', 'pay_due' => now()->addDays(2)->toDateString()])->assertConflict();
    expect($booking->fresh()->status)->toBe('Rejected');
});

it('allows B2B sales to manage partners without modifying staff', function () {
    $sales = User::factory()->create(['role' => 'b2bsales']);
    $this->actingAs($sales)->post(route('b2b.partner'), ['name' => 'Agency', 'email' => 'agency@example.com', 'team' => 'Italy', 'active' => true, 'password' => 'strong-initial-password'])->assertRedirect();
    $partner = User::where('email', 'agency@example.com')->sole();
    expect($partner->role)->toBe('b2b')->and(Hash::check('strong-initial-password', $partner->password))->toBeTrue();
    $this->post(route('b2b.partner'), ['id' => $sales->id, 'name' => 'Hijacked', 'email' => $sales->email, 'active' => false])->assertForbidden();
    expect($sales->fresh()->active)->toBeTrue();
    $this->post(route('b2b.partner'), ['id' => $partner->id, 'name' => 'Agency', 'email' => $partner->email, 'active' => false])->assertRedirect();
    $this->actingAs($partner->fresh())->get(route('b2b.index'))->assertRedirect(route('login'));
});

it('creates optional partner credentials and supports username login without exposing stored passwords', function () {
    $this->actingAs(User::factory()->create(['role' => 'b2bsales']))->post(route('b2b.partner'), ['name' => 'Agency', 'email' => 'agency@example.com', 'username' => 'viajes_sol', 'active' => true])->assertSessionHasNoErrors()->assertRedirect()->assertSessionHas('partner_credentials');
    $credentials = session('partner_credentials');
    $partner = User::where('username', 'viajes_sol')->sole();
    expect(Hash::check($credentials['password'], $partner->password))->toBeTrue();
    $this->get(route('b2b.index', ['view' => 'partners']))->assertInertia(fn (Assert $page) => $page->where('credentials.username', 'viajes_sol')->missing('partners.0.password'));
    $this->get(route('b2b.index', ['view' => 'partners']))->assertInertia(fn (Assert $page) => $page->where('credentials', null));
    $this->post(route('logout'));
    $this->post(route('login.store'), ['email' => 'viajes_sol', 'password' => $credentials['password']])->assertSessionHasNoErrors()->assertRedirect();
    $this->assertAuthenticatedAs($partner);
});

it('only deletes partner accounts without booking history and never deletes staff', function () {
    $sales = User::factory()->create(['role' => 'b2bsales']);
    $partner = User::factory()->create(['role' => 'b2b']);
    $this->actingAs($sales)->delete(route('b2b.destroyPartner', $sales))->assertForbidden();
    $booking = PartnerBooking::factory()->create();
    $this->delete(route('b2b.destroyPartner', $booking->user_id))->assertSessionHasErrors('partner');
    $this->delete(route('b2b.destroyPartner', $partner))->assertRedirect();
    $this->assertModelMissing($partner);
    $this->assertModelExists($booking);
});
