<?php

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\Passkeys;

test('login screen can be rendered', function () {
    $response = $this->get(route('login'));

    $response->assertOk();
});

test('users can authenticate using the login screen', function () {
    $user = User::factory()->create();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));
});

test('users with two factor enabled are redirected to two factor challenge', function () {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]);

    $user = User::factory()->withTwoFactor()->create();

    $response = $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response->assertRedirect(route('two-factor.login'));
    $response->assertSessionHas('login.id', $user->id);
    $this->assertGuest();
});

test('users can not authenticate with invalid password', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $this->assertGuest();
});

test('users can logout', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('logout'));

    $response->assertRedirect(route('home'));

    $this->assertGuest();
});

test('users are rate limited', function () {
    $user = User::factory()->create();

    RateLimiter::increment(md5('login'.implode('|', [$user->email, '127.0.0.1'])), amount: 5);

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $response->assertTooManyRequests();
});

test('the B2B staff portal renders its own login page', function () {
    $this->get(route('b2b.login'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('auth/B2bLogin'));
});

test('a travel agency signs in through the partner portal and only reaches its own packages', function () {
    $partner = User::factory()->create(['role' => 'b2b', 'username' => 'agency-portal']);
    $this->get(route('partner.login'))->assertInertia(fn (Assert $page) => $page
        ->component('auth/B2bLogin')->where('staff', false));

    $this->post(route('partner.login.store'), ['email' => $partner->username, 'password' => 'password'])
        ->assertRedirect(route('dashboard', absolute: false));
    $this->assertAuthenticatedAs($partner);
    $this->get(route('dashboard'))->assertRedirect(route('b2b.index', ['view' => 'packages']));
    $this->get(route('b2b.index', ['view' => 'overview']))->assertForbidden();
    $this->post(route('b2b.logout'))->assertRedirect(route('partner.login'));
});

test('B2B staff can only sign in through their portal', function (string $role) {
    $user = User::factory()->create(['role' => $role, 'username' => $role.'-staff']);
    $credentials = ['email' => $user->username, 'password' => 'password'];

    $this->from(route('login'))->post(route('login.store'), $credentials)
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors('email');
    $this->assertGuest();

    $this->post(route('b2b.login.store'), $credentials)
        ->assertRedirect(route('dashboard', absolute: false));
    $this->assertAuthenticatedAs($user);

    $dashboard = $this->get(route('dashboard'));
    if ($role === 'b2bmanager') {
        $dashboard->assertRedirect(route('b2b.index', ['view' => 'overview']));
    } else {
        $dashboard->assertOk()->assertInertia(fn (Assert $page) => $page->component('Dashboard'));
    }

    $this->post(route('b2b.logout'))->assertRedirect(route('b2b.login'));
    $this->assertGuest();
})->with(['b2bmanager', 'b2bsales']);

test('other roles and inactive staff cannot sign in to the B2B staff portal', function (string $role, bool $active) {
    $user = User::factory()->create(['role' => $role, 'active' => $active]);

    $this->from(route('b2b.login'))->post(route('b2b.login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('b2b.login'))->assertSessionHasErrors('email');
    $this->assertGuest();
})->with([
    'direct sales' => ['rep', true],
    'travel agency' => ['b2b', true],
    'inactive B2B staff' => ['b2bsales', false],
]);

test('B2B staff still complete two factor authentication from their portal', function () {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());
    $user = User::factory()->withTwoFactor()->create(['role' => 'b2bsales']);

    $this->post(route('b2b.login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('two-factor.login'));
    $this->assertGuest();

    $this->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-1'])
        ->assertRedirect(route('dashboard', absolute: false));
    $this->assertAuthenticatedAs($user);
});

test('the main passkey login only authorizes users of the main login', function (string $role, bool $allowed) {
    $user = User::factory()->create(['role' => $role]);
    $passkey = new Passkey;
    $passkey->setRelation('user', $user);

    expect(Passkeys::allowsLogin(Request::create('/passkeys/login', 'POST'), $passkey))->toBe($allowed);
})->with([
    'B2B manager' => ['b2bmanager', false],
    'B2B sales' => ['b2bsales', false],
    'direct sales' => ['rep', true],
]);

test('each B2B staff role can open only its assigned workspace pages', function (string $role) {
    $this->actingAs(User::factory()->create(['role' => $role]));

    foreach (['bookings', 'packages', 'partners'] as $view) {
        $this->get(route('b2b.index', ['view' => $view]))->assertOk();
    }

    $overview = $this->get(route('b2b.index', ['view' => 'overview']));
    $profile = $this->get(route('insights.index', ['view' => 'profile']));
    $this->get('/flow')->assertNotFound();

    if ($role === 'b2bmanager') {
        $overview->assertOk();
        $profile->assertForbidden();
    } else {
        $overview->assertForbidden();
        $profile->assertOk()->assertInertia(fn (Assert $page) => $page->component('Insights')
            ->where('view', 'profile')->has('trips', 0)->has('websites', 0));
    }

    foreach (['trips.index', 'hotels.index', 'accounting.index', 'users.index', 'notifications.index'] as $page) {
        $this->get(route($page))->assertForbidden();
    }
})->with(['b2bmanager', 'b2bsales']);
