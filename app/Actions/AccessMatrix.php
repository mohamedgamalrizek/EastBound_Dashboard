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
        $rows = [];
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
        return array_column(self::actions(), 'key');
    }

    public static function readPermissions(): array
    {
        return array_column(array_filter(self::actions(), fn (array $action): bool => $action['read']), 'key');
    }

    public static function grants(AccessRole $role): array
    {
        if ($role->matrix_permissions !== null) {
            return array_values(array_intersect($role->matrix_permissions, $role->read_only ? self::readPermissions() : self::permissions()));
        }

        $legacy = $role->permissions;
        $effective = $role->read_only ? array_intersect($legacy, ['seeCost', 'seePlan', 'seeAcc']) : $legacy;

        return array_column(array_filter(self::actions(), function (array $action) use ($role, $legacy, $effective): bool {
            if ($role->read_only && ! $action['read']) {
                return false;
            }
            $default = $action['legacy'];
            if (is_array($default)) {
                foreach ($default as $condition) {
                    if ($condition === $role->profile || (str_starts_with($condition, '@') && in_array(substr($condition, 1), $legacy, true))) {
                        return true;
                    }
                }

                return false;
            }

            return $default === '*' || in_array($default, $effective, true);
        }), 'key');
    }

    public static function legacyAliases(array $grants): array
    {
        return array_keys(array_filter([
            'seeCost' => in_array('trips.file.view_costs', $grants, true),
            'seePlan' => in_array('trips.payments.view_plan', $grants, true),
            'seeAcc' => in_array('trips.file.view_accounting', $grants, true),
        ]));
    }

    public static function canManage(User $actor, AccessRole $target): bool
    {
        if ($actor->role === 'gm') {
            return true;
        }

        return ($actor->workflowRole() === 'gm' || $actor->workflowRole() === $target->profile)
            && ! array_diff(self::grants($target), $actor->accessPermissions());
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
