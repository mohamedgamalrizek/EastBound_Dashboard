<?php

namespace App\Http\Controllers;

use App\Models\SystemSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SystemSettingController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('system.view');
        $settings = SystemSetting::current();

        return Inertia::render('SystemSettings', ['mailSettings' => $request->user()->can('system.mail.view') ? $settings->publicMailSettings() : null, 'leadApi' => $request->user()->can('system.integrations.view') ? ['enabled' => (bool) $settings->lead_api_key_hash, 'version' => $settings->lead_api_key_version, 'rotated_at' => $settings->lead_api_rotated_at?->toIso8601String(), 'endpoint' => route('api.v1.leads.store', [], false)] : null, 'settings' => [...$settings->resolved(), 'version' => $settings->version, 'updated_at' => $settings->updated_at?->toIso8601String()], 'canEdit' => $request->user()->can('system.update')]);
    }

    public function update(Request $request): RedirectResponse
    {
        Gate::authorize('system.update');
        $data = $request->validate([
            'system_name' => 'required|string|max:40', 'app_title' => 'required|string|max:100', 'tagline' => 'nullable|string|max:100',
            'company_name' => 'required|string|max:150', 'company_email' => 'nullable|email|max:150', 'company_phone' => 'nullable|string|max:50',
            'company_website' => 'nullable|url:http,https|max:255', 'company_address' => 'nullable|string|max:1000', 'tax_number' => 'nullable|string|max:100',
            'document_footer' => 'nullable|string|max:2000', 'login_heading' => 'required|string|max:150', 'login_description' => 'nullable|string|max:250',
            'login_help' => 'nullable|string|max:250', 'support_email' => 'nullable|email|max:150', 'announcement' => 'nullable|string|max:500',
            'booking_notice_days' => 'required|integer|min:0|max:365', 'sla_minutes' => 'required|integer|min:1|max:1440',
            'version' => 'required|integer|min:1', 'remove_logo' => 'required|boolean', 'remove_favicon' => 'required|boolean',
            'logo' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:2048|dimensions:min_width=32,min_height=32,max_width=4096,max_height=4096',
            'favicon' => 'nullable|image|mimes:png|max:512|dimensions:min_width=32,min_height=32,max_width=512,max_height=512,ratio=1',
        ]);
        $newPaths = [];
        $oldPaths = [];
        try {
            DB::transaction(function () use ($request, $data, &$newPaths, &$oldPaths): void {
                $settings = SystemSetting::lockForUpdate()->findOrFail(1);
                if ($settings->version !== $data['version']) {
                    throw ValidationException::withMessages(['version' => 'Settings were changed by another administrator. Reload this page before saving.']);
                }
                foreach (['logo', 'favicon'] as $asset) {
                    if ($request->hasFile($asset) || $data['remove_'.$asset]) {
                        $oldPaths[] = $settings->{$asset.'_path'};
                        $path = $request->hasFile($asset) ? $request->file($asset)->store('system-branding', 'local') : null;
                        if ($path === false) {
                            throw ValidationException::withMessages([$asset => 'The image could not be stored. Try again.']);
                        }
                        if ($path) {
                            $newPaths[] = $path;
                        }
                        $settings->{$asset.'_path'} = $path;
                    }
                }
                $values = array_intersect_key($data, SystemSetting::defaults());
                $settings->forceFill(['values' => $values, 'version' => $settings->version + 1, 'updated_by' => $request->user()->id])->save();
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($newPaths);
            throw $exception;
        }
        Storage::disk('local')->delete(array_values(array_filter($oldPaths)));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'System settings saved successfully.']);

        return back();
    }

    public function leadApiKey(Request $request): JsonResponse
    {
        $ability = match ($request->input('action')) {
            'generate' => 'system.integrations.rotate',
            'revoke' => 'system.integrations.revoke',
            default => 'system.integrations.reveal',
        };
        Gate::authorize($ability);
        $data = $request->validate(['action' => ['required', Rule::in(['generate', 'reveal', 'revoke'])], 'version' => 'required|integer|min:0']);
        $result = DB::transaction(function () use ($data, $request): array {
            $settings = SystemSetting::lockForUpdate()->findOrFail(1);
            if ($data['version'] !== $settings->lead_api_key_version) {
                throw ValidationException::withMessages(['version' => 'The integration key changed. Reload the page before continuing.']);
            }
            if ($data['action'] === 'generate') {
                $key = 'flowtt_'.bin2hex(random_bytes(32));
                $settings->lead_api_key = $key;
                $settings->lead_api_key_hash = hash('sha256', $key);
            } elseif ($data['action'] === 'revoke') {
                $settings->lead_api_key = null;
                $settings->lead_api_key_hash = null;
            }
            if ($data['action'] !== 'reveal') {
                $settings->lead_api_key_version++;
                $settings->lead_api_rotated_at = now();
                $settings->updated_by = $request->user()->id;
                $settings->save();
            }

            return ['key' => $settings->lead_api_key, 'enabled' => (bool) $settings->lead_api_key_hash, 'version' => $settings->lead_api_key_version, 'rotated_at' => $settings->lead_api_rotated_at?->toIso8601String()];
        });

        return response()->json($result)->header('Cache-Control', 'no-store, private');
    }

    public function asset(string $asset): BinaryFileResponse
    {
        abort_unless(in_array($asset, ['logo', 'favicon'], true), 404);
        $path = SystemSetting::current()->{$asset.'_path'};
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), ['Cache-Control' => 'no-cache', 'X-Content-Type-Options' => 'nosniff']);
    }
}
