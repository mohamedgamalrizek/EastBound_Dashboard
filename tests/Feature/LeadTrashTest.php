<?php

use App\Models\AccessRole;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

it('moves a lead out of the pipeline and restores it with its original stage and owner', function () {
    $manager = User::factory()->create(['role' => 'manager']);
    $rep = User::factory()->create(['role' => 'rep']);
    $lead = Trip::factory()->create(['owner_id' => $rep->id, 'stage' => 'quotation']);

    $this->actingAs($manager)->get(route('trips.show', $lead))->assertInertia(fn (Assert $page) => $page
        ->where('trip.can_delete_lead', true));
    $this->delete(route('trips.destroy', $lead))->assertRedirect(route('trips.trash.index'));
    $this->assertSoftDeleted($lead);
    $this->get(route('trips.show', $lead))->assertNotFound();
    $this->get(route('trips.index', ['view' => 'quotations']))->assertInertia(fn (Assert $page) => $page->has('trips.data', 0));
    $this->get(route('trips.trash.index'))->assertInertia(fn (Assert $page) => $page->component('DeletedLeads')
        ->where('leads.data.0.id', $lead->id)->where('leads.data.0.owner_name', $rep->name));

    $this->post(route('trips.trash.restore', $lead))->assertRedirect(route('trips.trash.index'));
    expect($lead->refresh()->stage)->toBe('quotation')->and($lead->owner_id)->toBe($rep->id);
    $this->assertNotSoftDeleted($lead);
    $this->get(route('trips.show', $lead))->assertOk();
});

it('only purges trashed leads with permission and removes their attachments and notifications', function () {
    Storage::fake('local');
    Storage::disk('local')->put('passports/trash-test.pdf', 'test file');
    $manager = User::factory()->create(['role' => 'manager']);
    $gm = User::factory()->create(['role' => 'gm']);
    $rep = User::factory()->create(['role' => 'rep']);
    $lead = Trip::factory()->create(['owner_id' => $rep->id, 'travelers' => [['passport_path' => 'passports/trash-test.pdf']]]);
    $notification = $rep->notifications()->firstOrFail();

    $this->actingAs($gm)->delete(route('trips.trash.purge', $lead))->assertNotFound();
    $this->actingAs($manager)->delete(route('trips.destroy', $lead))->assertRedirect();
    Storage::disk('local')->assertExists('passports/trash-test.pdf');
    $this->delete(route('trips.trash.purge', $lead))->assertForbidden();

    $this->actingAs($gm)->delete(route('trips.trash.purge', $lead))->assertRedirect(route('trips.trash.index'));
    $this->assertModelMissing($lead);
    $this->assertModelMissing($notification);
    Storage::disk('local')->assertMissing('passports/trash-test.pdf');
    $this->post(route('trips.trash.restore', $lead))->assertNotFound();
});

it('protects active orders and payment records even when a lead was marked lost', function () {
    $this->actingAs(User::factory()->create(['role' => 'gm']));
    $order = Trip::factory()->create(['stage' => 'sales_order', 'order_code' => 'SO-TRASH']);
    $lost = Trip::factory()->create(['stage' => 'lost', 'payments' => [['status' => 'uploaded']]]);
    foreach ([$order, $lost] as $lead) {
        $this->delete(route('trips.destroy', $lead))->assertSessionHasErrors('lead');
        $this->assertNotSoftDeleted($lead);
    }
});

it('honors matrix trash permissions and limits delegated reps to their own leads', function () {
    $role = AccessRole::where('key', 'rep')->firstOrFail();
    $role->forceFill(['matrix_permissions' => ['trips.leads.delete', 'trips.trash.view', 'trips.trash.restore']])->save();
    $rep = User::factory()->create(['role' => 'rep']);
    $own = Trip::factory()->create(['owner_id' => $rep->id]);
    $other = Trip::factory()->create();

    $this->actingAs($rep)->delete(route('trips.destroy', $other))->assertNotFound();
    $this->delete(route('trips.destroy', $own))->assertRedirect();
    $other->delete();
    $this->get(route('trips.trash.index'))->assertInertia(fn (Assert $page) => $page
        ->has('leads.data', 1)->where('leads.data.0.id', $own->id));
    $this->post(route('trips.trash.restore', $other))->assertNotFound();

    $this->actingAs(User::factory()->create(['role' => 'ceo']))
        ->get(route('trips.trash.index'))->assertForbidden();
});
