<?php

use App\Models\User;

it('allows the CEO to read existing business pages', function (string $url) {
    $this->actingAs(User::factory()->create(['role' => 'ceo']))->get($url)->assertOk();
})->with(['/dashboard', '/trips', '/trips?view=assign', '/trips?view=orders', '/hotels', '/b2b?view=packages', '/b2b?view=partners', '/accounting?view=report']);

it('blocks every CEO write request before any business action runs', function (string $method, string $url) {
    $this->actingAs(User::factory()->create(['role' => 'ceo']))->{$method}($url, [])->assertForbidden();
    $this->assertDatabaseCount('trips', 0);
})->with([['post', '/trips'], ['post', '/b2b/packages'], ['post', '/b2b/partners'], ['post', '/hotels'], ['post', '/accounting/expenses'], ['post', '/users']]);

it('allows CEO logout without granting write permissions', function () {
    $ceo = User::factory()->create(['role' => 'ceo']);
    expect($ceo->can('approve'))->toBeFalse()->and($ceo->can('b2b'))->toBeFalse()->and($ceo->can('seeCost'))->toBeTrue();
    $this->actingAs($ceo)->post(route('logout'))->assertRedirect();
    $this->assertGuest();
});
