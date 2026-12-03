<?php

declare(strict_types=1);

namespace KLXM\Restricted\Media;

use rex;
use rex_media;
use rex_media_category;

/**
 * Wer darf was teilen? Teilen braucht das Recht klxm_restricted[share] (Admins immer). Zusätzlich nur Dateien und
 * Kategorien, auf die der Benutzer im Medienpool Zugriff hat – Unterkategorien freigegebener Kategorien eingeschlossen
 * (wie in mediaplace). So kann niemand über den Dateinamen Dateien teilen, die er selbst nicht sehen darf.
 */
final class SharePermission
{
    public static function canShare(): bool
    {
        $user = rex::getUser();

        return $user !== null && ($user->isAdmin() || $user->hasPerm('klxm_restricted[share]'));
    }

    public static function canAccessCategory(int $categoryId): bool
    {
        $user = rex::getUser();
        if ($user === null) {
            return false;
        }
        if ($user->isAdmin()) {
            return true;
        }
        $perm = $user->getComplexPerm('media');
        if ($perm === null) {
            return false;
        }
        if ($perm->hasCategoryPerm($categoryId)) {
            return true;
        }
        $category = $categoryId > 0 ? rex_media_category::get($categoryId) : null;
        if ($category === null) {
            return false;
        }
        foreach (explode('|', trim($category->getPath(), '|')) as $ancestorId) {
            if ($ancestorId !== '' && $perm->hasCategoryPerm((int) $ancestorId)) {
                return true;
            }
        }

        return false;
    }

    public static function canShareFile(string $filename): bool
    {
        if (!self::canShare() || $filename === '' || basename($filename) !== $filename) {
            return false;
        }
        $media = rex_media::get($filename);

        return $media !== null && self::canAccessCategory((int) $media->getCategoryId());
    }

    /**
     * @param list<string> $filenames
     * @return array{allowed: list<string>, denied: list<string>}
     */
    public static function split(array $filenames): array
    {
        $allowed = [];
        $denied = [];
        foreach ($filenames as $filename) {
            if (self::canShareFile($filename)) {
                $allowed[] = $filename;
            } else {
                $denied[] = $filename;
            }
        }

        return ['allowed' => array_values(array_unique($allowed)), 'denied' => array_values(array_unique($denied))];
    }
}
