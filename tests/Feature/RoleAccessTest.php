<?php

use App\Models\AccessRole;
use App\Models\User;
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
