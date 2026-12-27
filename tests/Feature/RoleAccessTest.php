<?php

use App\Models\AccessRole;
use App\Models\Hotel;
use App\Models\PartnerBooking;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vendor;
use App\Models\WebsiteContent;
use Inertia\Testing\AssertableInertia as Assert;

it('creates a custom role and enforces its permissions for assigned users', function () {
    $admin = User::factory()->create(['role' => 'gm']);
    $this->actingAs($admin)->post(route('roles.store'), ['name' => 'Quotation reviewer', 'profile' => 'manager', 'description' => 'Review only', 'read_only' => false, 'permissions' => ['seePlan']])->assertSessionHasNoErrors();
    $role = AccessRole::where('name', 'Quotation reviewer')->sole();
    $user = User::factory()->create(['role' => $role->key]);
    expect($user->can('seePlan'))->toBeTrue()->and($user->can('approve'))->toBeFalse();
    $this->actingAs($user)->get(route('trips.index', ['view' => 'approvals']))->assertOk();
    $this->get(route('roles.index'))->assertForbidden();
    $this->post(route('roles.store'), [])->assertForbidden();
    $this->actingAs($admin->fresh())->get(route('roles.index'))->assertInertia(fn (Assert $page) => $page->component('Roles')->has('roles', 10));
});

it('updates permissions immediately and rejects stale edits', function () {
    $role = AccessRole::where('key', 'manager')->sole();
    $this->actingAs(User::factory()->create(['role' => 'gm']));
    $data = ['name' => $role->name, 'profile' => 'manager', 'read_only' => false, 'permissions' => ['seePlan'], 'version' => 1];
    $this->put(route('roles.update', $role), $data)->assertSessionHasNoErrors();
    expect(User::factory()->create(['role' => 'manager'])->can('approve'))->toBeFalse();
    $this->put(route('roles.update', $role), $data)->assertSessionHasErrors('version');
});

it('protects system roles and in-use roles and deletes an unused custom role', function () {
    $this->actingAs(User::factory()->create(['role' => 'gm']));
    $this->delete(route('roles.destroy', AccessRole::where('key', 'rep')->sole()))->assertSessionHasErrors('role');
    $role = AccessRole::factory()->create();
    $user = User::factory()->create(['role' => $role->key]);
    $this->delete(route('roles.destroy', $role))->assertSessionHasErrors('role');
    $user->forceFill(['role' => 'rep'])->save();
    $this->delete(route('roles.destroy', $role))->assertRedirect();
    expect($role->fresh())->toBeNull();
});

it('preserves executive read-only mode and administrator access', function () {
    $this->actingAs(User::factory()->create(['role' => 'gm']));
    foreach (['gm', 'ceo'] as $key) {
        $role = AccessRole::where('key', $key)->sole();
        $this->put(route('roles.update', $role), ['name' => $role->name, 'profile' => $key, 'read_only' => false, 'permissions' => [], 'version' => 1])->assertSessionHasErrors();
    }
    $role = AccessRole::factory()->create(['profile' => 'gm', 'read_only' => true, 'permissions' => ['manageUsers', 'seeCost']]);
    $user = User::factory()->create(['role' => $role->key]);
    expect($user->can('manageUsers'))->toBeFalse()->and($user->can('seeCost'))->toBeTrue();
    $this->actingAs($user)->post(route('trips.store'), [])->assertForbidden();
    $this->post(route('logout'))->assertRedirect();
});

it('enforces the matrix independently of the role profile and opens the first allowed page after login', function () {
    $admin = User::factory()->create(['role' => 'gm']);
    $this->actingAs($admin)->post(route('roles.store'), [
        'name' => 'Hotel reader', 'read_only' => false, 'matrix_permissions' => ['hotels.view'],
    ])->assertSessionHasNoErrors();
    $role = AccessRole::where('name', 'Hotel reader')->sole();
    $reader = User::factory()->create(['role' => $role->key]);

    $this->actingAs($reader)->get(route('dashboard'))->assertRedirect(route('hotels.index'));
    $this->get(route('hotels.index'))->assertInertia(fn (Assert $page) => $page
        ->where('flow.permissions', ['hotels.view']));
    $this->get(route('trips.index'))->assertForbidden();
    $this->get(route('website-studio.index'))->assertForbidden();
    $this->get(route('roles.index'))->assertForbidden();
    $this->post(route('hotels.store'), [])->assertForbidden();

    $this->actingAs($admin)->put(route('roles.update', $role), [
        'name' => $role->name, 'read_only' => false, 'version' => $role->version,
        'matrix_permissions' => ['hotels.create'],
    ])->assertSessionHasNoErrors();
    $this->actingAs($reader->fresh())->get(route('hotels.index'))->assertForbidden();
    $this->post(route('hotels.store'), [])->assertSessionHasErrors('name');
});

it('allows deleting a hotel independently from adding or editing one', function () {
    $role = AccessRole::factory()->create(['profile' => 'gm', 'matrix_permissions' => ['hotels.view', 'hotels.delete']]);
    $hotel = Hotel::factory()->create();

    $this->actingAs(User::factory()->create(['role' => $role->key]));
    $this->post(route('hotels.store'), [])->assertForbidden();
    $this->post(route('hotels.store'), ['id' => $hotel->id])->assertForbidden();
    $this->post(route('hotels.category', $hotel), ['name' => 'Upgrade'])->assertForbidden();
    $this->delete(route('accounting.destroyVendor', Vendor::factory()->create()))->assertForbidden();
    $this->delete(route('hotels.destroy', $hotel))->assertRedirect();
    expect($hotel->fresh())->toBeNull();
});

it('exposes and grants vendor deletion independently through Roles and Permissions', function () {
    $admin = User::factory()->create(['role' => 'gm']);
    $this->actingAs($admin)->get(route('roles.index'))->assertInertia(fn (Assert $page) => $page
        ->where('matrix.Accounting', fn ($rows): bool => collect($rows)
            ->where('key', 'accounting.vendors')->pluck('actions')->collapse()->contains('key', 'accounting.vendors.delete')));

    $this->post(route('roles.store'), [
        'name' => 'Vendor removal', 'read_only' => false,
        'matrix_permissions' => ['accounting.vendors.view', 'accounting.vendors.delete'],
    ])->assertSessionHasNoErrors();
    $role = AccessRole::where('name', 'Vendor removal')->sole();
    $vendor = Vendor::factory()->create();
    $hotel = Hotel::factory()->create();

    $this->actingAs(User::factory()->create(['role' => $role->key]));
    $this->post(route('accounting.vendor'), ['id' => $vendor->id])->assertForbidden();
    $this->delete(route('hotels.destroy', $hotel))->assertForbidden();
    $this->delete(route('accounting.destroyVendor', $vendor))->assertRedirect();
    $this->assertModelMissing($vendor);
});

it('keeps accounting invoices scoped to assigned records for a sales rep', function () {
    $role = AccessRole::factory()->create(['profile' => 'rep', 'matrix_permissions' => ['accounting.invoices.view']]);
    $rep = User::factory()->create(['role' => $role->key]);
    $own = PartnerBooking::factory()->create(['status' => 'Approved', 'owner_id' => $rep->id]);
    PartnerBooking::factory()->create(['status' => 'Approved', 'owner_id' => User::factory()]);

    $this->actingAs($rep)->get(route('accounting.index', ['view' => 'invoices']))
        ->assertInertia(fn (Assert $page) => $page->has('bookings', 1)
            ->where('bookings.0.id', $own->id)->missing('bookings.0.cost_cents'));
});

it('preserves record ownership and applies read-only mode to matrix roles', function () {
    $role = AccessRole::factory()->create([
        'profile' => 'rep', 'read_only' => true,
        'matrix_permissions' => ['trips.leads.view', 'trips.file.view', 'trips.quotations.update'],
    ]);
    $rep = User::factory()->create(['role' => $role->key]);
    $own = Trip::factory()->create(['owner_id' => $rep->id]);
    $other = Trip::factory()->create();

    $this->actingAs($rep)->get(route('trips.index'))->assertInertia(fn (Assert $page) => $page
        ->where('trips.total', 1)->missing('flow.permissions.2'));
    $this->get(route('trips.show', $own))->assertOk();
    $this->get(route('trips.show', $other))->assertNotFound();
    $this->post(route('trips.update', $own), ['action' => 'save'])->assertForbidden();
});

it('blocks role delegation and account assignment above the acting administrator’s permissions', function () {
    $delegated = AccessRole::factory()->create([
        'profile' => 'gm', 'matrix_permissions' => ['roles.create', 'roles.update', 'users.create', 'users.update', 'hotels.view'],
    ]);
    $this->actingAs(User::factory()->create(['role' => $delegated->key]));
    $this->post(route('roles.store'), [
        'name' => 'Higher access', 'read_only' => false, 'matrix_permissions' => ['hotels.delete'],
    ])->assertSessionHasErrors('permissions');
    $this->post(route('users.store'), [
        'name' => 'Another administrator', 'email' => 'another@example.test', 'password' => 'long-test-password', 'role' => 'gm',
    ])->assertForbidden();
    $admin = User::factory()->create(['role' => 'gm']);
    $this->patch(route('users.update', $admin), [
        'role' => 'gm',
        'active' => true,
        'password' => 'new-test-password-123',
        'password_confirmation' => 'new-test-password-123',
    ])->assertForbidden();
    expect($admin->fresh()->password)->toBe($admin->password);
    $gm = AccessRole::where('key', 'gm')->sole();
    $this->put(route('roles.update', $gm), [
        'name' => $gm->name, 'read_only' => false, 'version' => $gm->version, 'matrix_permissions' => [],
    ])->assertForbidden();
});

it('hides partner roles from Users and rejects attempts to assign them there', function () {
    $admin = User::factory()->create(['role' => 'gm']);
    $staff = User::factory()->create(['role' => 'rep']);
    $partner = User::factory()->create(['role' => 'b2b']);
    $partnerRole = AccessRole::factory()->create(['profile' => 'b2b']);

    $this->actingAs($admin)->get(route('users.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Users')
            ->missing('assignableRoles.b2b')->missing('assignableRoles.'.$partnerRole->key)->has('assignableRoles.rep'));

    $this->post(route('users.store'), [
        'name' => 'New partner', 'email' => 'new-partner@example.test', 'password' => 'new-test-password-123', 'role' => 'b2b',
    ])->assertSessionHasErrors('role');
    $this->patch(route('users.update', $staff), ['role' => $partnerRole->key, 'active' => true])->assertSessionHasErrors('role');
    $this->assertDatabaseHas('users', ['id' => $staff->id, 'role' => 'rep']);
    $this->assertDatabaseHas('users', ['id' => $partner->id, 'role' => 'b2b', 'deleted_at' => null]);
});

it('removes a user from Users and denies authentication while keeping their trips and ownership', function () {
    $admin = User::factory()->create(['role' => 'gm']);
    $staff = User::factory()->create(['role' => 'rep', 'remember_token' => 'previous-remember-token']);
    $trip = Trip::factory()->for($staff, 'owner')->create();

    $this->actingAs($admin)->from(route('users.index'))->delete(route('users.destroy', $staff))
        ->assertSessionHasNoErrors()->assertRedirect(route('users.index'));

    $this->assertSoftDeleted($staff);
    $this->assertDatabaseHas('users', ['id' => $staff->id, 'active' => false, 'remember_token' => null]);
    $this->get(route('users.index'))->assertInertia(fn (Assert $page) => $page->has('users', 1)->where('users.0.id', $admin->id));
    $this->get(route('trips.show', $trip))->assertInertia(fn (Assert $page) => $page->where('trip.owner.name', $staff->name));
    $this->patch(route('users.update', $staff), ['role' => 'rep', 'active' => true])->assertNotFound();

    $this->post(route('logout'));
    $this->post(route('login.store'), ['email' => $staff->email, 'password' => 'password'])->assertSessionHasErrors();
    $this->assertGuest();
});

it('prevents account deletion without permission or against your own or a higher access account', function () {
    $admin = User::factory()->create(['role' => 'gm']);
    $staff = User::factory()->create(['role' => 'rep']);
    $restrictedAdmin = User::factory()->create(['role' => AccessRole::factory()->create([
        'profile' => 'gm', 'matrix_permissions' => ['users.view', 'users.delete'],
    ])->key]);

    $this->actingAs($staff)->delete(route('users.destroy', $admin))->assertForbidden();
    $this->actingAs($restrictedAdmin)->delete(route('users.destroy', $admin))->assertForbidden();
    $this->actingAs($admin)->delete(route('users.destroy', $admin))->assertForbidden();

    $this->assertNotSoftDeleted($admin);
});

it('keeps the partner portal scoped to its account even when internal access is submitted', function () {
    $partnerRole = AccessRole::where('key', 'b2b')->sole();
    $this->actingAs(User::factory()->create(['role' => 'gm']))->put(route('roles.update', $partnerRole), [
        'name' => $partnerRole->name, 'read_only' => false, 'version' => $partnerRole->version,
        'matrix_permissions' => ['partner.packages.view', 'accounting.report.view'],
    ])->assertSessionHasErrors('permissions');

    $this->post(route('roles.store'), [
        'name' => 'Partner viewer', 'profile' => 'b2b', 'read_only' => false,
        'matrix_permissions' => ['partner.bookings.view'],
    ])->assertSessionHasNoErrors();
    $role = AccessRole::where('name', 'Partner viewer')->sole();
    expect($role->profile)->toBe('b2b')->and($role->matrix_permissions)->toBe(['partner.bookings.view']);
    $this->actingAs(User::factory()->create(['role' => $role->key]))
        ->get(route('b2b.index', ['view' => 'bookings']))->assertOk();
    $this->actingAs(User::factory()->create(['role' => 'b2b']))->get(route('accounting.index', ['view' => 'report']))->assertForbidden();
});

it('separates website publication from editing website content', function () {
    $role = AccessRole::factory()->create(['profile' => 'gm', 'matrix_permissions' => ['website.view', 'website.publish']]);
    $entry = WebsiteContent::factory()->create(['kind' => 'page', 'title' => 'Home', 'slug' => 'home'])->refresh();
    $this->actingAs(User::factory()->create(['role' => $role->key]));

    $this->get(route('website-studio.index', ['kind' => 'page', 'entry' => $entry->id]))
        ->assertInertia(fn (Assert $page) => $page->where('canEdit', false)->where('canPublish', true));
    $this->post(route('website-studio.save'), ['id' => $entry->id, 'title' => 'Edited'])->assertForbidden();
    $this->patch(route('website-studio.publication', $entry), [
        'version' => $entry->version, 'published_at' => now()->format('Y-m-d\TH:i'),
    ])->assertSessionHasNoErrors();
    $this->getJson('/api/v1/website/pages/home')->assertJsonPath('data.page.title', 'Home');
});
