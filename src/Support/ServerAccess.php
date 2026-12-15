<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Support;

use FlyingTarrask\GameWorldSettings\I18n\Ui;
use FlyingTarrask\GameWorldSettings\Schema\GameSchema;

/**
 * Decides which world-settings tabs a user may open or save.
 * One denied storage target must not hide the tabs they can use.
 */
final class ServerAccess
{
    /**
     * True when the user can read at least one schema storage target or the BepInEx tab.
     *
     * @param list<string> $granted case names from {@see PelicanServerPermissions::grantedNames()}
     */
    public static function canAccess(?GameSchema $schema, bool $hasModConfigs, array $granted): bool
    {
        if ($schema !== null) {
            foreach ($schema->storage as $storage) {
                if (PermissionChecker::missing($storage->readPermissions, $granted) === []) {
                    return true;
                }
            }
        }

        return $hasModConfigs && PermissionChecker::missing(['FileReadContent'], $granted) === [];
    }

    /**
     * `WorldSettingsService::save()` throws when any storage target lacks write permission,
     * so the schema is saved only when every target allows it. Mod configs are a separate write.
     *
     * @param list<string> $granted
     * @return array{writeSchema: bool, writeMods: bool, denied: list<string>}
     */
    public static function savePlan(?GameSchema $schema, bool $hasModConfigs, array $granted): array
    {
        $denied = [];
        $writeSchema = $schema !== null && $schema->storage !== [];

        if ($schema !== null) {
            foreach ($schema->storage as $storage) {
                $missing = PermissionChecker::missing($storage->writePermissions, $granted);
                if ($missing !== []) {
                    $writeSchema = false;
                    array_push($denied, ...$missing);
                }
            }
        }

        $modMissing = $hasModConfigs
            ? PermissionChecker::missing(['FileReadContent', 'FileUpdate'], $granted)
            : [];

        return [
            'writeSchema' => $writeSchema,
            'writeMods' => $hasModConfigs && $modMissing === [],
            'denied' => array_values(array_unique([...$denied, ...$modMissing])),
        ];
    }

    /**
     * Keeps read-denial notices and also locks fields the user can see but not change.
     *
     * @param list<string> $granted
     * @param list<string> $locked
     * @param array<string, string> $notices
     * @param list<string> $permissionFields
     * @return array{locked: list<string>, notices: array<string, string>, permissionFields: list<string>}
     */
    public static function present(
        GameSchema $schema,
        array $granted,
        string $locale,
        array $locked,
        array $notices,
        array $permissionFields,
    ): array {
        $writeNotice = [];

        foreach ($schema->storage as $storage) {
            $missing = PermissionChecker::missing($storage->writePermissions, $granted);
            if ($missing !== []) {
                $writeNotice[$storage->id] = self::message('permission_field_denied', $missing, $locale);
            }
        }

        foreach ($schema->fields() as $field) {
            $notice = $writeNotice[$field->storageId] ?? null;
            if ($notice === null) {
                continue;
            }

            if (!in_array($field->id, $locked, true)) {
                $locked[] = $field->id;
            }

            $notices[$field->id] ??= $notice;

            if (!in_array($field->id, $permissionFields, true)) {
                $permissionFields[] = $field->id;
            }
        }

        return [
            'locked' => array_values(array_unique($locked)),
            'notices' => $notices,
            'permissionFields' => array_values(array_unique($permissionFields)),
        ];
    }

    /**
     * @param list<array<string, mixed>> $tabs
     * @param list<string> $granted
     * @return list<array<string, mixed>>
     */
    public static function lockModTabs(array $tabs, array $granted, string $locale): array
    {
        if ($tabs === []) {
            return [];
        }

        $missing = PermissionChecker::missing(['FileReadContent', 'FileUpdate'], $granted);
        if ($missing === []) {
            return $tabs;
        }

        $notice = self::message('permission_field_denied', $missing, $locale);
        $locked = [];

        foreach ($tabs as $tab) {
            $sections = [];
            foreach ($tab['sections'] as $section) {
                $fields = [];
                foreach ($section['fields'] as $field) {
                    $field['disabled'] = true;
                    $field['helper'] = $notice;
                    $field['permissionNotice'] = $notice;
                    $fields[] = $field;
                }
                $section['fields'] = $fields;
                $sections[] = $section;
            }
            $tab['sections'] = $sections;
            $tab['notice'] = $notice;
            $locked[] = $tab;
        }

        return $locked;
    }

    /** @param list<string> $missing */
    public static function message(string $key, array $missing, string $locale): string
    {
        return str_replace(':permissions', implode(', ', $missing), Ui::line($locale, $key));
    }
}
