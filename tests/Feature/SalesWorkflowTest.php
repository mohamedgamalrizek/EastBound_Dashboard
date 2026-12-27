<?php

use App\Models\AccessRole;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('completes the sales cycle and creates one order after confirming a proof', function () {
    Storage::fake('local');
    $rep = User::factory()->create(['role' => 'rep']);
    $manager = User::factory()->create(['role' => 'manager']);
    $accountant = User::factory()->create(['role' => 'accounting']);
    $trip = Trip::factory()->create(['nationality' => 'Egyptian']);
    $url = route('trips.update', $trip);
    $this->actingAs($manager)->post($url, ['action' => 'assign', 'owner_id' => $rep->id])->assertRedirect();
    $this->actingAs($rep)->post($url, ['action' => 'save', 'price_cents' => 100001, 'program' => [['kind' => 'hotel', 'city' => 'Cairo', 'name' => 'Hotel', 'date' => '2027-06-01', 'end' => '2027-06-10', 'rooms' => '1 Double', 'pax' => 2]]])->assertRedirect();
    $this->post($url, ['action' => 'submit'])->assertRedirect();
    $this->actingAs($manager)->post($url, ['action' => 'return', 'note' => 'Please revise'])->assertRedirect();
    expect($trip->fresh()->stage)->toBe('changes');
    $this->actingAs($rep)->post($url, ['action' => 'submit', 'price_cents' => 120001])
        ->assertSessionHasNoErrors()->assertRedirect();
    $this->assertDatabaseHas('trips', ['id' => $trip->id, 'stage' => 'pending_approval', 'price_cents' => 120001]);
    $this->actingAs($manager)->post($url, ['action' => 'approve'])->assertRedirect();
    $this->actingAs($rep)->post($url, ['action' => 'accept'])->assertRedirect();
    expect(array_sum(array_column($trip->fresh()->payments, 'amount_cents')))->toBe(120001);
    $this->post($url, ['action' => 'upload', 'payment' => 0, 'proof' => UploadedFile::fake()->create('receipt.pdf', 10, 'application/pdf')])->assertRedirect();
    $path = $trip->fresh()->payments[0]['proof'];
    Storage::disk('local')->assertExists($path);
    $this->get(route('trips.show', $trip))->assertOk()->assertDontSee($path)
        ->assertInertia(fn ($page) => $page->where('trip.payments.0.proof_name', 'receipt.pdf'));
    $this->actingAs($accountant)->get(route('trips.proof', [$trip, 0]))->assertOk();
    $this->post($url, ['action' => 'confirm', 'payment' => 0])->assertRedirect();
    expect($trip->fresh()->stage)->toBe('sales_order')->and($trip->fresh()->order_code)->not->toBeNull()->and($trip->fresh()->invoice_code)->not->toBeNull();
    $code = $trip->fresh()->order_code;
    $this->post($url, ['action' => 'confirm', 'payment' => 0])->assertConflict();
    expect($trip->fresh()->order_code)->toBe($code);
});

it('leaves the quotation returned when the revised price is invalid', function () {
    $rep = User::factory()->create();
    $trip = Trip::factory()->for($rep, 'owner')->create([
        'stage' => 'changes', 'nationality' => 'Egyptian', 'price_cents' => 100000,
        'manager_note' => 'Please revise the price.', 'program' => [['kind' => 'activity', 'name' => 'Tour']],
    ]);

    $this->actingAs($rep)->post(route('trips.update', $trip), ['action' => 'submit', 'price_cents' => 0])
        ->assertSessionHasErrors('price_cents');

    $this->assertDatabaseHas('trips', [
        'id' => $trip->id, 'stage' => 'changes', 'price_cents' => 100000, 'manager_note' => 'Please revise the price.',
    ]);
});

it('requires quotation edit permission to submit a revised price', function () {
    $role = AccessRole::factory()->create([
        'profile' => 'rep', 'matrix_permissions' => ['trips.file.view', 'trips.quotations.submit'],
    ]);
    $rep = User::factory()->create(['role' => $role->key]);
    $trip = Trip::factory()->for($rep, 'owner')->create([
        'stage' => 'changes', 'nationality' => 'Egyptian', 'price_cents' => 100000,
        'program' => [['kind' => 'activity', 'name' => 'Tour']],
    ]);

    $this->actingAs($rep)->post(route('trips.update', $trip), ['action' => 'submit', 'price_cents' => 120000])
        ->assertForbidden();

    $this->assertDatabaseHas('trips', ['id' => $trip->id, 'stage' => 'changes', 'price_cents' => 100000]);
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
    $trip = Trip::factory()->create(['owner_id' => $rep->id, 'nationality' => 'Egyptian']);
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
    expect($trip->fresh()->payments[0])->not->toHaveKey('proof');
    $this->actingAs($rep)->post(route('trips.update', $trip), ['action' => 'upload', 'payment' => 0, 'proof' => UploadedFile::fake()->create('new.pdf', 10, 'application/pdf')])->assertRedirect();
    expect($trip->fresh()->payments[0]['status'])->toBe('uploaded');
});

it('updates due batches without modifying submitted or confirmed batches', function () {
    $rep = User::factory()->create();
    $confirmed = ['label' => 'Deposit', 'amount_cents' => 3000, 'due' => '2027-04-01', 'status' => 'confirmed', 'confirmed_at' => '2027-04-01T12:00:00Z'];
    $uploaded = ['label' => 'Second batch', 'amount_cents' => 2000, 'due' => '2027-04-08', 'status' => 'uploaded', 'proof' => 'payment-proofs/receipt.pdf', 'proof_name' => 'receipt.pdf'];
    $due = ['label' => 'Final batch', 'amount_cents' => 5000, 'due' => '2027-04-14', 'status' => 'due'];
    $trip = Trip::factory()->for($rep, 'owner')->create([
        'stage' => 'sales_order', 'order_code' => 'SO-1', 'price_cents' => 10000,
        'payments' => [$confirmed, $uploaded, $due],
    ]);
    $url = route('trips.update', $trip);
    $revision = $this->actingAs($rep)->get(route('trips.show', $trip))->inertiaProps('trip.payment_revision');
    $batches = [
        ['label' => 'Deposit', 'amount_cents' => 3000, 'due' => '2027-04-01'],
        ['label' => 'Second batch', 'amount_cents' => 2000, 'due' => '2027-04-08'],
        ['label' => 'Third batch', 'amount_cents' => 4000, 'due' => '2027-04-14'],
        ['label' => 'Fourth batch', 'amount_cents' => 1000, 'due' => '2027-04-20'],
    ];
    $changedUploaded = $batches;
    $changedUploaded[1]['due'] = '2027-04-09';
    $this->post($url, ['action' => 'plan', 'payments' => $changedUploaded])->assertSessionHasErrors('payments');
    expect($trip->fresh()->payments)->toBe([$confirmed, $uploaded, $due]);

    $this->post($url, ['action' => 'plan', 'payments' => $batches, 'payment_revision' => $revision])
        ->assertSessionHasNoErrors()->assertRedirect();
    expect($trip->fresh()->payments)->toBe([
        $confirmed, $uploaded, [...$batches[2], 'status' => 'due'], [...$batches[3], 'status' => 'due'],
    ]);

    $this->actingAs(User::factory()->create(['role' => 'accounting']))
        ->post($url, ['action' => 'confirm', 'payment' => 2, 'payment_revision' => $revision])
        ->assertSessionHasErrors('payment');
    expect($trip->fresh()->payments[2]['status'])->toBe('due');
});

it('removes a due batch before submitted payments and preserves their details', function () {
    $rep = User::factory()->create();
    $due = ['label' => 'Extra batch', 'amount_cents' => 1000, 'due' => '2027-04-01', 'status' => 'due'];
    $uploaded = ['label' => 'Second batch', 'amount_cents' => 2000, 'due' => '2027-04-08', 'status' => 'uploaded', 'proof' => 'payment-proofs/receipt.pdf', 'proof_name' => 'receipt.pdf'];
    $confirmed = ['label' => 'Third batch', 'amount_cents' => 3000, 'due' => '2027-04-14', 'status' => 'confirmed', 'confirmed_at' => '2027-04-14T12:00:00Z'];
    $trip = Trip::factory()->for($rep, 'owner')->create([
        'stage' => 'sales_order', 'order_code' => 'SO-1', 'price_cents' => 10000,
        'payments' => [$due, $uploaded, $confirmed, ['label' => 'Final batch', 'amount_cents' => 4000, 'due' => '2027-04-20', 'status' => 'due']],
    ]);
    $revision = $this->actingAs($rep)->get(route('trips.show', $trip))->inertiaProps('trip.payment_revision');
    $batches = [
        ['label' => 'Second batch', 'amount_cents' => 2000, 'due' => '2027-04-08'],
        ['label' => 'Third batch', 'amount_cents' => 3000, 'due' => '2027-04-14'],
        ['label' => 'Final batch', 'amount_cents' => 5000, 'due' => '2027-04-20'],
    ];

    $this->post(route('trips.update', $trip), [
        'action' => 'plan', 'payments' => $batches, 'payment_revision' => $revision, 'removed_payments' => [0],
    ])->assertSessionHasNoErrors()->assertRedirect();

    expect($trip->fresh()->payments)->toBe([$uploaded, $confirmed, [...$batches[2], 'status' => 'due']]);
});

it('rejects attempts to remove locked or missing payment batches', function (int $index) {
    $rep = User::factory()->create();
    $payments = [
        ['label' => 'Deposit', 'amount_cents' => 3000, 'due' => '2027-04-01', 'status' => 'confirmed'],
        ['label' => 'Second batch', 'amount_cents' => 2000, 'due' => '2027-04-08', 'status' => 'uploaded'],
        ['label' => 'Final batch', 'amount_cents' => 5000, 'due' => '2027-04-14', 'status' => 'due'],
    ];
    $trip = Trip::factory()->for($rep, 'owner')->create(['stage' => 'sales_order', 'price_cents' => 10000, 'payments' => $payments]);
    $revision = $this->actingAs($rep)->get(route('trips.show', $trip))->inertiaProps('trip.payment_revision');

    $this->post(route('trips.update', $trip), [
        'action' => 'plan', 'payment_revision' => $revision, 'removed_payments' => [$index],
        'payments' => [['label' => 'Final batch', 'amount_cents' => 10000, 'due' => '2027-04-14']],
    ])->assertSessionHasErrors('removed_payments');

    expect($trip->fresh()->payments)->toBe($payments);
})->with([0, 1, 3]);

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
    $data = ['action' => 'requirements', 'destination' => 'Cairo', 'arrival' => '2027-06-01', 'departure' => '2027-06-10', 'price_cents' => 500000, 'budget_cents' => 600000, 'hotel_level' => '4 Stars Superior', 'nationality' => 'Egyptian', 'notes' => 'Early check-in'];
    $this->actingAs($rep)->post(route('trips.update', $trip), $data)->assertRedirect();
    expect($trip->fresh()->budget_cents)->toBe(600000)->and($trip->fresh()->hotel_level)->toBe('4 Stars Superior');
    $this->assertDatabaseHas('trips', ['id' => $trip->id, 'nationality' => 'Egyptian']);
    $trip->forceFill(['program' => [['date' => '2027-06-02', 'end' => '2027-06-04']]])->save();
    $this->post(route('trips.update', $trip), [...$data, 'arrival' => '2027-06-03'])->assertSessionHasErrors('arrival');
    $trip->forceFill(['stage' => 'pending_approval'])->save();
    $this->post(route('trips.update', $trip), $data)->assertSessionHasErrors('action');
});

it('saves and displays the lead nationality after acceptance without editing locked requirements', function () {
    $rep = User::factory()->create();
    $trip = Trip::factory()->for($rep, 'owner')->create([
        'stage' => 'accepted',
        'country' => 'Germany',
        'destination' => 'Cairo',
    ]);
    $url = route('trips.update', $trip);

    $this->actingAs($rep)->post($url, [
        'action' => 'requirements', 'nationality' => 'مصرية',
    ])->assertSessionHasNoErrors()->assertRedirect();

    $this->assertDatabaseHas('trips', [
        'id' => $trip->id, 'nationality' => 'مصرية', 'country' => 'Germany', 'destination' => 'Cairo',
    ]);
    $this->get(route('trips.show', $trip))->assertOk()
        ->assertInertia(fn ($page) => $page->where('trip.nationality', 'مصرية'));
});

it('requires a saved nationality before advancing the lead', function (string $stage, string $action, string $role) {
    $rep = User::factory()->create();
    $user = $role === 'rep' ? $rep : User::factory()->create(['role' => $role]);
    $trip = Trip::factory()->for($rep, 'owner')->create(['stage' => $stage]);

    $this->actingAs($user)->post(route('trips.update', $trip), [
        'action' => $action, 'nationality' => 'Egyptian',
    ])->assertSessionHasErrors('nationality');

    $this->assertDatabaseHas('trips', [
        'id' => $trip->id, 'stage' => $stage, 'nationality' => null, 'order_code' => null,
    ]);
})->with([
    'save the program' => ['new', 'save', 'rep'],
    'submit the quotation' => ['quotation', 'submit', 'rep'],
    'approve the quotation' => ['pending_approval', 'approve', 'manager'],
    'open the payment plan' => ['approved', 'accept', 'rep'],
    'create a sales order' => ['accepted', 'confirm', 'accounting'],
]);

it('rejects an invalid or blank nationality after acceptance', function () {
    $rep = User::factory()->create();
    $trip = Trip::factory()->for($rep, 'owner')->create(['stage' => 'accepted', 'nationality' => 'Egyptian']);
    $url = route('trips.update', $trip);

    $this->actingAs($rep)->post($url, ['action' => 'requirements', 'nationality' => str_repeat('a', 101)])
        ->assertSessionHasErrors('nationality');
    $this->assertDatabaseHas('trips', ['id' => $trip->id, 'nationality' => 'Egyptian']);

    $this->post($url, ['action' => 'requirements', 'nationality' => '   '])
        ->assertSessionHasErrors('nationality');
    $this->assertDatabaseHas('trips', ['id' => $trip->id, 'nationality' => 'Egyptian']);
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
