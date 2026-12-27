<?php

use App\Actions\NotificationAccess;
use App\Models\AccessRole;
use App\Models\PartnerBooking;
use App\Models\SystemSetting;
use App\Models\Trip;
use App\Models\User;
use App\Notifications\WorkflowNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

function inboxTitles(User $user): array
{
    return app(NotificationAccess::class)->visible($user)->get()->map(fn ($notification) => $notification->data['title'])->all();
}

it('delivers new leads and assignments to authorized owners and managers without leaking to other sales reps', function () {
    $manager = User::factory()->create(['role' => 'manager']);
    $owner = User::factory()->create(['role' => 'rep']);
    $other = User::factory()->create(['role' => 'rep']);
    $partner = User::factory()->create(['role' => 'b2b']);
    $trip = Trip::factory()->create(['owner_id' => null, 'stage' => 'new']);
    expect(inboxTitles($manager))->toContain('New lead received');
    expect(inboxTitles($owner))->toBeEmpty();
    $this->actingAs($manager)->post(route('trips.update', $trip), ['action' => 'assign', 'owner_id' => $owner->id])->assertRedirect()->assertSessionHasNoErrors();
    expect(inboxTitles($owner))->toContain('Lead assignment changed');
    expect(inboxTitles($other))->toBeEmpty();
    expect(inboxTitles($partner))->toBeEmpty();
    expect(inboxTitles($manager))->not->toContain('Lead assignment changed');
    $this->actingAs($owner)->getJson(route('notifications.feed'))->assertOk()->assertJsonPath('unread', 1)->assertJsonPath('items.data.0.title', 'Lead assignment changed');
});

it('rechecks record ownership on listing opening and marking old notifications', function () {
    $manager = User::factory()->create(['role' => 'manager']);
    $owner = User::factory()->create(['role' => 'rep']);
    $replacement = User::factory()->create(['role' => 'rep']);
    $trip = Trip::factory()->create(['owner_id' => $owner->id, 'stage' => 'new']);
    $id = $owner->notifications()->firstOrFail()->id;
    $this->actingAs($manager)->post(route('trips.update', $trip), ['action' => 'assign', 'owner_id' => $replacement->id])->assertSessionHasNoErrors();
    $this->actingAs($owner)->getJson(route('notifications.feed'))->assertOk()->assertJsonPath('total', 0)->assertJsonPath('unread', 0);
    $this->get(route('notifications.open', $id))->assertNotFound();
    $this->postJson(route('notifications.update', $id), ['read' => true])->assertNotFound();
    expect(inboxTitles($replacement))->toContain('Lead assignment changed');
});

it('routes approval requests and payment verification through the real trip workflow', function () {
    $manager = User::factory()->create(['role' => 'manager']);
    $owner = User::factory()->create(['role' => 'rep']);
    $accountant = User::factory()->create(['role' => 'accounting']);
    $trip = Trip::factory()->create(['owner_id' => $owner->id, 'stage' => 'quotation', 'nationality' => 'Egyptian', 'price_cents' => 100000, 'program' => [['kind' => 'activity', 'name' => 'Tour']]]);
    $this->actingAs($owner)->post(route('trips.update', $trip), ['action' => 'submit'])->assertSessionHasNoErrors();
    expect(inboxTitles($manager))->toContain('Quotation awaiting approval');
    expect(inboxTitles($accountant))->not->toContain('Quotation awaiting approval');
    $this->actingAs($manager)->post(route('trips.update', $trip), ['action' => 'approve'])->assertSessionHasNoErrors();
    expect(inboxTitles($owner))->toContain('Quotation approved');
    $this->actingAs($owner)->post(route('trips.update', $trip), ['action' => 'accept'])->assertSessionHasNoErrors();
    expect(inboxTitles($accountant))->toContain('Client accepted · payment plan ready');
});

it('keeps B2B notifications isolated to the partner and assigned sales while reservation and accounting receive their stages', function () {
    $partner = User::factory()->create(['role' => 'b2b']);
    $otherPartner = User::factory()->create(['role' => 'b2b']);
    $sales = User::factory()->create(['role' => 'b2bsales']);
    $otherSales = User::factory()->create(['role' => 'b2bsales']);
    $reservation = User::factory()->create(['role' => 'reservation']);
    $accountant = User::factory()->create(['role' => 'accounting']);
    $booking = PartnerBooking::factory()->create(['user_id' => $partner->id, 'owner_id' => $sales->id, 'status' => 'Pending']);
    expect(inboxTitles($sales))->toContain('New B2B booking');
    expect(inboxTitles($otherSales))->not->toContain('New B2B booking');
    expect(inboxTitles($otherPartner))->toBeEmpty();
    $booking->forceFill(['status' => 'Reservation'])->save();
    expect(inboxTitles($reservation))->toContain('B2B reservation check required');
    $booking->forceFill(['status' => 'Approved'])->save();
    expect(inboxTitles($accountant))->toContain('B2B booking confirmed · invoice ready');
    $this->actingAs($partner)->getJson(route('notifications.feed'))->assertOk();
    $id = $partner->notifications()->first()->id;
    $this->get(route('notifications.open', $id))->assertRedirect(route('b2b.index', ['view' => 'bookings', 'booking' => $booking->id], false));
});

it('supports read unread and read all only on the current users authorized notifications', function () {
    $owner = User::factory()->create(['role' => 'rep']);
    $other = User::factory()->create(['role' => 'rep']);
    Trip::factory()->create(['owner_id' => $owner->id]);
    Trip::factory()->create(['owner_id' => $other->id]);
    $id = $owner->notifications()->first()->id;
    $otherId = $other->notifications()->first()->id;
    $this->actingAs($owner)->postJson(route('notifications.update', $otherId), ['read' => true])->assertNotFound();
    $this->postJson(route('notifications.update', $id), ['read' => true])->assertOk();
    $this->getJson(route('notifications.feed', ['status' => 'unread']))->assertJsonPath('unread', 0)->assertJsonPath('items.total', 0);
    $this->postJson(route('notifications.update', $id), ['read' => false])->assertOk();
    $this->postJson(route('notifications.read-all'))->assertOk();
    expect($other->notifications()->first()->read_at)->toBeNull();
    expect($owner->notifications()->first()->read_at)->not->toBeNull();
});

it('removes notifications from the feed when dynamic permissions are revoked', function () {
    $role = AccessRole::factory()->create(['profile' => 'gm', 'permissions' => ['manageSettings']]);
    $admin = User::factory()->create(['role' => $role->key]);
    SystemSetting::current()->forceFill(['values' => [...SystemSetting::defaults(), 'app_title' => 'Changed title']])->save();
    $id = $admin->notifications()->firstOrFail()->id;
    $role->forceFill(['permissions' => []])->save();
    $this->actingAs($admin->fresh())->getJson(route('notifications.feed'))->assertJsonPath('total', 0);
    $this->get(route('notifications.open', $id))->assertNotFound();
});

it('allows CEO personal read state without permitting business writes', function () {
    $ceo = User::factory()->create(['role' => 'ceo']);
    $trip = Trip::factory()->create();
    $id = $ceo->notifications()->where('data->resource', 'trip')->firstOrFail()->id;
    $this->actingAs($ceo)->postJson(route('notifications.update', $id), ['read' => true])->assertOk();
    $this->postJson(route('notifications.read-all'))->assertOk();
    $this->post(route('trips.update', $trip), ['action' => 'approve'])->assertForbidden();
    $this->get(route('notifications.index'))->assertOk();
});

it('rolls back notifications with failed business transactions and ignores unchanged saves', function () {
    $manager = User::factory()->create(['role' => 'manager']);
    $trip = Trip::factory()->create(['stage' => 'quotation']);
    $count = $manager->notifications()->count();
    $trip->save();
    expect($manager->notifications()->count())->toBe($count);
    DB::beginTransaction();
    $trip->forceFill(['stage' => 'pending_approval'])->save();
    expect(inboxTitles($manager))->toContain('Quotation awaiting approval');
    DB::rollBack();
    expect($manager->notifications()->count())->toBe($count);
});

it('never stores credentials or financial notes inside notification payloads', function () {
    $admin = User::factory()->create(['role' => 'gm']);
    SystemSetting::current()->forceFill(['mail_settings' => ['password' => 'never-expose-this-password', 'enabled' => false]])->save();
    $data = $admin->notifications()->where('data->resource', 'settings')->firstOrFail()->data;
    expect(json_encode($data))->not->toContain('never-expose-this-password');
    expect($data['title'])->toBe('Mail server settings updated');
});

it('uses database notifications exclusively without an external channel or queue', function () {
    Notification::fake();
    $manager = User::factory()->create(['role' => 'manager']);
    Trip::factory()->create(['owner_id' => null]);
    Notification::assertSentTo($manager, WorkflowNotification::class, fn (WorkflowNotification $notification, array $channels) => $channels === ['database']);
});

it('requires login and validates feed filters and read state', function () {
    $this->getJson(route('notifications.feed'))->assertUnauthorized();
    $this->postJson(route('notifications.read-all'))->assertUnauthorized();
    $user = User::factory()->create(['role' => 'rep']);
    Trip::factory()->create(['owner_id' => $user->id]);
    $id = $user->notifications()->first()->id;
    $this->actingAs($user)->getJson(route('notifications.feed', ['category' => 'private', 'per_page' => 999, 'status' => 'bad']))->assertUnprocessable()->assertJsonValidationErrors(['category', 'per_page', 'status']);
    $this->postJson(route('notifications.update', $id), [])->assertUnprocessable()->assertJsonValidationErrors('read');
    $this->getJson(route('notifications.feed', ['category' => 'finance']))->assertJsonPath('items.total', 0);
    $this->getJson(route('notifications.feed'))->assertHeader('Cache-Control', 'no-store, private');
});
