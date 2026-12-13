<?php

declare(strict_types=1);

namespace KLXM\Restricted\Media;

use rex;
use rex_addon;
use rex_file;
use rex_sql;
use rex_yform_manager_table;
use rex_yform_manager_table_api;
use Throwable;

/**
 * Datenschutz bei Anfragen: Spiegel in der YForm-Tabelle „Freigabe-Anfragen“ und Anonymisierung nach einer Frist.
 *
 * Anonymisiert wird eine Anfrage, wenn ihr persönlicher Link seit der eingestellten Zahl Tage abgelaufen ist:
 * E-Mail, Formularangaben, Browserkennung, IP-Prüfsumme und Zugangsschlüssel werden entfernt, Freigabe, Datum,
 * Gültigkeit und „Mail versendet“ bleiben für die Statistik. Freitext-Antworten der Statistik-Angaben werden nach
 * derselben Frist geleert, Auswahl-Antworten bleiben.
 */
final class RequestPrivacy
{
    public const INQUIRY_TABLE = 'klxm_restricted_inquiry';
    public const DEFAULT_DAYS = 90;

    public static function retentionDays(): int
    {
        $days = rex_addon::get('klxm_restricted')->getConfig('request_retention_days', self::DEFAULT_DAYS);

        return max(0, (int) $days);
    }

    /** YForm-Tabelle „Freigabe-Anfragen“ anlegen bzw. aktualisieren (install/update) */
    public static function ensureYformTable(): void
    {
        if (!rex_addon::get('yform')->isAvailable() || !class_exists(rex_yform_manager_table_api::class)) {
            return;
        }
        $tableset = rex_file::get(rex_addon::get('klxm_restricted')->getPath('install/tablesets/yform_inquiry.json'));
        if ($tableset) {
            rex_yform_manager_table_api::importTablesets($tableset);
            rex_yform_manager_table::deleteCache();
        }
    }

    private static function inquiryTableAvailable(): bool
    {
        try {
            return rex_addon::get('yform')->isAvailable() && rex_yform_manager_table::get(rex::getTable(self::INQUIRY_TABLE)) !== null;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Anfrage in die YForm-Tabelle spiegeln
     *
     * @param array<string, mixed> $share
     * @param array<string, string> $details Beschriftung => Wert
     */
    public static function mirror(array $share, int $requestId, string $email, array $details, string $validUntil): void
    {
        if (!self::inquiryTableAvailable()) {
            return;
        }
        $lines = [];
        foreach ($details as $label => $value) {
            if (trim($value) !== '') {
                $lines[] = $label . ': ' . $value;
            }
        }
        try {
            $sql = rex_sql::factory();
            $sql->setTable(rex::getTable(self::INQUIRY_TABLE));
            $sql->setValue('createdate', rex_sql::datetime(time()));
            $sql->setValue('share_title', trim((string) ($share['title'] ?? '')) !== '' ? (string) $share['title'] : 'Freigabe #' . (int) $share['id']);
            $sql->setValue('share_id', (int) $share['id']);
            $sql->setValue('request_id', $requestId);
            $sql->setValue('email', $email);
            $sql->setValue('details', implode("\n", $lines));
            $sql->setValue('valid_until', $validUntil);
            $sql->setValue('mail_sent', 0);
            $sql->setValue('anonymized', 0);
            $sql->insert();
        } catch (Throwable) {
            // Spiegel ist Komfort – die Anfrage selbst ist gespeichert
        }
    }

    public static function markMailSent(int $requestId): void
    {
        if (self::inquiryTableAvailable()) {
            rex_sql::factory()->setQuery('UPDATE ' . rex::getTable(self::INQUIRY_TABLE) . ' SET mail_sent = 1 WHERE request_id = ?', [$requestId]);
        }
    }

    /**
     * Anonymisieren, was älter als die Frist ist
     *
     * @return array{requests: int, inquiries: int, survey: int}
     */
    public static function anonymize(?int $days = null): array
    {
        $days ??= self::retentionDays();
        $result = ['requests' => 0, 'inquiries' => 0, 'survey' => 0, 'access' => 0];
        if ($days <= 0) {
            return $result;
        }
        $cutoff = rex_sql::datetime(time() - $days * 86400);

        $ids = array_map('intval', array_column(rex_sql::factory()->getArray(
            'SELECT id FROM ' . rex::getTable('klxm_restricted_file_share_request') . ' WHERE anonymized_at IS NULL AND valid_until < ? LIMIT 5000',
            [$cutoff],
        ), 'id'));
        if ($ids !== []) {
            $sql = rex_sql::factory();
            foreach ($ids as $id) {
                // Zugangsschlüssel ungültig machen (Spalte ist eindeutig, daher zufälliger Wert statt leer)
                $sql->setQuery(
                    'UPDATE ' . rex::getTable('klxm_restricted_file_share_request') . ' SET request_email = ?, request_payload = NULL, useragent = NULL, ip = NULL, ip_hash = NULL, '
                    . 'access_token_plain = NULL, access_token_hash = ?, anonymized_at = ?, updatedate = ? WHERE id = ?',
                    ['', hash('sha256', 'anonymized|' . $id . '|' . bin2hex(random_bytes(16))), rex_sql::datetime(time()), rex_sql::datetime(time()), $id],
                );
            }
            $result['requests'] = count($ids);
            if (self::inquiryTableAvailable()) {
                $sql->setQuery('UPDATE ' . rex::getTable(self::INQUIRY_TABLE) . " SET email = '', details = '', anonymized = 1 WHERE request_id IN (" . $sql->in($ids) . ')');
                $result['inquiries'] = $sql->getRows();
            }
        }

        // Zugriffsanfragen (geschützte Seiten): E-Mail und Nachricht entfernen, wenn erledigt und kein Zugang mehr läuft
        $result['access'] = \KLXM\Restricted\Frontend\AccessToken::anonymize($cutoff);
        $sql = rex_sql::factory();
        $sql->setQuery(
            'UPDATE ' . rex::getTable('klxm_restricted_access_request') . " r SET r.email = '', r.message = NULL WHERE r.email <> '' AND r.status <> 'open' AND r.updatedate < ? "
            . 'AND NOT EXISTS (SELECT 1 FROM ' . rex::getTable('klxm_restricted_access_token') . " t WHERE t.request_id = r.id AND t.status = 'active' AND t.expires_at >= ?)",
            [$cutoff, $cutoff],
        );
        $result['access'] += $sql->getRows();

        // Statistik-Angaben: Freitexte entfernen, Auswahl-Antworten behalten
        $shares = [];
        foreach (rex_sql::factory()->getArray(
            'SELECT id, share_id, answers FROM ' . rex::getTable('klxm_restricted_file_share_survey') . ' WHERE answers IS NOT NULL AND createdate < ? LIMIT 5000',
            [$cutoff],
        ) as $row) {
            $shareId = (int) $row['share_id'];
            $shares[$shareId] ??= BoardShareService::getShareById($shareId);
            $choiceLabels = [];
            foreach ($shares[$shareId] !== null ? BoardShareService::surveyQuestions($shares[$shareId]) : [] as $question) {
                if ($question['options'] !== []) {
                    $choiceLabels[$question['label']] = $question['options'];
                }
            }
            $answers = (array) json_decode((string) $row['answers'], true);
            $kept = array_filter($answers, static fn ($value, $label): bool => isset($choiceLabels[$label]) && in_array($value, $choiceLabels[$label], true), ARRAY_FILTER_USE_BOTH);
            if (count($kept) !== count($answers)) {
                rex_sql::factory()->setQuery('UPDATE ' . rex::getTable('klxm_restricted_file_share_survey') . ' SET answers = ? WHERE id = ?', [$kept === [] ? null : (string) json_encode($kept, JSON_UNESCAPED_UNICODE), (int) $row['id']]);
                ++$result['survey'];
            }
        }

        $addon = rex_addon::get('klxm_restricted');
        $addon->setConfig('privacy_last_run', time());
        $addon->setConfig('privacy_last_result', $result);

        return $result;
    }

    /** Rückfall ohne Cronjob: höchstens einmal am Tag (beim Aufruf im Backend) */
    public static function runDaily(): void
    {
        $addon = rex_addon::get('klxm_restricted');
        if (self::retentionDays() <= 0 || date('Y-m-d', (int) $addon->getConfig('privacy_last_run', 0)) === date('Y-m-d')) {
            return;
        }
        try {
            self::anonymize();
        } catch (Throwable) {
        }
    }
}
