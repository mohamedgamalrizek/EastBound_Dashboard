<?php

use App\Models\Trip;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('saves companions calculates ages uploads privately and verifies passports', function () {
    Storage::fake('local');
    $rep = User::factory()->create();
    $trip = Trip::factory()->create(['owner_id' => $rep->id]);
    $adult = ['id' => null, 'name' => 'Main Client', 'relation' => 'Main client', 'age' => 40, 'phone' => '123', 'nationality' => 'Egyptian', 'passport_number' => 'ABC', 'passport_expiry' => '2030-01-01', 'notes' => 'Vegetarian'];
    $child = [...$adult, 'name' => 'Child', 'relation' => 'Child', 'age' => 8];
    $this->actingAs($rep)->post(route('trips.update', $trip), ['action' => 'travelers', 'travelers' => [$adult, $child]])->assertRedirect();
    expect($trip->fresh()->adults)->toBe(1)->and($trip->fresh()->children)->toBe(1);
    $id = $trip->fresh()->travelers[0]['id'];
    $this->post(route('trips.update', $trip), ['action' => 'passport', 'traveler' => $id, 'passport' => UploadedFile::fake()->create('passport.pdf', 10, 'application/pdf')])->assertRedirect();
    $path = $trip->fresh()->travelers[0]['passport_path'];
    Storage::disk('local')->assertExists($path);
    $this->get(route('trips.show', $trip))->assertOk()->assertDontSee($path);
    $this->get(route('trips.passport', [$trip, $id]))->assertOk();
    $this->post(route('trips.update', $trip), ['action' => 'verify', 'traveler' => $id])->assertForbidden();
    $this->actingAs(User::factory()->create(['role' => 'gm']))->post(route('trips.update', $trip), ['action' => 'verify', 'traveler' => $id])->assertRedirect();
    expect($trip->fresh()->travelers[0]['status'])->toBe('Verified');
    $this->actingAs($rep)->post(route('trips.update', $trip), ['action' => 'travelers', 'travelers' => [[...$adult, 'id' => $id, 'passport_number' => 'Changed']]])->assertRedirect();
    expect($trip->fresh()->travelers[0]['status'])->toBe('Pending')->and($trip->fresh()->children)->toBe(0);
});

it('rejects cross-owner access and locks completed traveler records', function () {
    $rep = User::factory()->create();
    $other = User::factory()->create();
    $trip = Trip::factory()->create(['owner_id' => $rep->id, 'stage' => 'completed']);
    $this->actingAs($other)->post(route('trips.update', $trip), ['action' => 'travelers'])->assertNotFound();
    $this->get(route('trips.passport', [$trip, 'unknown']))->assertNotFound();
    $this->actingAs($rep)->post(route('trips.update', $trip), ['action' => 'travelers'])->assertSessionHasErrors('action');
});

it('rejects forged verification and invalid traveler input', function () {
    $rep = User::factory()->create();
    $trip = Trip::factory()->create(['owner_id' => $rep->id]);
    $this->actingAs($rep)->post(route('trips.update', $trip), ['action' => 'travelers', 'travelers' => [['name' => 'Client', 'age' => 111, 'relation' => 'Unknown', 'status' => 'Verified']]])->assertSessionHasErrors(['travelers.0', 'travelers.0.age', 'travelers.0.relation']);
    expect($trip->fresh()->travelers)->toBeNull();
});
