<?php

declare(strict_types=1);

namespace KLXM\Restricted\Media;

use KLXM\Restricted\PermissionManager;
use rex;
use rex_addon;
use rex_file;
use rex_media_category;
use rex_path;
use rex_sql;

/**
 * Schützt den direkten Aufruf /media/datei.pdf für Dateien aus geschützten Medienkategorien.
 *
 * Der Webserver liefert /media/ sonst ohne PHP aus – die Rechte-Matrix griffe dort nicht. Für jede geschützte Datei
 * schreibt diese Klasse eine Regel in media/.htaccess (Apache, mod_rewrite), die den Aufruf über den Media Manager
 * (Typ klxm_restricted_file, ohne Effekte) und damit über die Zugriffsprüfung leitet. Alle anderen Dateien liefert
 * der Webserver weiter direkt aus. Eigene Regeln in der Datei bleiben erhalten (Block zwischen Markern).
 */
final class DirectAccessGuard
{
    public const MEDIA_TYPE = 'klxm_restricted_file';
    private const BEGIN = '# BEGIN klxm_restricted (automatisch, nicht bearbeiten)';
    private const END = '# END klxm_restricted';
    private const CHUNK = 40;

    public static function isEnabled(): bool
    {
        return (bool) rex_addon::get('klxm_restricted')->getConfig('protect_direct_media', false);
    }

    /** media/.htaccess an den aktuellen Stand anpassen (oder den Block entfernen, wenn aus) */
    public static function sync(): void
    {
        $block = self::isEnabled() ? self::buildBlock(self::protectedFilenames()) : '';
        self::writeBlock($block);
    }

    public static function remove(): void
    {
        self::writeBlock('');
    }

    /** @return list<string> */
    public static function protectedFilenames(): array
    {
        $pm = new PermissionManager();
        $protectedCategories = [];
        foreach (rex_sql::factory()->getArray('SELECT id FROM ' . rex::getTable('media_category')) as $row) {
            if ($pm->describeMediaCategoryProtection((int) $row['id']) !== null) {
                $protectedCategories[] = (int) $row['id'];
            }
        }
        if ($protectedCategories === []) {
            return [];
        }
        $sql = rex_sql::factory();
        $rows = $sql->getArray('SELECT filename FROM ' . rex::getTable('media') . ' WHERE category_id IN (' . $sql->in($protectedCategories) . ') ORDER BY filename');

        return array_values(array_filter(array_map(static fn (array $r): string => (string) $r['filename'], $rows), static fn (string $f): bool => $f !== '' && basename($f) === $f));
    }

    /** @param list<string> $filenames */
    private static function buildBlock(array $filenames): string
    {
        if ($filenames === []) {
            return '';
        }
        $base = rtrim((string) parse_url((string) rex::getServer(), PHP_URL_PATH), '/') . '/';
        $target = $base . 'index.php?rex_media_type=' . self::MEDIA_TYPE . '&rex_media_file=$1';
        $lines = [self::BEGIN, '<IfModule mod_rewrite.c>', 'RewriteEngine On'];
        foreach (array_chunk($filenames, self::CHUNK) as $chunk) {
            $pattern = implode('|', array_map(static fn (string $f): string => preg_quote($f, '~'), $chunk));
            $lines[] = 'RewriteRule ^(' . $pattern . ')$ ' . $target . ' [L,B,QSA]';
        }
        // RewriteEngine On in diesem Ordner schaltet die Regeln der Haupt-.htaccess für /media/ ab –
        // die Media-Manager-URLs /media/<typ>/<datei> deshalb hier selbst weiterleiten
        $lines[] = 'RewriteRule ^([^/]+)/(.+)$ ' . $base . 'index.php?rex_media_type=$1&rex_media_file=$2 [L,B,QSA]';
        $lines[] = '</IfModule>';
        $lines[] = self::END;

        return implode("\n", $lines);
    }

    private static function writeBlock(string $block): void
    {
        $file = rex_path::media('.htaccess');
        $current = is_file($file) ? (string) rex_file::get($file) : '';
        $pattern = '~\n?' . preg_quote(self::BEGIN, '~') . '.*?' . preg_quote(self::END, '~') . '\n?~s';
        $rest = trim((string) preg_replace($pattern, "\n", $current));
        $new = trim($block . ($block !== '' && $rest !== '' ? "\n\n" : '') . $rest);
        if ($new === trim($current)) {
            return;
        }
        if ($new === '') {
            if (is_file($file)) {
                rex_file::delete($file);
            }

            return;
        }
        rex_file::put($file, $new . "\n");
    }

    /** Media-Manager-Typ ohne Effekte: liefert die Originaldatei – nach der Zugriffsprüfung */
    public static function ensureMediaType(): void
    {
        if (!rex_addon::get('media_manager')->isAvailable()) {
            return;
        }
        $table = rex::getTable('media_manager_type');
        $exists = rex_sql::factory()->getArray('SELECT id FROM ' . $table . ' WHERE name = ?', [self::MEDIA_TYPE]);
        if ($exists !== []) {
            return;
        }
        rex_sql::factory()->setTable($table)
            ->setValue('name', self::MEDIA_TYPE)
            ->setValue('description', 'KLXM Restricted: Originaldatei nach Zugriffsprüfung (Direktzugriff auf /media/)')
            ->setValue('status', 0)
            ->addGlobalCreateFields()
            ->addGlobalUpdateFields()
            ->insert();
    }
}
