<?php

use App\Models\Trip;
use App\Models\User;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

it('creates a reservation review task before a sales order and removes it after verification', function () {
    $sales = User::factory()->create(['role' => 'rep']);
    $reservation = User::factory()->create(['role' => 'reservation']);
    $trip = Trip::factory()->create(['owner_id' => $sales->id, 'stage' => 'new', 'order_code' => null]);
    $traveler = ['id' => (string) Str::uuid(), 'name' => 'Ahmed', 'relation' => 'Main client', 'age' => 30];
    unset($traveler['id']);
    $this->actingAs($sales)->post(route('trips.update', $trip), ['action' => 'travelers', 'travelers' => [$traveler]])->assertSessionHasNoErrors();
    $this->actingAs($reservation)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->has('tasks', 1)->where('tasks.0.tag', 'Verify travelers'));
    $this->get(route('trips.show', $trip))->assertOk();
    $this->getJson(route('notifications.feed'))->assertJsonPath('unread', 1);
    $id = $trip->fresh()->travelers[0]['id'];
    $this->post(route('trips.update', $trip), ['action' => 'verify', 'traveler' => $id])->assertSessionHasNoErrors();
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->has('tasks', 0));
    $this->actingAs($sales)->post(route('trips.update', $trip), ['action' => 'travelers', 'travelers' => [[...$traveler, 'id' => $id, 'age' => 31]]])->assertSessionHasNoErrors();
    $this->actingAs($reservation)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->has('tasks', 1));
});

it('does not grant reservation access to unrelated leads without travelers', function () {
    $trip = Trip::factory()->create(['order_code' => null, 'travelers' => []]);
    $this->actingAs(User::factory()->create(['role' => 'reservation']))->get(route('trips.show', $trip))->assertNotFound();
});
