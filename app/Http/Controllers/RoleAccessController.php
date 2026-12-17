<?php

namespace App\Http\Controllers;

use App\Actions\AccessMatrix;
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
    private function availableScopes(Request $request): array
    {
        return $request->user()->workflowRole() === 'gm'
            ? ['gm' => 'Internal records', 'rep' => 'Assigned leads', 'reservation' => 'Reservation records', 'b2b' => 'Own partner account']
            : [$request->user()->workflowRole() => 'Current record scope'];
    }

    public function index(Request $request): Response
    {
        Gate::authorize('roles.view');

        return Inertia::render('Roles', [
            'roles' => AccessRole::withCount('users')->orderByDesc('system')->orderBy('name')->get()
                ->map(fn (AccessRole $role): array => [...$role->toArray(), 'grants' => AccessMatrix::grants($role), 'canManage' => AccessMatrix::canManage($request->user(), $role)]),
            'matrix' => AccessMatrix::rows(),
            'protectedPermissions' => AccessMatrix::ADMINISTRATION,
            'creatorScope' => $request->user()->workflowRole(),
            'availableScopes' => $this->availableScopes($request),
        ]);
    }

    private function validated(Request $request, ?AccessRole $role = null): array
    {
        $matrix = $request->has('matrix_permissions');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('access_roles')->ignore($role)],
            'description' => 'nullable|string|max:1000',
            'profile' => [$matrix ? 'sometimes' : 'required', Rule::in(array_keys(config('flow.roles')))],
            'read_only' => 'required|boolean',
            'permissions' => [$matrix ? 'prohibited' : 'present', 'array'],
            'permissions.*' => ['required', 'string', 'distinct', Rule::in(array_unique(array_merge(...array_values(config('flow.permissions')))))],
            'matrix_permissions' => 'sometimes|array|list',
            'matrix_permissions.*' => ['required', 'string', 'distinct', Rule::in(AccessMatrix::permissions())],
            'version' => 'sometimes|required|integer|min:1',
        ]);

        if ($matrix) {
            $profile = $role?->profile ?? ($data['profile'] ?? $request->user()->workflowRole());
            if (! $role && ! array_key_exists($profile, $this->availableScopes($request))) {
                throw ValidationException::withMessages(['profile' => 'Choose an available record scope.']);
            }
            $data['profile'] = $profile;
            if (array_filter($data['matrix_permissions'], fn (string $key): bool => ! AccessMatrix::allowsScope($data['profile'], $key))) {
                throw ValidationException::withMessages(['permissions' => 'These permissions belong to a different record scope.']);
            }
            $data['permissions'] = [];
            if ($data['read_only']) {
                $data['matrix_permissions'] = array_values(array_intersect($data['matrix_permissions'], AccessMatrix::readPermissions()));
            }
        } else {
            if ($role?->matrix_permissions !== null) {
                throw ValidationException::withMessages(['permissions' => 'Use the permission matrix to edit this role.']);
            }
            if ($role && $role->profile !== $data['profile']) {
                throw ValidationException::withMessages(['profile' => 'The existing record scope cannot be changed.']);
            }
            if (array_diff($data['permissions'], config('flow.permissions.'.$data['profile'], []))) {
                throw ValidationException::withMessages(['permissions' => 'Choose permissions supported by this legacy role.']);
            }
            if ($data['read_only']) {
                $data['permissions'] = array_values(array_intersect($data['permissions'], ['seeCost', 'seePlan', 'seeAcc']));
            }
        }

        $proposed = (new AccessRole)->forceFill($data);
        $grants = AccessMatrix::grants($proposed);
        if ($role?->key === 'gm' && array_diff(AccessMatrix::ADMINISTRATION, $grants)) {
            throw ValidationException::withMessages(['permissions' => 'The General Manager role must retain account administration access.']);
        }
        if ($data['profile'] === 'ceo' && ! $data['read_only']) {
            throw ValidationException::withMessages(['read_only' => 'The CEO role is always view only.']);
        }
        if (! AccessMatrix::canManage($request->user(), $proposed)) {
            throw ValidationException::withMessages(['permissions' => 'You can grant only permissions and record access that you hold.']);
        }

        return $data;
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('roles.create');
        $data = $this->validated($request);
        unset($data['version']);
        (new AccessRole)->forceFill([...$data, 'key' => 'custom_'.Str::uuid()])->save();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Role created. You can now assign it from Users.']);

        return back();
    }

    public function update(Request $request, AccessRole $role): RedirectResponse
    {
        Gate::authorize('roles.update');
        abort_unless(AccessMatrix::canManage($request->user(), $role), 403);
        $data = $this->validated($request, $role);
        DB::transaction(function () use ($role, $data, $request): void {
            $locked = AccessRole::lockForUpdate()->findOrFail($role->id);
            if ((int) ($data['version'] ?? 0) !== $locked->version) {
                throw ValidationException::withMessages(['version' => 'This role changed since you opened it. Reload before saving.']);
            }
            abort_unless(AccessMatrix::canManage($request->user(), $locked), 403);
            $required = array_intersect(AccessMatrix::ADMINISTRATION, AccessMatrix::grants($locked));
            if ($request->user()->role === $locked->key && array_diff($required, AccessMatrix::grants((new AccessRole)->forceFill($data)))) {
                throw ValidationException::withMessages(['permissions' => 'You cannot remove your own administration access.']);
            }
            $locked->forceFill([...$data, 'version' => $locked->version + 1])->save();
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Role updated. Access changes apply to every assigned user on their next request.']);

        return back();
    }

    public function destroy(Request $request, AccessRole $role): RedirectResponse
    {
        Gate::authorize('roles.delete');
        DB::transaction(function () use ($request, $role): void {
            $locked = AccessRole::lockForUpdate()->findOrFail($role->id);
            abort_unless(AccessMatrix::canManage($request->user(), $locked), 403);
            if ($locked->system || $locked->users()->exists()) {
                throw ValidationException::withMessages(['role' => 'Only unused custom roles can be deleted. Reassign their users first.']);
            }
            $locked->delete();
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Unused role deleted.']);

        return back();
    }
}
