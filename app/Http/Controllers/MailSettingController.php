<?php

namespace App\Http\Controllers;

use App\Mail\MailServerTest;
use App\Models\SystemSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class MailSettingController extends Controller
{
    public function update(Request $request): JsonResponse
    {
        Gate::authorize('system.mail.update');
        $data = $request->validate([
            'enabled' => 'required|boolean',
            'host' => ['nullable', 'required_if:enabled,true', 'string', 'max:253', 'regex:/\A[a-zA-Z0-9.-]+\z/'],
            'port' => 'required|integer|between:1,65535',
            'encryption' => ['required', Rule::in(['tls', 'ssl', 'none'])],
            'username' => 'nullable|string|max:255',
            'password' => 'nullable|string|max:1024',
            'clear_password' => 'required|boolean',
            'from_address' => 'nullable|required_if:enabled,true|email:rfc|max:255',
            'from_name' => ['nullable', 'required_if:enabled,true', 'string', 'max:150', 'not_regex:/[\r\n]/'],
            'version' => 'required|integer|min:0',
        ]);
        $settings = DB::transaction(function () use ($data, $request): SystemSetting {
            $settings = SystemSetting::lockForUpdate()->findOrFail(1);
            $this->checkVersion($settings, $data['version']);
            $password = $data['clear_password'] ? null : ($data['password'] ?? $settings->mail_settings['password'] ?? null);
            $settings->forceFill([
                'mail_settings' => [...array_intersect_key($data, SystemSetting::mailDefaults()), 'password' => $password],
                'mail_settings_version' => $settings->mail_settings_version + 1,
                'updated_by' => $request->user()->id,
            ])->save();

            return $settings;
        });

        return response()->json(['settings' => $settings->publicMailSettings(), 'message' => 'Mail server settings saved.'])->header('Cache-Control', 'no-store, private');
    }

    public function test(Request $request): JsonResponse
    {
        Gate::authorize('system.mail.test');
        $data = $request->validate(['recipient' => 'required|email:rfc|max:255', 'version' => 'required|integer|min:0']);
        $settings = SystemSetting::current();
        $this->checkVersion($settings, $data['version']);
        if (! ($settings->mail_settings['enabled'] ?? false)) {
            throw ValidationException::withMessages(['recipient' => 'Enable and save the mail server before sending a test.']);
        }
        try {
            Mail::mailer('system')->to($data['recipient'])->send(new MailServerTest);
        } catch (TransportExceptionInterface $exception) {
            throw ValidationException::withMessages(['recipient' => 'The mail server could not accept the message. Check the host, port, encryption, credentials and sender address, then try again.']);
        }

        return response()->json(['message' => 'The mail server accepted the test message. Check the inbox and spam folder; acceptance does not guarantee delivery.'])->header('Cache-Control', 'no-store, private');
    }

    private function checkVersion(SystemSetting $settings, int $version): void
    {
        if ($settings->mail_settings_version !== $version) {
            throw ValidationException::withMessages(['version' => 'Mail settings changed in another session. Reload the page before continuing.']);
        }
    }
}
