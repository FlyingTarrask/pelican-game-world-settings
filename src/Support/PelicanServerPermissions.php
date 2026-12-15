<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Support;

/**
 * Permission cases this plugin asks Pelican Panel v1.0.0 about.
 *
 * `WorldSettingsPage` records a case only when `$user->can(SubuserPermission::{case}, $server)`
 * is true. That call hits `User::hasPermission()` (pelican/panel v1.0.0):
 *
 * - Demo mode denies every permission outside `SubuserPermission::readOnly()` before any other check.
 *   `startup.read` is read-only. `startup.update` is not.
 * - The server owner is allowed every remaining permission.
 * - An admin or root admin who passes the server `update` ability is allowed every remaining
 *   permission. `User::hasPermission()` caches that ability as `users.{id}.servers.{id}:update`.
 *   Root admins pass it through `Gate::before` unless demo mode already denied the ability.
 *   The plugin does not grant startup access on its own; it trusts that `can()` result.
 * - Otherwise only values stored on the subuser row count (`startup.read`, not the case name).
 */
final class PelicanServerPermissions
{
    /**
     * Case name => backed enum value, matching `App\Enums\SubuserPermission` on tag v1.0.0.
     *
     * @return array<string, string>
     */
    public static function tracked(): array
    {
        return [
            'FileRead' => 'file.read',
            'FileReadContent' => 'file.read-content',
            'FileCreate' => 'file.create',
            'FileUpdate' => 'file.update',
            'FileDelete' => 'file.delete',
            'StartupRead' => 'startup.read',
            'StartupUpdate' => 'startup.update',
        ];
    }

    /**
     * `SubuserPermission::readOnly()` on pelican/panel v1.0.0.
     *
     * @return list<string>
     */
    public static function readOnlyValues(): array
    {
        return [
            'websocket.connect',
            'file.read',
            'file.read-content',
            'backup.read',
            'schedule.read',
            'user.read',
            'database.read',
            'allocation.read',
            'activity.read',
            'mount.read',
            'startup.read',
        ];
    }

    /**
     * Same order as `User::hasPermission()` for a subuser permission value.
     *
     * @param list<string> $subuserPermissions values stored on the subuser, such as `startup.read`
     */
    public static function allows(
        string $permissionValue,
        bool $isOwner,
        bool $canUpdateServer,
        array $subuserPermissions,
        bool $demo = false,
    ): bool {
        if ($demo && !in_array($permissionValue, self::readOnlyValues(), true)) {
            return false;
        }

        if ($isOwner || $canUpdateServer) {
            return true;
        }

        return in_array($permissionValue, $subuserPermissions, true);
    }

    /**
     * @param callable(string, string): bool $can case name, enum value
     * @return list<string> granted case names
     */
    public static function grantedNames(callable $can): array
    {
        $granted = [];

        foreach (self::tracked() as $case => $value) {
            if ($can($case, $value)) {
                $granted[] = $case;
            }
        }

        return $granted;
    }
}
