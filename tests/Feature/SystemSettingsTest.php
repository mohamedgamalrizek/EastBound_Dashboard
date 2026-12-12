<?php

use App\Models\AccessRole;
use App\Models\SystemSetting;
use App\Models\TravelPackage;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

function settingsPayload(array $changes = []): array
{
    return [...SystemSetting::defaults(), 'version' => SystemSetting::current()->version, 'remove_logo' => false, 'remove_favicon' => false, ...$changes];
}

it('saves branding and publishes only public login fields', function () {
    $this->actingAs(User::factory()->create(['role' => 'gm']))->post(route('system-settings.update'), settingsPayload(['system_name' => 'Atlas', 'app_title' => 'Atlas Workspace', 'company_address' => 'Private office', 'announcement' => 'Staff announcement']))->assertSessionHasNoErrors()->assertRedirect();
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('system.system_name', 'Atlas')->where('system.announcement', 'Staff announcement'));
    $this->post(route('logout'));
    $this->get(route('login'))->assertInertia(fn (Assert $page) => $page->where('system.app_title', 'Atlas Workspace')->missing('system.company_address')->missing('system.announcement'));
});

it('allows CEO viewing and enforces the dedicated settings permission', function () {
    $this->actingAs(User::factory()->create(['role' => 'ceo']))->get(route('system-settings.index'))->assertOk();
    $this->post(route('system-settings.update'), settingsPayload())->assertForbidden();
    $this->actingAs(User::factory()->create(['role' => 'manager']))->get(route('system-settings.index'))->assertForbidden();
    $role = AccessRole::factory()->create(['profile' => 'gm', 'permissions' => ['manageSettings']]);
    $this->actingAs(User::factory()->create(['role' => $role->key]))->post(route('system-settings.update'), settingsPayload(['system_name' => 'Custom admin']))->assertSessionHasNoErrors();
});

it('validates inputs and rejects stale settings without overwriting data', function () {
    $this->actingAs(User::factory()->create(['role' => 'gm']));
    $old = settingsPayload();
    $this->post(route('system-settings.update'), settingsPayload(['system_name' => '', 'company_website' => 'javascript:alert(1)', 'booking_notice_days' => -1, 'sla_minutes' => 0]))->assertSessionHasErrors(['system_name', 'company_website', 'booking_notice_days', 'sla_minutes']);
    $this->post(route('system-settings.update'), settingsPayload(['system_name' => 'Saved name']))->assertSessionHasNoErrors();
    $this->post(route('system-settings.update'), $old)->assertSessionHasErrors('version');
    expect(SystemSetting::current()->resolved()['system_name'])->toBe('Saved name');
});

it('uploads serves replaces and removes validated branding images', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->create(['role' => 'gm']));
    $this->post(route('system-settings.update'), settingsPayload(['logo' => UploadedFile::fake()->image('logo.png', 400, 200), 'favicon' => UploadedFile::fake()->image('favicon.png', 64, 64)]))->assertSessionHasNoErrors();
    $old = SystemSetting::current()->logo_path;
    Storage::disk('local')->assertExists($old);
    $this->get(route('system-settings.asset', 'logo'))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->post(route('system-settings.update'), settingsPayload(['logo' => UploadedFile::fake()->image('new.png', 300, 100)]))->assertSessionHasNoErrors();
    Storage::disk('local')->assertMissing($old);
    $this->post(route('system-settings.update'), settingsPayload(['favicon' => UploadedFile::fake()->image('wide.png', 100, 50)]))->assertSessionHasErrors('favicon');
    $this->post(route('system-settings.update'), settingsPayload(['logo' => UploadedFile::fake()->createWithContent('bad.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')]))->assertSessionHasErrors('logo');
    $this->post(route('system-settings.update'), settingsPayload(['remove_logo' => true]))->assertSessionHasNoErrors();
    $this->get(route('system-settings.asset', 'logo'))->assertNotFound();
    $this->get(route('system-settings.asset', 'password'))->assertNotFound();
});

it('applies the configured minimum booking notice on the server', function () {
    $this->actingAs(User::factory()->create(['role' => 'gm']))->post(route('system-settings.update'), settingsPayload(['booking_notice_days' => 20]))->assertSessionHasNoErrors();
    $package = TravelPackage::factory()->create();
    $this->actingAs(User::factory()->create(['role' => 'b2b']))->post(route('b2b.book', $package), ['check_in' => today()->addDays(10)->toDateString(), 'adults' => 2, 'children' => 0, 'nationality' => 'Italian'])->assertSessionHasErrors('check_in');
});
