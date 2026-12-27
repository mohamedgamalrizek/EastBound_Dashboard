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

it('uses the selected season and keeps optional supplements when traveler documents are uploaded', function () {
    Storage::fake('local');
    $partner = User::factory()->create(['role' => 'b2b']);
    $checkIn = today()->addDays(30)->toDateString();
    $package = TravelPackage::factory()->create([
        'rates' => [[
            'season' => 'High', 'from' => $checkIn, 'to' => today()->addDays(60)->toDateString(),
            'adult_cents' => 10000, 'child_cents' => 5000, 'single_cents' => 0,
            'adult_cost_cents' => 6000, 'child_cost_cents' => 3000, 'single_cost_cents' => 0,
        ]],
        'supplements' => [
            ['name' => 'Petra by Night', 'price_cents' => 1000, 'cost_cents' => 500, 'mandatory' => false],
            ['name' => 'Arrival transfer', 'price_cents' => 500, 'cost_cents' => 200, 'mandatory' => true],
        ],
    ]);
    $payload = [
        'check_in' => $checkIn, 'adults' => '1', 'children' => '1', 'nationality' => 'Italian',
        'child_ages' => ['0'], 'supplement_ids' => ['0'],
        'travelers' => [
            ['type' => 'Adult', 'name' => 'Traveler One', 'nationality' => 'Italian', 'passport' => 'A1', 'copy' => UploadedFile::fake()->create('identity.pdf', 10, 'application/pdf')],
            ['type' => 'Child', 'age' => '0', 'name' => 'Traveler Two', 'nationality' => 'Italian', 'passport' => 'A2'],
        ],
    ];

    $this->actingAs($partner)->post(route('b2b.book', $package), [...$payload, 'child_ages' => ['5']])->assertSessionHasErrors('child_ages');
    $this->post(route('b2b.book', $package), $payload)->assertSessionHasNoErrors()
        ->assertRedirect(route('b2b.index', ['view' => 'packages']).'#my-bookings');

    $booking = PartnerBooking::sole();
    expect($booking->total_cents)->toBe(11500)
        ->and($booking->snapshot['supplements'])->toBe(['Petra by Night', 'Arrival transfer']);
    Storage::disk('local')->assertExists($booking->travelers[0]['copy_path']);
});

it('routes a tailor-made request through manager assignment, sales pricing and reservation', function () {
    $partner = User::factory()->create(['role' => 'b2b']);
    $firstSales = User::factory()->create(['role' => 'b2bsales']);
    $secondSales = User::factory()->create(['role' => 'b2bsales']);
    $manager = User::factory()->create(['role' => 'b2bmanager']);
    $reservation = User::factory()->create(['role' => 'reservation']);
    PartnerBooking::factory()->create(['owner_id' => $firstSales->id]);

    $this->actingAs($partner)->post(route('b2b.tailorMade'), [
        'check_in' => today()->addDays(30)->toDateString(),
        'adults' => '1', 'children' => '0', 'singles' => '1', 'nationality' => 'Italian',
        'travelers' => [
            ['type' => 'Adult', 'name' => 'Traveler One', 'nationality' => 'Italian', 'passport' => 'A1'],
        ],
        'tailor_made' => [
            'title' => 'Cairo and Luxor', 'destination' => 'Egypt', 'days' => 5, 'nights' => 4,
            'hotel' => '5 stars', 'budget_cents' => 250000, 'services' => ['Hotels', 'Tour guide'],
            'program' => 'Day 1: Arrive in Cairo',
        ],
    ])->assertSessionHasNoErrors()->assertRedirect(route('b2b.index', ['view' => 'packages']).'#my-bookings');

    $booking = PartnerBooking::whereBelongsTo($partner, 'user')->sole();
    expect($booking->owner_id)->toBe($secondSales->id)->and($booking->total_cents)->toBe(0);

    $this->actingAs($manager)->get(route('b2b.index', ['view' => 'overview']))
        ->assertInertia(fn (Assert $page) => $page->component('B2bWork')
            ->where('bookings.0.id', $booking->id)
            ->where('bookings.0.tailor_made.hotel', '5 stars')
            ->has('salesPeople', 2));
    $this->post(route('b2b.decision', $booking), ['action' => 'assign', 'owner_id' => $reservation->id])
        ->assertSessionHasErrors('owner_id');
    $this->post(route('b2b.decision', $booking), ['action' => 'assign', 'owner_id' => $firstSales->id])
        ->assertSessionHasNoErrors()->assertRedirect();
    expect($booking->fresh()->owner_id)->toBe($firstSales->id);

    $review = ['action' => 'approve', 'pay_due' => today()->addDays(10)->toDateString()];
    $this->actingAs($firstSales)->post(route('b2b.decision', $booking), $review)
        ->assertSessionHasErrors(['total_cents', 'cost_cents']);
    $this->post(route('b2b.decision', $booking), [...$review, 'total_cents' => 240000, 'cost_cents' => 180000])
        ->assertSessionHasNoErrors()->assertRedirect();
    expect($booking->fresh()->status)->toBe('Reservation')->and($booking->fresh()->invoice_code)->toBeNull();

    $this->actingAs($reservation)->post(route('b2b.decision', $booking), [
        'action' => 'confirm', 'reservation_note' => 'Hotel confirmed',
    ])->assertSessionHasNoErrors()->assertRedirect();
    $this->actingAs($partner)->get(route('b2b.index', ['view' => 'packages']))
        ->assertInertia(fn (Assert $page) => $page->component('B2b')->has('bookings', 1)
            ->where('bookings.0.status', 'Approved')
            ->where('bookings.0.invoice_code', $booking->fresh()->invoice_code)
            ->where('bookings.0.reservation_note', 'Hotel confirmed')
            ->where('bookings.0.total_cents', 240000)
            ->missing('bookings.0.cost_cents'));
});

it('records multiple receipts with an installment and authorizes downloads for its partner only', function () {
    Storage::fake('local');
    $booking = PartnerBooking::factory()->create(['status' => 'Approved']);
    $accounting = User::factory()->create(['role' => 'accounting']);
    $payload = ['amount_cents' => 50000, 'date' => today()->toDateString(), 'method' => 'Cheque'];

    $this->actingAs($accounting)->post(route('b2b.payment', $booking), $payload)->assertSessionHasErrors();
    $this->post(route('b2b.payment', $booking), [...$payload, 'receipts' => [
        UploadedFile::fake()->create('first.pdf', 10, 'application/pdf'),
        UploadedFile::fake()->create('second.pdf', 10, 'application/pdf'),
    ]])->assertSessionHasNoErrors();

    $payment = $booking->fresh()->payments[0];
    Storage::disk('local')->assertExists(array_column($payment['receipts'], 'path'));
    $receiptUrl = route('b2b.receipt', ['booking' => $booking, 'payment' => $payment['id'], 'attachment' => 1]);
    $this->actingAs($booking->user)->get($receiptUrl)->assertDownload('second.pdf');
    $this->get(route('b2b.index', ['view' => 'packages']))
        ->assertDontSee($payment['receipts'][1]['path'])
        ->assertInertia(fn (Assert $page) => $page->where('bookings.0.remaining_cents', 150000)
            ->where('bookings.0.payments.0.receipts.1.name', 'second.pdf'));
    $this->actingAs(User::factory()->create(['role' => 'b2b']))->get($receiptUrl)->assertForbidden();
});

it('lets B2B sales hide packages without overwriting the season rates', function () {
    $package = TravelPackage::factory()->create();
    $originalPrice = $package->adult_cents;
    $sales = User::factory()->create(['role' => 'b2bsales']);
    $partner = User::factory()->create(['role' => 'b2b']);

    $this->actingAs($partner)->patch(route('b2b.package-visibility', $package), ['active' => false])->assertForbidden();
    $this->actingAs($sales)->patch(route('b2b.package-visibility', $package), ['active' => false, 'adult_cents' => 1])
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('travel_packages', ['id' => $package->id, 'active' => false, 'adult_cents' => $originalPrice]);
    $this->actingAs($partner)->get(route('b2b.index', ['view' => 'packages']))
        ->assertInertia(fn (Assert $page) => $page->has('packages', 0));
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

it('generates a new partner password and shows it only once', function () {
    $sales = User::factory()->create(['role' => 'b2bsales']);
    $partner = User::factory()->create(['role' => 'b2b', 'username' => 'agency-reset']);

    $this->actingAs($sales)->post(route('b2b.partner'), ['id' => $partner->id, 'reset_password' => true])
        ->assertSessionHasNoErrors()->assertSessionHas('partner_credentials');
    $credentials = session('partner_credentials');
    expect(Hash::check($credentials['password'], $partner->fresh()->password))->toBeTrue();
    $this->get(route('b2b.index', ['view' => 'partners']))
        ->assertInertia(fn (Assert $page) => $page->where('credentials.username', 'agency-reset')->missing('partners.0.password'));
    $this->get(route('b2b.index', ['view' => 'partners']))
        ->assertInertia(fn (Assert $page) => $page->where('credentials', null));
});
