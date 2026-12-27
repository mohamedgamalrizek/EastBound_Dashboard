<?php

use App\Models\CompanyExpense;
use App\Models\Hotel;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

it('renders each accounting page for accounting and the general manager', function (string $role, string $view) {
    $this->actingAs(User::factory()->create(['role' => $role]))->get(route('accounting.index', ['view' => $view]))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Accounting')->where('view', $view));
})->with(['accounting', 'gm'])->with(['invoices', 'receivables', 'vendors', 'bills', 'payables', 'expenses', 'report']);

it('protects accounting and keeps financial data out of reservation vendor responses', function () {
    Trip::factory()->create(['order_code' => 'SO-1', 'program' => [['status' => 'booked', 'vendor' => 'Hotel', 'cost_cents' => 90000]]]);
    CompanyExpense::factory()->create();
    $this->get(route('accounting.index'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create(['role' => 'rep']))->get(route('accounting.index'))->assertForbidden();
    $this->actingAs(User::factory()->create(['role' => 'reservation']))->get(route('accounting.index', ['view' => 'vendors']))->assertOk()->assertInertia(fn (Assert $page) => $page->has('trips', 0)->has('transactions', 0)->has('expenses', 0)->has('bookings', 0));
    $this->get(route('accounting.index', ['view' => 'bills']))->assertForbidden();
    $this->actingAs(User::factory()->create(['role' => 'ceo']))->post(route('accounting.expense'), [])->assertForbidden();
});

it('saves company expenses with private downloadable receipts and supports deletion', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->create(['role' => 'accounting']))->post(route('accounting.expense'), ['date' => today()->toDateString(), 'category' => 'Office rent', 'description' => 'December rent', 'amount_cents' => 150050, 'receipt' => UploadedFile::fake()->create('rent.pdf', 10, 'application/pdf')])->assertSessionHasNoErrors()->assertRedirect();
    $expense = CompanyExpense::sole();
    $this->assertDatabaseHas('company_expenses', ['id' => $expense->id, 'amount_cents' => 150050, 'description' => 'December rent']);
    Storage::disk('local')->assertExists($expense->receipt_path);
    $this->get(route('accounting.receipt', $expense))->assertDownload('rent.pdf');
    $this->get(route('accounting.index', ['view' => 'expenses']))->assertInertia(fn (Assert $page) => $page->missing('expenses.0.receipt_path'));
    $this->actingAs(User::factory()->create(['role' => 'rep']))->get(route('accounting.receipt', $expense))->assertForbidden();
    $this->actingAs(User::factory()->create(['role' => 'accounting']))->delete(route('accounting.destroyExpense', $expense))->assertRedirect();
    $this->assertModelMissing($expense);
    Storage::disk('local')->assertMissing($expense->receipt_path);
});

it('rejects invalid expense and vendor transaction amounts without saving', function () {
    $vendor = Vendor::factory()->create();
    $this->actingAs(User::factory()->create(['role' => 'accounting']))->post(route('accounting.expense'), ['date' => today()->toDateString(), 'category' => 'Invalid', 'description' => 'Test', 'amount_cents' => -1])->assertSessionHasErrors(['category', 'amount_cents']);
    $this->post(route('accounting.transaction', $vendor), ['type' => 'Advance paid to vendor', 'amount_cents' => 10.5, 'date' => today()->toDateString()])->assertSessionHasErrors('amount_cents');
    $this->assertDatabaseCount('company_expenses', 0);
    $this->assertDatabaseCount('vendor_transactions', 0);
});

it('creates vendors on booking and records advances only for accounting', function () {
    $trip = Trip::factory()->create(['stage' => 'sales_order', 'order_code' => 'SO-1', 'program' => [['kind' => 'hotel', 'name' => 'Cairo hotel', 'date' => '2027-06-01', 'end' => '2027-06-10']]]);
    $this->actingAs(User::factory()->create(['role' => 'reservation']))->post(route('trips.update', $trip), ['action' => 'book', 'line' => 0, 'vendor' => 'Cairo Hotel', 'cost_cents' => 90000, 'confirmation' => 'CONF-1', 'due' => '2027-05-30'])->assertSessionHasNoErrors()->assertRedirect();
    $vendor = Vendor::sole();
    $this->assertDatabaseHas('vendors', ['name' => 'Cairo Hotel', 'type' => 'Hotel']);
    $data = ['type' => 'Advance paid to vendor', 'date' => today()->toDateString(), 'amount_cents' => 30000, 'note' => 'Deposit'];
    $this->post(route('accounting.transaction', $vendor), $data)->assertForbidden();
    $this->actingAs(User::factory()->create(['role' => 'accounting']))->post(route('accounting.transaction', $vendor), $data)->assertRedirect();
    $this->assertDatabaseHas('vendor_transactions', [...$data, 'vendor_id' => $vendor->id]);
});

it('lets reservation manage the hotel catalog while sales can only read it', function () {
    $hotel = Hotel::factory()->create();
    $this->actingAs(User::factory()->create(['role' => 'rep']))->get(route('hotels.index'))->assertOk();
    $this->post(route('hotels.category', $hotel), ['category' => 'Suite'])->assertForbidden();
    $this->actingAs(User::factory()->create(['role' => 'reservation']))->post(route('hotels.category', $hotel), ['category' => 'Suite'])->assertRedirect();
    expect($hotel->fresh()->room_categories)->toBe(['Standard', 'Suite']);
    $this->post(route('hotels.category', $hotel), ['category' => 'Suite'])->assertRedirect();
    expect($hotel->fresh()->room_categories)->toBe(['Standard', 'Suite']);
    Vendor::factory()->create(['name' => 'New hotel', 'type' => 'Hotel']);
    $this->post(route('hotels.store'), ['name' => 'New hotel', 'city' => 'Luxor', 'country' => 'Egypt', 'category' => '5 Stars', 'room_categories' => ['Nile View'], 'supplements' => [['name' => 'Gala', 'year' => 2027]]])->assertSessionHasNoErrors()->assertRedirect();
    $this->assertDatabaseHas('hotels', ['name' => 'New hotel', 'city' => 'Luxor']);
});

it('shows the sales rep’s quotations after handover without exposing program costs', function () {
    $rep = User::factory()->create(['role' => 'rep']);
    $open = Trip::factory()->create(['owner_id' => $rep->id, 'stage' => 'quotation', 'program' => [['cost_cents' => 99999]]]);
    Trip::factory()->create(['owner_id' => $rep->id, 'stage' => 'completed']);
    $closed = Trip::factory()->create(['owner_id' => $rep->id, 'stage' => 'completed', 'order_code' => 'SO-CLOSED', 'program' => [['status' => 'booked', 'cost_cents' => 99998]]]);
    Trip::factory()->create(['stage' => 'completed', 'order_code' => 'SO-OTHER']);
    Trip::factory()->create(['stage' => 'quotation']);
    $this->actingAs($rep)->get(route('trips.index', ['view' => 'quotations']))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('SalesQueue')
        ->has('trips.data', 2)
        ->where('trips.data.0.id', $closed->id)
        ->missing('trips.data.0.cost_cents')
        ->missing('trips.data.0.program')
        ->where('trips.data.1.id', $open->id)
        ->missing('trips.data.1.cost_cents')
        ->missing('trips.data.1.program'));
});

it('supports direct receipt confirmation and creates one customer invoice', function () {
    $trip = Trip::factory()->create(['stage' => 'accepted', 'nationality' => 'Egyptian', 'payments' => [['label' => 'Down payment', 'amount_cents' => 30000, 'due' => '2027-01-01', 'status' => 'due']]]);
    $this->actingAs(User::factory()->create(['role' => 'accounting']))->post(route('trips.update', $trip), ['action' => 'confirm', 'payment' => 0])->assertRedirect();
    expect($trip->fresh())->stage->toBe('sales_order')->invoice_code->not->toBeNull()->customer_code->toBeNull();
    expect($trip->fresh()->payments[0]['status'])->toBe('confirmed');
    $this->get(route('trips.index', ['view' => 'customers']))->assertInertia(fn (Assert $page) => $page
        ->component('Customers')->has('customers', 0));
    $this->post(route('trips.update', $trip), ['action' => 'confirm', 'payment' => 0])->assertConflict();
});

it('keeps extra trip expenses separate from overhead and freezes closed trips', function () {
    Storage::fake('local');
    $trip = Trip::factory()->create(['order_code' => 'SO-1', 'stage' => 'booked']);
    $data = ['trip_id' => $trip->id, 'vendor' => 'Transfer company', 'category' => 'Trip extra', 'date' => today()->toDateString(), 'description' => 'Flight delay transfer', 'amount_cents' => 12550];
    $this->actingAs(User::factory()->create(['role' => 'accounting']))->post(route('accounting.expense'), [
        ...$data, 'receipt' => UploadedFile::fake()->create('transfer.pdf', 10, 'application/pdf'),
    ])->assertSessionHasNoErrors()->assertRedirect();
    $this->get(route('accounting.index', ['view' => 'report']))->assertInertia(fn (Assert $page) => $page->has('expenses', 0)->where('trips.0.extras.0.amount_cents', 12550));
    $this->get(route('trips.show', $trip))->assertInertia(fn (Assert $page) => $page
        ->has('tripExpenses', 1)
        ->where('tripExpenses.0.amount_cents', 12550)
        ->where('tripExpenses.0.receipt_name', 'transfer.pdf')
        ->missing('tripExpenses.0.receipt_path')
        ->where('accountingVendors', ['Transfer company']));
    $otherTrip = Trip::factory()->create(['order_code' => 'SO-2', 'stage' => 'booked']);
    $this->get(route('trips.show', $otherTrip))->assertInertia(fn (Assert $page) => $page->has('tripExpenses', 0));
    $this->assertDatabaseHas('vendors', ['name' => 'Transfer company']);
    $trip->forceFill(['stage' => 'completed'])->save();
    $this->post(route('accounting.expense'), $data)->assertConflict();
    $this->assertDatabaseCount('company_expenses', 1);
    $this->actingAs(User::factory()->create(['role' => 'reservation']))
        ->get(route('trips.show', $trip))->assertInertia(fn (Assert $page) => $page->has('tripExpenses', 0)->has('accountingVendors', 0));
});
