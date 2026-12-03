<?php

declare(strict_types=1);

namespace KLXM\Restricted\Media;

use KLXM\Restricted\PermissionManager;
use rex;
use rex_media;
use rex_media_category;
use rex_sql;

use function in_array;

/**
 * Medienordner schützen. Geschützt ist ein Ordner, wenn er selbst oder ein übergeordneter Ordner Regeln hat, die Besucher
 * ohne Anmeldung ausschließen („Öffentlich“ und „Nur nicht Angemeldete“ zählen nicht). Nur aus geschützten Ordnern darf
 * geteilt werden – Dateien aus ungeschützten Ordnern liegen ohnehin offen unter /media/.
 *
 * Schützen dürfen Admins und Benutzer mit dem Recht klxm_restricted[protect], jeweils nur Ordner, die sie im Medienpool
 * sehen dürfen.
 */
final class CategoryProtection
{
    public const PERM = 'klxm_restricted[protect]';

    public static function canProtect(): bool
    {
        $user = rex::getUser();

        return $user !== null && ($user->isAdmin() || $user->hasPerm(self::PERM));
    }

    public static function canManage(int $categoryId): bool
    {
        return $categoryId > 0 && rex_media_category::get($categoryId) !== null && self::canProtect() && SharePermission::canAccessCategory($categoryId);
    }

    /** @return list<int> wirksame Rollen (eigene oder geerbte) */
    public static function effectiveRoles(int $categoryId): array
    {
        return $categoryId > 0 ? (new PermissionManager())->getInheritedRolesForMediaCategory($categoryId) : [];
    }

    /** @param list<int> $roles */
    public static function rolesProtect(array $roles): bool
    {
        return $roles !== []
            && !in_array(PermissionManager::ROLE_PUBLIC, $roles, true)
            && !in_array(PermissionManager::ROLE_GUEST, $roles, true);
    }

    public static function isProtected(int $categoryId): bool
    {
        return self::rolesProtect(self::effectiveRoles($categoryId));
    }

    public static function isFileProtected(string $filename): bool
    {
        $media = rex_media::get($filename);

        return $media !== null && self::isProtected((int) $media->getCategoryId());
    }

    /** @return list<int> eigene Regeln des Ordners (ohne Vererbung) */
    public static function ownRoles(int $categoryId): array
    {
        return (new PermissionManager())->getRolesForItem('media_category', $categoryId);
    }

    /** Ordner, von dem der wirksame Schutz kommt (0 = keiner) */
    public static function sourceId(int $categoryId): int
    {
        $info = (new PermissionManager())->describeMediaCategoryProtection($categoryId);

        return $info !== null ? $info['source_id'] : 0;
    }

    /**
     * Regeln des Ordners setzen ([] = eigene Regeln entfernen, dann gilt wieder der übergeordnete Ordner).
     *
     * @param list<int> $roleIds
     */
    public static function setRoles(int $categoryId, array $roleIds): void
    {
        $table = rex::getTable('klxm_restricted_matrix');
        $sql = rex_sql::factory();
        $sql->setQuery('DELETE FROM ' . $table . ' WHERE item_type = ? AND item_id = ?', ['media_category', $categoryId]);
        foreach (array_values(array_unique(array_map('intval', $roleIds))) as $roleId) {
            if ($roleId <= 0) {
                continue;
            }
            $insert = rex_sql::factory();
            $insert->setTable($table);
            $insert->setValue('item_type', 'media_category');
            $insert->setValue('item_id', $categoryId);
            $insert->setValue('role_id', $roleId);
            $insert->insert();
        }
        self::changed();
    }

    /** Nach Änderungen an Regeln für Medienordner: Cache leeren, /media/-Sperre neu schreiben */
    public static function changed(): void
    {
        PermissionManager::resetCache();
        if (DirectAccessGuard::isEnabled()) {
            DirectAccessGuard::sync();
        }
    }

    /**
     * Auswählbare Gruppen: Pseudo-Rollen und eigene Rollen.
     *
     * @return array<int, array{name: string, hint: string}>
     */
    public static function roleChoices(): array
    {
        $choices = [
            PermissionManager::ROLE_SHARE_ONLY => ['name' => 'Nur per Freigabe', 'hint' => 'Auf der Website für niemanden direkt erreichbar – nur über Freigabe-Links.'],
            PermissionManager::ROLE_LOGGED_IN => ['name' => 'Alle Angemeldeten', 'hint' => 'Jede Person, die auf der Website angemeldet ist.'],
        ];
        foreach (rex_sql::factory()->getArray('SELECT id, name FROM ' . rex::getTable('klxm_restricted_role') . ' ORDER BY name') as $row) {
            $choices[(int) $row['id']] = ['name' => (string) $row['name'], 'hint' => 'Angemeldete mit dieser Rolle.'];
        }

        return $choices;
    }

    /** Aktive Freigaben mit Dateien aus diesem Ordner oder seinen Unterordnern */
    public static function activeSharesInTree(int $categoryId): int
    {
        $ids = [];
        foreach (BoardShareService::activeSharesByFile() as $filename => $shares) {
            $media = rex_media::get((string) $filename);
            if ($media === null) {
                continue;
            }
            $fileCategory = (int) $media->getCategoryId();
            $category = rex_media_category::get($fileCategory);
            $path = $category ? array_map('intval', $category->getPathAsArray()) : [];
            if ($fileCategory !== $categoryId && !in_array($categoryId, $path, true)) {
                continue;
            }
            foreach ($shares as $share) {
                $ids[$share['id']] = true;
            }
        }

        return count($ids);
    }
}
