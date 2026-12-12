<?php

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;

it('rejects public registration', function () {
    $this->get('/register')->assertNotFound();
    $this->post('/register', [])->assertNotFound();
});

it('protects account management from other roles', function (string $role) {
    $user = User::factory()->create(['role' => $role]);
    $target = User::factory()->create();
    $this->actingAs($user)->get(route('users.index'))->assertForbidden();
    $this->post(route('users.store'), [])->assertForbidden();
    $this->patch(route('users.update', $target), ['role' => 'gm', 'active' => true])->assertForbidden();
    expect($target->fresh()->role)->toBe('rep');
})->with(['rep', 'manager', 'accounting', 'reservation', 'b2bsales', 'b2b']);

it('allows the manager to create an account with a hashed password', function () {
    $admin = User::factory()->create(['role' => 'gm']);
    $this->actingAs($admin)->get(route('users.index'))->assertOk();
    $this->post(route('users.store'), ['name' => 'Reservations', 'email' => 'reserve@example.com', 'password' => 'a-long-password-123', 'role' => 'reservation', 'team' => 'Operations'])->assertRedirect();
    $user = User::where('email', 'reserve@example.com')->sole();
    expect($user->role)->toBe('reservation')->and($user->active)->toBeTrue()->and(Hash::check('a-long-password-123', $user->password))->toBeTrue();
});

it('rejects invalid account input without creating accounts', function () {
    $admin = User::factory()->create(['role' => 'gm']);
    $this->actingAs($admin)->post(route('users.store'), ['email' => $admin->email, 'password' => 'short', 'role' => 'root'])->assertSessionHasErrors(['name', 'email', 'password', 'role']);
    expect(User::count())->toBe(1);
});

it('updates access and prevents changing your own access', function () {
    $admin = User::factory()->create(['role' => 'gm']);
    $target = User::factory()->create();
    $this->actingAs($admin)->patch(route('users.update', $target), ['role' => 'accounting', 'active' => false, 'team' => 'Finance'])->assertRedirect();
    expect($target->fresh()->role)->toBe('accounting')->and($target->fresh()->active)->toBeFalse();
    $this->patch(route('users.update', $admin), ['role' => 'rep', 'active' => false])->assertForbidden();
    expect($admin->fresh()->role)->toBe('gm');
});

it('blocks disabled accounts at login and on existing sessions', function () {
    $user = User::factory()->create(['active' => false]);
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
    $this->assertGuest();
    $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
});

it('uses exactly the reference permissions for each role', function (string $role, array $permissions) {
    $user = User::factory()->create(['role' => $role]);
    $abilities = ['editProgram', 'clientAccept', 'editPlan', 'upload', 'seePlan', 'approve', 'assign', 'seeCost', 'confirmPay', 'payVendor', 'close', 'seeAcc', 'editExp', 'editVendors', 'book', 'editHotels', 'b2b', 'manageUsers'];
    foreach ($abilities as $ability) {
        expect(Gate::forUser($user)->allows($ability))->toBe(in_array($ability, $permissions, true));
    }
})->with([
    ['rep', ['editProgram', 'clientAccept', 'editPlan', 'upload', 'seePlan']],
    ['manager', ['approve', 'seePlan', 'assign']],
    ['accounting', ['seeCost', 'confirmPay', 'payVendor', 'close', 'seePlan', 'seeAcc', 'editExp', 'editVendors']],
    ['reservation', ['seeCost', 'book', 'editHotels', 'editVendors']],
    ['gm', ['editProgram', 'clientAccept', 'editPlan', 'upload', 'seePlan', 'approve', 'assign', 'seeCost', 'confirmPay', 'payVendor', 'close', 'seeAcc', 'editExp', 'editVendors', 'book', 'editHotels', 'b2b', 'manageUsers']],
    ['b2bsales', ['b2b']], ['b2b', []],
]);

it('creates a manager through the setup command without exposing its password', function () {
    $this->artisan('flow:create-admin', ['email' => 'owner@example.com'])
        ->expectsQuestion('Password (at least 12 characters)', 'secure-initial-password')
        ->expectsOutput('General manager created.')
        ->assertSuccessful();
    $user = User::where('email', 'owner@example.com')->sole();
    expect($user->role)->toBe('gm')->and(Hash::check('secure-initial-password', $user->password))->toBeTrue();
});

it('does not promote an existing user through the setup command', function () {
    $user = User::factory()->create();
    $this->artisan('flow:create-admin', ['email' => $user->email])
        ->expectsQuestion('Password (at least 12 characters)', 'secure-initial-password')
        ->assertFailed();
    expect($user->fresh()->role)->toBe('rep');
});
