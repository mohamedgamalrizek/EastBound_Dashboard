<?php

namespace App\Actions;

use App\Models\AccessRole;
use App\Models\User;
use Illuminate\Support\Str;

class AccessMatrix
{
    public const ADMINISTRATION = ['roles.view', 'roles.create', 'roles.update', 'roles.delete', 'users.view', 'users.create', 'users.update'];

    public static function rows(): array
    {
        static $rows = [];
        if ($rows !== []) {
            return $rows;
        }
        foreach (config('access') as $group => $resources) {
            foreach ($resources as $resource => [$label, $operations]) {
                $actions = [];
                foreach ($operations as $operation => $legacy) {
                    $actions[] = [
                        'key' => $resource.'.'.$operation,
                        'label' => Str::headline($operation),
                        'read' => self::isRead($operation),
                        'legacy' => $legacy,
                    ];
                }
                $rows[$group][] = ['key' => $resource, 'label' => $label, 'actions' => $actions];
            }
        }

        return $rows;
    }

    public static function permissions(): array
    {
        static $permissions;

        return $permissions ??= array_column(self::actions(), 'key');
    }

    public static function readPermissions(): array
    {
        static $permissions;

        return $permissions ??= array_column(array_filter(self::actions(), fn (array $action): bool => $action['read']), 'key');
    }

    public static function grants(AccessRole $role): array
    {
        if ($role->matrix_permissions !== null) {
            $available = $role->read_only ? self::readPermissions() : self::permissions();

            return array_values(array_filter(array_intersect($role->matrix_permissions, $available), fn (string $key): bool => self::allowsScope($role->profile, $key)));
        }

        $legacy = $role->permissions;
        $effective = $role->read_only ? array_intersect($legacy, ['seeCost', 'seePlan', 'seeAcc']) : $legacy;

        return array_column(array_filter(self::actions(), function (array $action) use ($role, $legacy, $effective): bool {
            if (! self::allowsScope($role->profile, $action['key'])) {
                return false;
            }
            if ($role->read_only && ! $action['read']) {
                return false;
            }
            $default = $action['legacy'];
            if (is_array($default)) {
                foreach ($default as $condition) {
                    if (self::matchesLegacy($condition, $role->profile, $legacy)) {
                        return true;
                    }
                }

                return false;
            }

            return $default === '*' || in_array($default, $effective, true);
        }), 'key');
    }

    public static function allowsScope(string $profile, string $permission): bool
    {
        if (in_array($profile, AccessRole::B2B_STAFF_PROFILES, true)) {
            if (Str::startsWith($permission, ['b2b.bookings.', 'b2b.packages.', 'b2b.partners.', 'account.', 'notifications.'])) {
                return true;
            }

            return $profile === 'b2bmanager'
                ? Str::startsWith($permission, 'b2b.overview.')
                : in_array($permission, ['dashboard.view', 'insights.profile.view', 'flow.view'], true);
        }

        if ($profile !== 'b2b') {
            return ! str_starts_with($permission, 'partner.');
        }

        return $permission === 'dashboard.view'
            || Str::startsWith($permission, ['partner.', 'account.', 'notifications.']);
    }

    public static function legacyAliases(array $grants): array
    {
        return array_keys(array_filter([
            'seeCost' => in_array('trips.file.view_costs', $grants, true),
            'seePlan' => in_array('trips.payments.view_plan', $grants, true),
            'seeAcc' => in_array('trips.file.view_accounting', $grants, true),
        ]));
    }

    public static function landing(User $user): ?string
    {
        $direct = [
            'trips.trash' => 'trips.trash.index', 'roles' => 'roles.index', 'users' => 'users.index', 'hotels' => 'hotels.index',
            'website' => 'website-studio.index', 'system' => 'system-settings.index', 'notifications' => 'notifications.index',
            'flow' => 'flow', 'account.profile' => 'profile.edit', 'account.appearance' => 'appearance.edit', 'account.security' => 'security.edit',
        ];
        $grants = $user->accessPermissions();
        foreach (self::rows() as $rows) {
            foreach ($rows as $row) {
                $resource = $row['key'];
                if ($resource === 'notifications' && $user->usesB2bStaffPortal()) {
                    continue;
                }
                if (! in_array($resource.'.view', $grants, true)) {
                    continue;
                }
                if (isset($direct[$resource])) {
                    return route($direct[$resource]);
                }
                [$area, $view] = array_pad(explode('.', $resource, 2), 2, null);
                if ($view && $resource !== 'trips.file' && in_array($area, ['insights', 'trips', 'accounting', 'partner', 'b2b'], true)) {
                    return route(($area === 'partner' ? 'b2b' : $area).'.index', ['view' => $view]);
                }
            }
        }

        return null;
    }

    public static function canManage(User $actor, AccessRole $target): bool
    {
        if ($actor->role === 'gm') {
            return true;
        }

        return ($actor->workflowRole() === 'gm' || $actor->workflowRole() === $target->profile)
            && ! array_diff(self::grants($target), $actor->accessPermissions());
    }

    private static function matchesLegacy(string $condition, string $profile, array $permissions): bool
    {
        foreach (explode('&', $condition) as $term) {
            if (str_starts_with($term, '@') ? ! in_array(substr($term, 1), $permissions, true) : $term !== $profile) {
                return false;
            }
        }

        return true;
    }

    private static function actions(): array
    {
        return array_merge(...array_map(fn (array $row): array => $row['actions'], array_merge(...array_values(self::rows()))));
    }

    private static function isRead(string $operation): bool
    {
        return $operation === 'view'
            || $operation === 'export'
            || $operation === 'mark_read'
            || str_starts_with($operation, 'view_')
            || str_starts_with($operation, 'download_');
    }
}
