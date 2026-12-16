<?php

use App\Models\Trip;
use App\Models\TripProgramTemplate;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('saves shared trip program templates and returns them on trip pages', function () {
    $rep = User::factory()->create(['role' => 'rep']);
    $trip = Trip::factory()->create(['owner_id' => $rep->id, 'stage' => 'quotation']);
    $program = [[
        'kind' => 'hotel', 'city' => 'Cairo', 'name' => 'Nile Hotel', 'date' => '2027-01-10',
        'end' => '2027-01-12', 'rooms' => '1 × Double Standard', 'pax' => 2, 'note' => 'High floor',
    ]];

    $this->actingAs($rep)->post(route('trips.update', $trip), [
        'action' => 'save_template', 'template_name' => 'Cairo Weekend', 'program' => $program,
    ])->assertRedirect();

    expect(TripProgramTemplate::sole()->program)->toBe($program);

    $this->get(route('trips.show', $trip))->assertInertia(fn (Assert $page) => $page
        ->component('Trip')
        ->has('templates', 1)
        ->where('templates.0.name', 'Cairo Weekend')
        ->where('templates.0.program.0.name', 'Nile Hotel'));
});
