<?php

declare(strict_types=1);

namespace KLXM\Restricted\Media;

use rex;
use rex_sql;

/**
 * Download-Kontingent einer Datei – gilt für alle Freigaben zusammen (Einzel- und ZIP-Downloads).
 *
 * Gezählt wird aus der Download-Statistik: jede Datei in einem ZIP zählt einmal. Mit „Zähler zurücksetzen“
 * beginnt die Zählung ab diesem Zeitpunkt neu (counted_from), die Statistik bleibt unverändert.
 */
final class FileQuota
{
    /** @var array<string, array{max: int, counted_from: ?string}>|null */
    private static ?array $cache = null;

    public static function table(): string
    {
        return rex::getTable('klxm_restricted_file_quota');
    }

    /** @return array<string, array{max: int, counted_from: ?string}> */
    public static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        self::$cache = [];
        foreach (rex_sql::factory()->getArray('SELECT filename, max_downloads, counted_from FROM ' . self::table() . ' WHERE max_downloads > 0') as $row) {
            self::$cache[(string) $row['filename']] = [
                'max' => (int) $row['max_downloads'],
                'counted_from' => $row['counted_from'] !== null ? (string) $row['counted_from'] : null,
            ];
        }

        return self::$cache;
    }

    public static function max(string $filename): int
    {
        return self::all()[$filename]['max'] ?? 0;
    }

    /**
     * Kontingent setzen; 0 entfernt es. Neu angelegt zählen bisherige Downloads mit.
     */
    public static function set(string $filename, int $max): void
    {
        if ($filename === '' || basename($filename) !== $filename) {
            return;
        }
        if ($max <= 0) {
            rex_sql::factory()->setQuery('DELETE FROM ' . self::table() . ' WHERE filename = ?', [$filename]);
            self::$cache = null;

            return;
        }
        $user = rex::getUser() ? rex::getUser()->getLogin() : '';
        rex_sql::factory()->setQuery(
            'INSERT INTO ' . self::table() . ' (filename, max_downloads, counted_from, createdate, updatedate, updateuser) VALUES (?, ?, NULL, NOW(), NOW(), ?)'
            . ' ON DUPLICATE KEY UPDATE max_downloads = VALUES(max_downloads), updatedate = NOW(), updateuser = VALUES(updateuser)',
            [$filename, $max, $user]
        );
        self::$cache = null;
    }

    /** Zählung ab jetzt neu beginnen */
    public static function reset(string $filename): void
    {
        rex_sql::factory()->setQuery('UPDATE ' . self::table() . ' SET counted_from = NOW(), updatedate = NOW() WHERE filename = ?', [$filename]);
        self::$cache = null;
    }

    public static function rename(string $old, string $new): void
    {
        if ($old === '' || $new === '' || $old === $new) {
            return;
        }
        rex_sql::factory()->setQuery('UPDATE IGNORE ' . self::table() . ' SET filename = ? WHERE filename = ?', [$new, $old]);
        // Download-Statistik mitnehmen, damit das Kontingent nach dem Umbenennen weiter stimmt
        rex_sql::factory()->setQuery('UPDATE ' . rex::getTable('klxm_restricted_file_share_download') . ' SET filename = ? WHERE filename = ?', [$new, $old]);
        self::$cache = null;
    }

    /**
     * Geladene Downloads je Datei (nur Dateien mit Kontingent)
     *
     * @param list<string>|null $filenames null = alle mit Kontingent
     * @return array<string, int>
     */
    public static function counts(?array $filenames = null): array
    {
        $quotas = self::all();
        if ($filenames !== null) {
            $quotas = array_intersect_key($quotas, array_flip($filenames));
        }
        if ($quotas === []) {
            return [];
        }
        $counts = array_fill_keys(array_keys($quotas), 0);
        $where = [];
        $params = [];
        foreach ($quotas as $filename => $quota) {
            $where[] = $quota['counted_from'] !== null ? '(filename = ? AND createdate >= ?)' : 'filename = ?';
            $params[] = $filename;
            if ($quota['counted_from'] !== null) {
                $params[] = $quota['counted_from'];
            }
        }
        $rows = rex_sql::factory()->getArray(
            'SELECT filename, COUNT(*) AS cnt FROM ' . rex::getTable('klxm_restricted_file_share_download') . ' WHERE ' . implode(' OR ', $where) . ' GROUP BY filename',
            $params
        );
        foreach ($rows as $row) {
            $counts[(string) $row['filename']] = (int) $row['cnt'];
        }

        return $counts;
    }

    /** @return array{max: int, count: int, remaining: int}|null */
    public static function state(string $filename): ?array
    {
        $max = self::max($filename);
        if ($max <= 0) {
            return null;
        }
        $count = self::counts([$filename])[$filename] ?? 0;

        return ['max' => $max, 'count' => $count, 'remaining' => max(0, $max - $count)];
    }

    public static function clearCache(): void
    {
        self::$cache = null;
    }
}
