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
 *
 * Und: Geteilt wird nur aus geschützten Ordnern (CategoryProtection). Dateien aus ungeschützten Ordnern liegen frei
 * unter /media/ – ein Freigabe-Link würde dort nichts schützen. Diese Regel gilt immer und lässt sich nicht abschalten.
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

    /** Ordner, aus dem geteilt werden darf: Zugriff im Medienpool und geschützt */
    public static function canShareCategory(int $categoryId): bool
    {
        return self::canShare() && self::canAccessCategory($categoryId) && CategoryProtection::isProtected($categoryId);
    }

    public static function canShareFile(string $filename): bool
    {
        return self::reason($filename) === null;
    }

    /** Warum eine Datei nicht geteilt werden darf: null = darf, 'access' = kein Zugriff/Recht, 'unprotected' = Ordner ungeschützt */
    public static function reason(string $filename): ?string
    {
        if (!self::canShare() || $filename === '' || basename($filename) !== $filename) {
            return 'access';
        }
        $media = rex_media::get($filename);
        if ($media === null || !self::canAccessCategory((int) $media->getCategoryId())) {
            return 'access';
        }

        return CategoryProtection::isProtected((int) $media->getCategoryId()) ? null : 'unprotected';
    }

    /**
     * @param list<string> $filenames
     * @return array{allowed: list<string>, denied: list<string>, unprotected: list<string>}
     *         denied = alle abgelehnten, unprotected = davon die aus ungeschützten Ordnern
     */
    public static function split(array $filenames): array
    {
        $allowed = [];
        $denied = [];
        $unprotected = [];
        foreach ($filenames as $filename) {
            $reason = self::reason($filename);
            if ($reason === null) {
                $allowed[] = $filename;
                continue;
            }
            $denied[] = $filename;
            if ($reason === 'unprotected') {
                $unprotected[] = $filename;
            }
        }

        return [
            'allowed' => array_values(array_unique($allowed)),
            'denied' => array_values(array_unique($denied)),
            'unprotected' => array_values(array_unique($unprotected)),
        ];
    }
}
