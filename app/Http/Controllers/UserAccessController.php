<?php

namespace App\Http\Controllers;

use App\Actions\AccessMatrix;
use App\Models\AccessRole;
use App\Models\User;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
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

        $actor = $request->user();
        $roles = AccessRole::orderBy('name')->get();
        $manageable = $roles->filter(fn (AccessRole $role): bool => AccessMatrix::canManage($actor, $role))->keyBy('key');
        $canDelete = $actor->can('users.delete');

        return Inertia::render('Users', [
            'users' => User::orderBy('name')->get(['id', 'name', 'email', 'role', 'team', 'active'])
                ->map(fn (User $user): array => [
                    ...$user->toArray(),
                    'can_delete' => $canDelete && ! $actor->is($user) && $manageable->has($user->role),
                ]),
            'roles' => $roles->pluck('name', 'key'),
            'assignableRoles' => $manageable->where('profile', '!=', 'b2b')->pluck('name', 'key'),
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
            $this->ensureStaffRole($role);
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
            if ($target->key !== $current->key) {
                $this->ensureStaffRole($target);
            }
            $adminKeys = $this->administratorRoles($roles);
            if (! $data['active'] || ! $adminKeys->contains($data['role'])) {
                $this->ensureAnotherAdministrator($user, $adminKeys, 'role');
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

    public function destroy(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('users.delete');
        abort_if($request->user()->is($user), 403, 'You cannot delete your own account.');

        DB::transaction(function () use ($request, $user): void {
            $roles = AccessRole::orderBy('id')->lockForUpdate()->get();
            $user = User::lockForUpdate()->findOrFail($user->id);
            $actor = User::find($request->user()->id);
            $role = $roles->firstWhere('key', $user->role);
            abort_unless($actor?->active && $actor->can('users.delete') && $role && AccessMatrix::canManage($actor, $role), 403);

            $this->ensureAnotherAdministrator($user, $this->administratorRoles($roles), 'user');
            $user->forceFill(['active' => false, 'remember_token' => null])->save();
            $user->delete();
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Account deleted successfully.']);

        return back();
    }

    private function ensureStaffRole(AccessRole $role): void
    {
        if ($role->profile === 'b2b') {
            throw ValidationException::withMessages(['role' => 'Manage partner accounts from the B2B Partners page.']);
        }
    }

    /** @param Collection<int, AccessRole> $roles
     * @return Collection<int, string>
     */
    private function administratorRoles(Collection $roles): Collection
    {
        return $roles->filter(fn (AccessRole $role): bool => ! array_diff(AccessMatrix::ADMINISTRATION, AccessMatrix::grants($role)))->pluck('key');
    }

    /** @param Collection<int, string> $adminKeys */
    private function ensureAnotherAdministrator(User $user, Collection $adminKeys, string $errorField): void
    {
        if ($user->active && $adminKeys->contains($user->role) && ! User::where('active', true)->whereIn('role', $adminKeys)->where('id', '!=', $user->id)->exists()) {
            throw ValidationException::withMessages([$errorField => 'At least one active administrator must remain.']);
        }
    }
}
