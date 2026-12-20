<?php

namespace App\Http\Controllers;

use App\Actions\AccessMatrix;
use App\Models\AccessRole;
use App\Models\User;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UserAccessController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('users.view');

        $roles = AccessRole::orderBy('name')->get();
        $assignable = $roles->filter(fn (AccessRole $role): bool => AccessMatrix::canManage($request->user(), $role));

        return Inertia::render('Users', [
            'users' => User::orderBy('name')->get(['id', 'name', 'email', 'role', 'team', 'active']),
            'roles' => $roles->pluck('name', 'key'),
            'assignableRoles' => $assignable->pluck('name', 'key'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('users.create');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'lowercase', 'max:255', 'unique:users'],
            'password' => ['required', 'string', 'min:12', 'max:255'],
            'role' => ['required', Rule::in(array_keys(AccessRole::labels()))],
            'team' => ['nullable', 'string', 'max:255'],
        ]);
        $user = new User;
        DB::transaction(function () use ($request, $user, $data): void {
            $role = AccessRole::where('key', $data['role'])->lockForUpdate()->firstOrFail();
            abort_unless(AccessMatrix::canManage($request->user(), $role), 403);
            $user->forceFill([...$data, 'active' => true, 'email_verified_at' => now()])->save();
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Account saved successfully.']);

        return back();
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('users.update');
        abort_if($request->user()->is($user), 403, 'You cannot change your own access.');
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower($request->input('email'))]);
        }

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique(User::class)->ignore($user)],
            'password' => [
                'bail', 'nullable', 'string', 'min:12', 'max:255', 'confirmed', Password::defaults(),
                function (string $attribute, string $value, Closure $fail): void {
                    if (str_contains($value, "\0") || (config('hashing.driver') === 'bcrypt' && strlen($value) > 72)) {
                        $fail('The password contains an unsupported character or exceeds the password length limit.');
                    }
                },
            ],
            'role' => ['required', Rule::in(array_keys(AccessRole::labels()))],
            'active' => ['required', 'boolean'],
            'team' => ['nullable', 'string', 'max:255'],
        ]);
        DB::transaction(function () use ($request, $user, $data): void {
            $roles = AccessRole::orderBy('id')->lockForUpdate()->get();
            $target = $roles->firstWhere('key', $data['role']);
            abort_unless($target, 422);
            $user = User::lockForUpdate()->findOrFail($user->id);
            $current = $roles->firstWhere('key', $user->role);
            abort_unless($current && AccessMatrix::canManage($request->user(), $current) && AccessMatrix::canManage($request->user(), $target), 403);
            $adminKeys = $roles->filter(fn (AccessRole $role): bool => ! array_diff(AccessMatrix::ADMINISTRATION, AccessMatrix::grants($role)))->pluck('key');
            if ($user->active && $adminKeys->contains($user->role) && (! $data['active'] || ! $adminKeys->contains($data['role'])) && ! User::where('active', true)->whereIn('role', $adminKeys)->where('id', '!=', $user->id)->exists()) {
                throw ValidationException::withMessages(['role' => 'At least one active administrator must remain.']);
            }
            $password = $data['password'] ?? null;
            unset($data['password']);
            $user->forceFill($data);
            if ($user->isDirty('email')) {
                $user->email_verified_at = null;
            }
            if ($password !== null) {
                $user->password = Hash::make($password);
                $user->remember_token = null;
            }
            $user->save();
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Account saved successfully.']);

        return back();
    }
}
