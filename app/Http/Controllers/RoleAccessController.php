<?php

namespace App\Http\Controllers;

use App\Models\AccessRole;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RoleAccessController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('manageUsers');

        return Inertia::render('Roles', ['roles' => AccessRole::withCount('users')->orderByDesc('system')->orderBy('name')->get(), 'profiles' => config('flow.roles'), 'templates' => config('flow.permissions')]);
    }

    private function validated(Request $request, ?AccessRole $role = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('access_roles')->ignore($role)],
            'description' => 'nullable|string|max:1000',
            'profile' => ['required', Rule::in(array_keys(config('flow.roles')))],
            'read_only' => 'required|boolean',
            'permissions' => 'present|array',
            'permissions.*' => ['required', 'string', 'distinct', Rule::in(array_unique(array_merge(...array_values(config('flow.permissions')))))],
            'version' => 'sometimes|required|integer|min:1',
        ]);
        if ($role && $role->profile !== $data['profile']) {
            throw ValidationException::withMessages(['profile' => 'Create a new role to change its workspace and data scope.']);
        }
        if ($role?->key === 'gm' && ($data['read_only'] || ! in_array('manageUsers', $data['permissions'], true))) {
            throw ValidationException::withMessages(['permissions' => 'The General Manager role must retain account administration access.']);
        }
        if ($data['profile'] === 'ceo' && ! $data['read_only']) {
            throw ValidationException::withMessages(['read_only' => 'The CEO workspace is always view only.']);
        }
        $allowed = config('flow.permissions.'.$data['profile'], []);
        if (array_diff($data['permissions'], $allowed)) {
            throw ValidationException::withMessages(['permissions' => 'Choose permissions supported by this workspace. Use the General Manager workspace for cross-department roles.']);
        }
        if ($data['read_only']) {
            $data['permissions'] = array_values(array_intersect($data['permissions'], ['seeCost', 'seePlan', 'seeAcc']));
        }

        return $data;
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('manageUsers');
        $data = $this->validated($request);
        unset($data['version']);
        $role = new AccessRole;
        $role->forceFill([...$data, 'key' => 'custom_'.Str::uuid()])->save();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Role created. You can now assign it from Users.']);

        return back();
    }

    public function update(Request $request, AccessRole $role): RedirectResponse
    {
        Gate::authorize('manageUsers');
        $data = $this->validated($request, $role);
        DB::transaction(function () use ($role, $data, $request): void {
            $locked = AccessRole::lockForUpdate()->findOrFail($role->id);
            if (($data['version'] ?? null) !== $locked->version) {
                throw ValidationException::withMessages(['version' => 'This role changed since you opened it. Reload before saving.']);
            }
            if ($request->user()->role === $locked->key && ($data['read_only'] || ! in_array('manageUsers', $data['permissions'], true))) {
                throw ValidationException::withMessages(['permissions' => 'You cannot remove your own administration access.']);
            }
            $locked->forceFill([...$data, 'version' => $locked->version + 1])->save();
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Role updated. Access changes apply to every assigned user on their next request.']);

        return back();
    }

    public function destroy(AccessRole $role): RedirectResponse
    {
        Gate::authorize('manageUsers');
        DB::transaction(function () use ($role): void {
            $locked = AccessRole::lockForUpdate()->findOrFail($role->id);
            if ($locked->system || $locked->users()->exists()) {
                throw ValidationException::withMessages(['role' => 'Only unused custom roles can be deleted. Reassign their users first.']);
            }
            $locked->delete();
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Unused role deleted.']);

        return back();
    }
}
