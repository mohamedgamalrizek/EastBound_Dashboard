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

it('updates a managed account name email and password', function () {
    $admin = User::factory()->create(['role' => 'gm']);
    $target = User::factory()->create(['remember_token' => 'old-remember-token']);

    $this->actingAs($admin)->patch(route('users.update', $target), [
        'name' => 'Updated Account',
        'email' => 'Updated@Example.com',
        'password' => 'new-test-password-123',
        'password_confirmation' => 'new-test-password-123',
        'role' => $target->role,
        'active' => $target->active,
    ])->assertSessionHasNoErrors()->assertRedirect();

    $target->refresh();
    expect($target->name)->toBe('Updated Account')
        ->and($target->email)->toBe('updated@example.com')
        ->and($target->email_verified_at)->toBeNull()
        ->and($target->remember_token)->toBeNull()
        ->and(Hash::check('new-test-password-123', $target->password))->toBeTrue();
});

it('keeps the existing password when the managed account password is left blank', function () {
    $admin = User::factory()->create(['role' => 'gm']);
    $target = User::factory()->create();

    $this->actingAs($admin)->patch(route('users.update', $target), [
        'name' => 'Renamed Account',
        'email' => $target->email,
        'password' => '',
        'password_confirmation' => '',
        'role' => $target->role,
        'active' => $target->active,
    ])->assertSessionHasNoErrors()->assertRedirect();

    expect($target->fresh()->name)->toBe('Renamed Account')
        ->and($target->fresh()->password)->toBe($target->password)
        ->and($target->fresh()->email_verified_at)->not->toBeNull();
});

it('rejects a duplicate account email and an unconfirmed password', function () {
    $admin = User::factory()->create(['role' => 'gm', 'email' => 'taken@example.com']);
    $target = User::factory()->create();

    $this->actingAs($admin)->patch(route('users.update', $target), [
        'name' => 'Updated Account',
        'email' => 'Taken@Example.com',
        'password' => 'new-test-password-123',
        'password_confirmation' => 'different-password-123',
        'role' => $target->role,
        'active' => $target->active,
    ])->assertSessionHasErrors(['email', 'password']);

    expect($target->fresh()->name)->toBe($target->name)
        ->and($target->fresh()->email)->toBe($target->email)
        ->and($target->fresh()->password)->toBe($target->password);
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
