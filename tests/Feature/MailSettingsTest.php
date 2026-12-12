<?php

use App\Mail\MailServerTest;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Transport\TransportInterface;

function mailSettingsPayload(array $changes = []): array
{
    return ['enabled' => true, 'host' => 'smtp.example.com', 'port' => 587, 'encryption' => 'tls', 'username' => 'smtp-user', 'password' => 'secret-test-password', 'clear_password' => false, 'from_address' => 'hello@example.com', 'from_name' => 'FLOW Travel', 'version' => SystemSetting::current()->mail_settings_version, ...$changes];
}

it('saves encrypted credentials without exposing passwords and preserves or clears them explicitly', function () {
    $this->actingAs(User::factory()->create(['role' => 'gm']));
    $response = $this->postJson(route('system-settings.mail.update'), mailSettingsPayload());
    $response->assertOk()->assertJsonPath('settings.has_password', true)->assertJsonMissingPath('settings.password');
    expect(SystemSetting::current()->getRawOriginal('mail_settings'))->not->toContain('secret-test-password');
    expect(SystemSetting::current()->toArray())->not->toHaveKey('mail_settings');
    $this->get(route('system-settings.index'))->assertInertia(fn (Assert $page) => $page->where('mailSettings.host', 'smtp.example.com')->missing('mailSettings.password')->missing('system.mail_settings'));
    $this->postJson(route('system-settings.mail.update'), mailSettingsPayload(['password' => '']))->assertOk();
    expect(SystemSetting::current()->mail_settings['password'])->toBe('secret-test-password');
    $this->postJson(route('system-settings.mail.update'), mailSettingsPayload(['password' => '', 'clear_password' => true]))->assertOk()->assertJsonPath('settings.has_password', false);
    expect(SystemSetting::current()->mail_settings['password'])->toBeNull();
});

it('requires authentication and settings permission for saving and sending tests', function () {
    $this->postJson(route('system-settings.mail.update'), mailSettingsPayload())->assertUnauthorized();
    $this->postJson(route('system-settings.mail.test'), ['recipient' => 'test@example.com', 'version' => 0])->assertUnauthorized();
    foreach (['rep', 'ceo'] as $role) {
        $this->actingAs(User::factory()->create(['role' => $role]));
        $this->postJson(route('system-settings.mail.update'), mailSettingsPayload())->assertForbidden();
        $this->postJson(route('system-settings.mail.test'), ['recipient' => 'test@example.com', 'version' => 0])->assertForbidden();
    }
});

it('rejects invalid configuration and stale saves without changing the saved server', function () {
    $this->actingAs(User::factory()->create(['role' => 'gm']));
    $this->postJson(route('system-settings.mail.update'), mailSettingsPayload(['host' => 'smtp://user:secret@host', 'port' => 0, 'encryption' => 'bad', 'from_address' => 'bad', 'from_name' => "Name\r\nBcc: bad"]))->assertUnprocessable()->assertJsonValidationErrors(['host', 'port', 'encryption', 'from_address', 'from_name']);
    $this->postJson(route('system-settings.mail.update'), mailSettingsPayload())->assertOk();
    $this->postJson(route('system-settings.mail.update'), mailSettingsPayload(['version' => 0, 'host' => 'stale.example.com']))->assertUnprocessable()->assertJsonValidationErrors('version');
    expect(SystemSetting::current()->mail_settings['host'])->toBe('smtp.example.com');
});

it('sends the test to the requested recipient only with enabled saved settings and the latest version', function () {
    Mail::fake();
    $this->actingAs(User::factory()->create(['role' => 'gm']));
    $this->postJson(route('system-settings.mail.test'), ['recipient' => 'test@example.com', 'version' => 0])->assertUnprocessable();
    $this->postJson(route('system-settings.mail.update'), mailSettingsPayload())->assertOk();
    $this->postJson(route('system-settings.mail.test'), ['recipient' => 'test@example.com', 'version' => 0])->assertUnprocessable()->assertJsonValidationErrors('version');
    $this->postJson(route('system-settings.mail.test'), ['recipient' => 'test@example.com', 'version' => 1])->assertOk();
    Mail::assertSent(MailServerTest::class, fn (MailServerTest $mail) => $mail->hasTo('test@example.com') && $mail->mailer === 'system');
    Mail::assertSentCount(1);
});

it('applies saved SMTP credentials and sender to ordinary system mail and reloads changes in a running process', function () {
    $this->actingAs(User::factory()->create(['role' => 'gm']));
    $manager = app('mail.manager');
    $transports = [];
    $configs = [];
    $manager->extend('smtp', function (array $config) use (&$transports, &$configs): ArrayTransport {
        $configs[] = $config;

        return $transports[] = new ArrayTransport;
    });
    $this->postJson(route('system-settings.mail.update'), mailSettingsPayload())->assertOk();
    Mail::to('client@example.com')->send(new MailServerTest);
    expect($configs[0])->toMatchArray(['host' => 'smtp.example.com', 'port' => 587, 'password' => 'secret-test-password', 'scheme' => 'smtp', 'require_tls' => true, 'auto_tls' => true]);
    $message = $transports[0]->messages()->first()->getOriginalMessage();
    expect($message->getFrom()[0]->getAddress())->toBe('hello@example.com');
    expect($message->getFrom()[0]->getName())->toBe('FLOW Travel');
    $this->postJson(route('system-settings.mail.update'), mailSettingsPayload(['host' => 'new.example.com', 'encryption' => 'ssl', 'port' => 465, 'password' => 'new-password']))->assertOk();
    Mail::to('client@example.com')->send(new MailServerTest);
    expect($configs[1])->toMatchArray(['host' => 'new.example.com', 'scheme' => 'smtps', 'port' => 465, 'password' => 'new-password']);
    $this->postJson(route('system-settings.mail.update'), mailSettingsPayload(['enabled' => false]))->assertOk();
    config(['mail.default' => 'array']);
    expect($manager->mailer()->getSymfonyTransport())->toBeInstanceOf(ArrayTransport::class);
});

it('returns a safe failure message without leaking SMTP secrets', function () {
    $this->actingAs(User::factory()->create(['role' => 'gm']));
    $this->postJson(route('system-settings.mail.update'), mailSettingsPayload())->assertOk();
    $transport = Mockery::mock(TransportInterface::class);
    $transport->shouldReceive('send')->once()->andThrow(new TransportException('server leaked secret-test-password'));
    app('mail.manager')->extend('smtp', fn (array $config): TransportInterface => $transport);
    $response = $this->postJson(route('system-settings.mail.test'), ['recipient' => 'test@example.com', 'version' => 1]);
    $response->assertUnprocessable()->assertJsonValidationErrors('recipient')->assertDontSee('secret-test-password');
});

it('validates recipients and limits test sends independently from settings saves', function () {
    Mail::fake();
    $this->actingAs(User::factory()->create(['role' => 'gm']));
    foreach (range(1, 3) as $attempt) {
        $this->postJson(route('system-settings.mail.test'), ['recipient' => 'not-an-email', 'version' => 0])->assertUnprocessable()->assertJsonValidationErrors('recipient');
    }
    $this->postJson(route('system-settings.mail.test'), ['recipient' => 'test@example.com', 'version' => 0])->assertTooManyRequests();
    $this->postJson(route('system-settings.mail.update'), mailSettingsPayload())->assertOk();
    Mail::assertNothingSent();
});

it('requires host and sender when enabling SMTP and allows disabling an unconfigured server', function () {
    $this->actingAs(User::factory()->create(['role' => 'gm']));
    $payload = mailSettingsPayload(['host' => '', 'from_address' => '', 'from_name' => '']);
    $this->postJson(route('system-settings.mail.update'), $payload)->assertUnprocessable()->assertJsonValidationErrors(['host', 'from_address', 'from_name']);
    $this->postJson(route('system-settings.mail.update'), [...$payload, 'enabled' => false])->assertOk()->assertJsonPath('settings.enabled', false);
});
