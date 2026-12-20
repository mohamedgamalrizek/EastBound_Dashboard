<?php

use App\Models\SystemSetting;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

function leadApiPayload(array $changes = []): array
{
    return [...[
        'full_name' => 'Ahmed Hassan', 'email' => 'ahmed@example.com', 'phone' => '+201000000000',
        'website' => 'Egypt Tours', 'language' => 'English', 'country' => 'Egypt', 'campaign_source' => 'Google Ads',
        'subject' => 'Tour packages', 'destinations' => 'Cairo, Luxor', 'from_date' => '2026-11-01', 'to_date' => '2026-11-07',
        'duration' => 7, 'adults' => 2, 'children' => 0, 'budget' => 'high', 'value' => 2500,
        'comments' => 'عايز برنامج شامل الإقامة', 'created_at' => '2026-10-16 10:00:00',
    ], ...$changes];
}

function configureLeadApiKey(): string
{
    $key = 'flowtt_test_'.str_repeat('a', 64);
    SystemSetting::current()->forceFill(['lead_api_key' => $key, 'lead_api_key_hash' => hash('sha256', $key)])->save();

    return $key;
}

it('receives an external lead with exact money and sends it to the assignment queue', function () {
    $this->travelTo(now()->setDate(2026, 12, 11));
    $key = configureLeadApiKey();
    $response = $this->withHeader('X-App-Key', $key)->postJson(route('api.v1.leads.store'), leadApiPayload(['value' => '2500.29', 'budget_amount' => '3000.10']));
    $response->assertCreated()->assertJsonPath('data.stage', 'new')->assertJsonPath('data.assignment_status', 'waiting_for_assignment')->assertJsonPath('data.duration', 7)->assertJsonPath('data.nights', 6)->assertJsonMissingPath('replayed')->assertJsonMissingPath('data.email');
    $lead = Trip::sole();
    expect($lead->name)->toBe('Ahmed Hassan')->and($lead->website)->toBe('Egypt Tours')->and($lead->source)->toBe('Google Ads')->and($lead->interest)->toBe('Tour packages')->and($lead->price_cents)->toBe(250029)->and($lead->budget_cents)->toBe(300010)->and($lead->budget_label)->toBe('high')->and($lead->source_created_at)->toBe('2026-10-16 10:00:00')->and($lead->created_at->toDateString())->toBe('2026-12-11')->and($lead->owner_id)->toBeNull()->and($lead->assigned_at)->toBeNull()->and($lead->notes)->toBe('عايز برنامج شامل الإقامة');
    $this->actingAs(User::factory()->create(['role' => 'manager']))->get(route('trips.index', ['view' => 'assign']))->assertInertia(fn (Assert $page) => $page->where('trips.data.0.id', $lead->id));
});

it('rejects missing incorrect and disabled keys even for a logged in administrator', function () {
    $this->actingAs(User::factory()->create(['role' => 'gm']))->postJson(route('api.v1.leads.store'), leadApiPayload())->assertUnauthorized();
    configureLeadApiKey();
    $this->withHeader('X-App-Key', 'wrong')->postJson(route('api.v1.leads.store'), leadApiPayload())->assertUnauthorized();
    expect(Trip::count())->toBe(0);
});

it('creates a new lead for every valid submission even with an old idempotency header', function () {
    $this->withHeaders(['X-App-Key' => configureLeadApiKey(), 'Idempotency-Key' => 'old-client-header']);
    $first = $this->postJson(route('api.v1.leads.store'), leadApiPayload())->assertCreated();
    $second = $this->postJson(route('api.v1.leads.store'), leadApiPayload())->assertCreated()->assertJsonMissingPath('replayed');
    expect($second->json('data.id'))->not->toBe($first->json('data.id'));
    $this->postJson(route('api.v1.leads.store'), leadApiPayload(['value' => 500]))->assertCreated();
    expect(Trip::count())->toBe(3);
});

it('validates supplied dates totals and workflow fields', function () {
    $this->withHeader('X-App-Key', configureLeadApiKey());
    $this->postJson(route('api.v1.leads.store'), ['email' => 'invalid', 'from_date' => 'invalid'])->assertUnprocessable()->assertJsonValidationErrors(['email', 'from_date']);
    $this->postJson(route('api.v1.leads.store'), leadApiPayload(['duration' => 8, 'value' => '25.009', 'adults' => -1, 'children' => -1, 'owner_id' => 1, 'stage' => 'completed']))->assertUnprocessable()->assertJsonValidationErrors(['duration', 'value', 'adults', 'children', 'owner_id', 'stage']);
    $this->postJson(route('api.v1.leads.store'), leadApiPayload(['to_date' => '2026-10-01', 'language' => 'Invalid', 'created_at' => '2099-01-01 00:00:00']))->assertUnprocessable()->assertJsonValidationErrors(['to_date', 'language', 'created_at']);
    expect(Trip::count())->toBe(0);
});

it('accepts an empty JSON object and keeps the lead in the assignment queue', function () {
    $this->call('POST', route('api.v1.leads.store'), [], [], [], [
        'HTTP_X_APP_KEY' => configureLeadApiKey(), 'CONTENT_TYPE' => 'application/json',
    ], '{}')->assertCreated()
        ->assertJsonPath('data.assignment_status', 'waiting_for_assignment')
        ->assertJsonPath('data.duration', null)->assertJsonPath('data.nights', null);

    $lead = Trip::sole();
    expect($lead->name)->toBe('Unnamed lead')->and($lead->arrival)->toBeNull()->and($lead->departure)->toBeNull();
    $manager = User::factory()->create(['role' => 'manager']);
    $this->actingAs($manager)->get(route('trips.index', ['view' => 'assign']))
        ->assertInertia(fn (Assert $page) => $page->where('trips.data.0.id', $lead->id));
    $this->get(route('trips.show', $lead))
        ->assertInertia(fn (Assert $page) => $page->where('trip.trip_ended', false));
});

it('stores supplied dates independently and uses a duration without both dates', function () {
    $this->withHeader('X-App-Key', configureLeadApiKey());

    $this->postJson(route('api.v1.leads.store'), ['to_date' => '2027-02-05', 'duration' => 5, 'email' => null, 'adults' => null])
        ->assertCreated()->assertJsonPath('data.duration', 5)->assertJsonPath('data.nights', 4);
    $lead = Trip::sole();
    expect($lead->arrival)->toBeNull()->and($lead->departure)->toBe('2027-02-05')->and($lead->requested_duration)->toBe(5);

    $this->postJson(route('api.v1.leads.store'), ['from_date' => '2027-02-01'])
        ->assertCreated()->assertJsonPath('data.duration', null);
    expect(Trip::latest('id')->first()->arrival)->toBe('2027-02-01');
});

it('accepts a duration below two days when trip dates are incomplete', function (int $duration) {
    $this->withHeader('X-App-Key', configureLeadApiKey())
        ->postJson(route('api.v1.leads.store'), ['duration' => $duration])
        ->assertCreated()
        ->assertJsonPath('data.duration', $duration)
        ->assertJsonPath('data.nights', 0);

    expect(Trip::sole()->requested_duration)->toBe($duration);
})->with([0, 1]);

it('preserves an explicitly submitted adult count of zero', function () {
    $this->withHeader('X-App-Key', configureLeadApiKey())
        ->postJson(route('api.v1.leads.store'), ['adults' => 0, 'children' => 2])
        ->assertCreated();

    $lead = Trip::sole();
    expect($lead->adults)->toBe(0)->and($lead->children)->toBe(2);
});

it('handles optional fields and computes the duration when omitted', function () {
    $body = array_diff_key(leadApiPayload(), array_flip(['duration', 'children', 'budget', 'value', 'campaign_source', 'created_at', 'comments']));
    $this->withHeader('X-App-Key', configureLeadApiKey())->postJson(route('api.v1.leads.store'), $body)->assertCreated()->assertJsonPath('data.duration', 7);
    $lead = Trip::sole();
    expect($lead->source)->toBe('Organic Leads')->and($lead->price_cents)->toBe(0)->and($lead->children)->toBe(0);
});

it('rejects malformed JSON and unsupported content types with JSON errors', function () {
    $key = configureLeadApiKey();
    $this->call('POST', route('api.v1.leads.store'), [], [], [], ['HTTP_X_APP_KEY' => $key, 'CONTENT_TYPE' => 'application/json'], '{bad')->assertStatus(400)->assertJsonPath('message', 'Malformed JSON body.');
    $this->withHeader('X-App-Key', $key)->post(route('api.v1.leads.store'), leadApiPayload())->assertStatus(415);
});

it('generates reveals rotates and revokes the key without exposing it in page props', function () {
    $admin = User::factory()->create(['role' => 'gm']);
    $this->actingAs($admin);
    $generated = $this->postJson(route('system-settings.lead-api-key'), ['action' => 'generate', 'version' => 0])->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    $firstKey = $generated->json('key');
    expect(strlen($firstKey))->toBe(71)->and(DB::table('system_settings')->value('lead_api_key'))->not->toBe($firstKey)->and(SystemSetting::current()->toArray())->not->toHaveKey('lead_api_key');
    $this->get(route('system-settings.index'))->assertInertia(fn (Assert $page) => $page->where('leadApi.enabled', true)->missing('leadApi.key')->missing('system.lead_api_key'));
    $this->postJson(route('system-settings.lead-api-key'), ['action' => 'reveal', 'version' => 1])->assertOk()->assertJsonPath('key', $firstKey);
    $this->postJson(route('system-settings.lead-api-key'), ['action' => 'generate', 'version' => 0])->assertUnprocessable()->assertJsonValidationErrors('version');
    $second = $this->postJson(route('system-settings.lead-api-key'), ['action' => 'generate', 'version' => 1])->assertOk()->json('key');
    expect($second)->not->toBe($firstKey);
    $this->postJson(route('system-settings.lead-api-key'), ['action' => 'reveal', 'version' => 2])->assertOk()->assertJsonPath('key', $second);
    expect(hash_equals(SystemSetting::current()->lead_api_key_hash, hash('sha256', $second)))->toBeTrue();
    $this->withHeader('X-App-Key', $firstKey)->postJson(route('api.v1.leads.store'), leadApiPayload())->assertUnauthorized();
    $this->withHeader('X-App-Key', $second)->postJson(route('api.v1.leads.store'), leadApiPayload())->assertCreated();
    $this->postJson(route('system-settings.lead-api-key'), ['action' => 'revoke', 'version' => 2])->assertOk()->assertJsonPath('key', null);
    $this->postJson(route('api.v1.leads.store'), leadApiPayload())->assertUnauthorized();
});

it('never reveals or rotates keys for CEO or staff without settings permission', function (string $role) {
    configureLeadApiKey();
    $this->actingAs(User::factory()->create(['role' => $role]));
    foreach (['reveal', 'generate', 'revoke'] as $action) {
        $this->postJson(route('system-settings.lead-api-key'), ['action' => $action, 'version' => 0])->assertForbidden();
    }
})->with(['ceo', 'rep', 'manager', 'b2b']);

it('limits unauthenticated API attempts without requiring a session', function () {
    for ($i = 0; $i < 60; $i++) {
        $this->postJson(route('api.v1.leads.store'), [])->assertUnauthorized();
    }
    $this->postJson(route('api.v1.leads.store'), [])->assertStatus(429)->assertHeader('Retry-After');
});
