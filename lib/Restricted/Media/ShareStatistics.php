<?php

declare(strict_types=1);

namespace KLXM\Restricted\Media;

use rex;
use rex_sql;

/**
 * Auswertung einer Freigabe: Downloads (Dateien, Vorgänge, einzeln/ZIP), Verlauf, Wochentag und Uhrzeit, Länder und die
 * freiwilligen Statistik-Angaben. Ein ZIP mit vielen Dateien zählt als ein Vorgang (event_key; ältere Einträge ohne
 * Kennung werden über Art und Zeitpunkt zusammengefasst).
 */
final class ShareStatistics
{
    private const EVENT = "COALESCE(dl.event_key, IF(dl.download_mode = 'file', CONCAT('f', dl.id), CONCAT(dl.download_mode, '|', dl.createdate)))";
    private const WEEKDAYS = [1 => 'So', 2 => 'Mo', 3 => 'Di', 4 => 'Mi', 5 => 'Do', 6 => 'Fr', 7 => 'Sa'];

    /**
     * @return array{where: string, params: list<mixed>}
     */
    private static function range(int $shareId, string $from, string $to, string $alias): array
    {
        $where = [$alias . '.share_id = ?'];
        $params = [$shareId];
        if (1 === preg_match('~^\d{4}-\d{2}-\d{2}$~', $from)) {
            $where[] = $alias . '.createdate >= ?';
            $params[] = $from . ' 00:00:00';
        }
        if (1 === preg_match('~^\d{4}-\d{2}-\d{2}$~', $to)) {
            $where[] = $alias . '.createdate <= ?';
            $params[] = $to . ' 23:59:59';
        }

        return ['where' => ' WHERE ' . implode(' AND ', $where), 'params' => $params];
    }

    /** @return array<string, mixed> */
    public static function collect(int $shareId, string $from = '', string $to = ''): array
    {
        $dl = rex::getTable('klxm_restricted_file_share_download');
        $r = self::range($shareId, $from, $to, 'dl');
        $q = static fn (string $sql): array => rex_sql::factory()->getArray($sql, $r['params']);

        $totals = $q('SELECT COUNT(*) AS files, COUNT(DISTINCT ' . self::EVENT . ') AS events, '
            . "COUNT(DISTINCT IF(dl.download_mode = 'file', NULL, " . self::EVENT . ')) AS zip_events, '
            . "SUM(dl.download_mode = 'file') AS single_files, COUNT(DISTINCT dl.filename) AS unique_files, "
            . 'MIN(dl.createdate) AS first_download, MAX(dl.createdate) AS last_download '
            . 'FROM ' . $dl . ' dl' . $r['where'])[0] ?? [];

        $files = $q('SELECT dl.filename, m.title, '
            . "SUM(dl.download_mode = 'file') AS single, SUM(dl.download_mode <> 'file') AS in_zip, COUNT(*) AS total, MAX(dl.createdate) AS last "
            . 'FROM ' . $dl . ' dl LEFT JOIN ' . rex::getTable('media') . ' m ON m.filename = dl.filename' . $r['where']
            . ' GROUP BY dl.filename, m.title ORDER BY total DESC, dl.filename ASC LIMIT 100');

        $days = $q('SELECT DATE(dl.createdate) AS day, COUNT(DISTINCT ' . self::EVENT . ') AS events, COUNT(*) AS files '
            . 'FROM ' . $dl . ' dl' . $r['where'] . ' GROUP BY DATE(dl.createdate) ORDER BY day DESC LIMIT 60');

        $weekdays = $q('SELECT DAYOFWEEK(dl.createdate) AS wd, COUNT(DISTINCT ' . self::EVENT . ') AS events '
            . 'FROM ' . $dl . ' dl' . $r['where'] . ' GROUP BY DAYOFWEEK(dl.createdate)');

        $hours = $q('SELECT HOUR(dl.createdate) AS h, COUNT(DISTINCT ' . self::EVENT . ') AS events '
            . 'FROM ' . $dl . ' dl' . $r['where'] . ' GROUP BY HOUR(dl.createdate)');

        $countries = $q("SELECT COALESCE(dl.country, '') AS country, COUNT(DISTINCT " . self::EVENT . ') AS events '
            . 'FROM ' . $dl . ' dl' . $r['where'] . ' GROUP BY COALESCE(dl.country, \'\') ORDER BY events DESC');

        // Statistik-Angaben
        $sv = self::range($shareId, $from, $to, 's');
        $surveyRows = rex_sql::factory()->getArray(
            'SELECT s.id, s.answers, s.skipped, s.country, s.createdate FROM ' . rex::getTable('klxm_restricted_file_share_survey') . ' s' . $sv['where'] . ' ORDER BY s.id DESC',
            $sv['params'],
        );
        $answers = [];
        $answered = 0;
        foreach ($surveyRows as $row) {
            $data = json_decode((string) ($row['answers'] ?? ''), true);
            if (!is_array($data) || $data === []) {
                continue;
            }
            ++$answered;
            foreach ($data as $question => $value) {
                $answers[(string) $question][(string) $value] = ($answers[(string) $question][(string) $value] ?? 0) + 1;
            }
        }
        foreach ($answers as &$values) {
            arsort($values);
        }
        unset($values);

        // Downloads je Antwort der ersten Auswahlfrage – wer lädt was
        $byAnswer = $q('SELECT s.answers, COUNT(DISTINCT ' . self::EVENT . ') AS events FROM ' . $dl . ' dl '
            . 'JOIN ' . rex::getTable('klxm_restricted_file_share_survey') . ' s ON s.id = dl.survey_id' . $r['where'] . ' GROUP BY s.answers');

        return [
            'totals' => $totals,
            'files' => $files,
            'days' => $days,
            'weekdays' => $weekdays,
            'hours' => $hours,
            'countries' => $countries,
            'survey_total' => count($surveyRows),
            'survey_answered' => $answered,
            'answers' => $answers,
            'events_by_answers' => $byAnswer,
        ];
    }

    public static function render(int $shareId, string $from = '', string $to = ''): string
    {
        $d = self::collect($shareId, $from, $to);
        $t = $d['totals'];
        $events = (int) ($t['events'] ?? 0);
        $zip = (int) ($t['zip_events'] ?? 0);

        $html = '<section class="panel panel-default klxm-stats">';
        $html .= '<header class="panel-heading"><h3 class="panel-title"><i class="rex-icon fa-bar-chart" aria-hidden="true"></i> Auswertung der Freigabe</h3></header>';
        $html .= '<div class="panel-body">';

        $tiles = [
            ['Downloads', $events, 'Vorgänge – ein ZIP zählt einmal'],
            ['davon einzeln', $events - $zip, 'Einzeldateien'],
            ['davon ZIP', $zip, 'ZIP-Downloads'],
            ['Dateien geladen', (int) ($t['files'] ?? 0), 'einzeln oder im ZIP'],
            ['verschiedene Dateien', (int) ($t['unique_files'] ?? 0), ''],
            ['Statistik-Angaben', (int) $d['survey_answered'], $d['survey_total'] > 0 ? 'von ' . $d['survey_total'] . ' gefragten Besuchern' : 'nicht abgefragt'],
        ];
        $html .= '<div class="klxm-stats-tiles">';
        foreach ($tiles as [$label, $value, $note]) {
            $html .= '<div class="klxm-stats-tile"><span class="klxm-stats-value">' . number_format((int) $value, 0, ',', '.') . '</span><span class="klxm-stats-label">' . $label . '</span>'
                . ($note !== '' ? '<span class="klxm-stats-note">' . htmlspecialchars($note) . '</span>' : '') . '</div>';
        }
        $html .= '</div>';
        if (($t['first_download'] ?? null) !== null) {
            $html .= '<p class="help-block">Zeitraum der Downloads: ' . self::date((string) $t['first_download']) . ' bis ' . self::date((string) $t['last_download']) . '</p>';
        }

        if ($events === 0 && $d['survey_total'] === 0) {
            return $html . '<p>Noch keine Downloads im gewählten Zeitraum.</p></div></section>';
        }

        $html .= '<div class="row">';
        // Dateien
        $html .= '<div class="col-lg-7"><h4>Dateien</h4><table class="table table-condensed klxm-stats-table"><thead><tr><th>Datei</th><th class="text-right">einzeln</th><th class="text-right">im ZIP</th><th class="text-right">gesamt</th><th>zuletzt</th></tr></thead><tbody>';
        foreach ($d['files'] as $file) {
            $title = trim((string) ($file['title'] ?? ''));
            $html .= '<tr><td>' . htmlspecialchars($title !== '' ? $title : (string) $file['filename']) . '<br><small class="text-muted">' . htmlspecialchars((string) $file['filename']) . '</small></td>'
                . '<td class="text-right">' . (int) $file['single'] . '</td><td class="text-right">' . (int) $file['in_zip'] . '</td><td class="text-right"><strong>' . (int) $file['total'] . '</strong></td><td>' . self::date((string) $file['last']) . '</td></tr>';
        }
        $html .= '</tbody></table></div>';

        // Länder
        $countryRows = [];
        foreach ($d['countries'] as $row) {
            $code = (string) $row['country'];
            $countryRows[$code !== '' ? self::countryName($code) : 'nicht ermittelbar'] = (int) $row['events'];
        }
        $html .= '<div class="col-lg-5"><h4>Länder</h4>' . self::bars($countryRows)
            . '<p class="help-block">Nur wenn der Server das Land mitliefert (z. B. Cloudflare, GeoIP). IP-Adressen werden nicht gespeichert. Genauer: eine Frage „Region“ in den Statistik-Angaben.</p></div>';
        $html .= '</div>';

        // Verlauf
        $dayRows = [];
        foreach (array_reverse($d['days']) as $row) {
            $dayRows[self::date((string) $row['day'])] = (int) $row['events'];
        }
        $weekdayRows = array_fill_keys(['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'], 0);
        foreach ($d['weekdays'] as $row) {
            $weekdayRows[self::WEEKDAYS[(int) $row['wd']] ?? '?'] = (int) $row['events'];
        }
        $hourRows = [];
        foreach (range(0, 23, 3) as $h) {
            $hourRows[sprintf('%02d–%02d Uhr', $h, $h + 3)] = 0;
        }
        foreach ($d['hours'] as $row) {
            $h = (int) $row['h'] - ((int) $row['h'] % 3);
            $hourRows[sprintf('%02d–%02d Uhr', $h, $h + 3)] += (int) $row['events'];
        }
        $html .= '<div class="row">';
        $html .= '<div class="col-md-4"><h4>Verlauf (Tage)</h4>' . self::bars($dayRows) . '</div>';
        $html .= '<div class="col-md-4"><h4>Wochentag</h4>' . self::bars($weekdayRows) . '</div>';
        $html .= '<div class="col-md-4"><h4>Uhrzeit</h4>' . self::bars($hourRows) . '</div>';
        $html .= '</div>';

        // Statistik-Angaben
        if ($d['answers'] !== []) {
            $html .= '<h4>Statistik-Angaben</h4><div class="row">';
            foreach ($d['answers'] as $question => $values) {
                $isFreeText = count($values) > 12 || max($values) === 1 && count($values) > 5;
                $html .= '<div class="col-md-6"><h5 class="klxm-stats-question">' . htmlspecialchars($question) . '</h5>';
                if ($isFreeText) {
                    $html .= '<ul class="klxm-stats-freetext">';
                    foreach (array_slice(array_keys($values), 0, 15) as $value) {
                        $html .= '<li>' . htmlspecialchars((string) $value) . '</li>';
                    }
                    $html .= '</ul>';
                } else {
                    $html .= self::bars($values);
                }
                $html .= '</div>';
            }
            $html .= '</div>';

            // Downloads nach Angaben (nur Auswahlfragen): wer lädt wie viel
            $byQuestion = [];
            foreach ($d['events_by_answers'] as $row) {
                foreach ((array) json_decode((string) ($row['answers'] ?? ''), true) as $question => $value) {
                    if (isset($d['answers'][$question]) && count($d['answers'][$question]) <= 12) {
                        $byQuestion[$question][(string) $value] = ($byQuestion[$question][(string) $value] ?? 0) + (int) $row['events'];
                    }
                }
            }
            if ($byQuestion !== []) {
                $html .= '<h4>Downloads nach Angaben</h4><div class="row">';
                foreach ($byQuestion as $question => $values) {
                    arsort($values);
                    $html .= '<div class="col-md-6"><h5 class="klxm-stats-question">' . htmlspecialchars($question) . '</h5>' . self::bars($values) . '</div>';
                }
                $html .= '</div>';
            }
        }

        return $html . '</div></section>';
    }

    /** @param array<string, int> $rows */
    private static function bars(array $rows): string
    {
        if ($rows === [] || max($rows) === 0) {
            return '<p class="text-muted">Keine Daten.</p>';
        }
        $max = max($rows);
        $html = '<div class="klxm-stats-bars">';
        foreach ($rows as $label => $value) {
            $width = $max > 0 ? round($value / $max * 100, 1) : 0;
            $html .= '<div class="klxm-stats-bar"><span class="klxm-stats-bar-label">' . htmlspecialchars((string) $label) . '</span>'
                . '<span class="klxm-stats-bar-track"><span class="klxm-stats-bar-fill" style="width:' . $width . '%"></span></span>'
                . '<span class="klxm-stats-bar-value">' . $value . '</span></div>';
        }

        return $html . '</div>';
    }

    private static function date(string $value): string
    {
        $ts = strtotime($value);

        return $ts ? date('d.m.Y', $ts) : '';
    }

    private static function countryName(string $code): string
    {
        if (class_exists(\Locale::class)) {
            $name = \Locale::getDisplayRegion('-' . $code, 'de');
            if (is_string($name) && $name !== '' && $name !== $code) {
                return $name;
            }
        }

        return $code;
    }

    /** CSV der Statistik-Angaben einer Freigabe (eine Zeile je Besucher, eine Spalte je Frage) */
    public static function surveyCsv(int $shareId, string $from = '', string $to = ''): string
    {
        $sv = self::range($shareId, $from, $to, 's');
        $rows = rex_sql::factory()->getArray(
            'SELECT s.id, s.answers, s.skipped, s.country, s.createdate, '
            . '(SELECT COUNT(DISTINCT ' . str_replace('dl.', 'd.', self::EVENT) . ') FROM ' . rex::getTable('klxm_restricted_file_share_download') . ' d WHERE d.survey_id = s.id) AS downloads '
            . 'FROM ' . rex::getTable('klxm_restricted_file_share_survey') . ' s' . $sv['where'] . ' ORDER BY s.id',
            $sv['params'],
        );
        $questions = [];
        foreach ($rows as $row) {
            foreach (array_keys((array) json_decode((string) ($row['answers'] ?? ''), true)) as $question) {
                $questions[(string) $question] = true;
            }
        }
        $out = fopen('php://temp', 'w+');
        fputcsv($out, array_merge(['id', 'datum', 'land', 'uebersprungen', 'downloads'], array_keys($questions)), ';', '"', '\\');
        foreach ($rows as $row) {
            $data = (array) json_decode((string) ($row['answers'] ?? ''), true);
            $line = [(string) $row['id'], (string) $row['createdate'], (string) ($row['country'] ?? ''), (int) $row['skipped'] === 1 ? 'ja' : 'nein', (string) $row['downloads']];
            foreach (array_keys($questions) as $question) {
                $line[] = (string) ($data[$question] ?? '');
            }
            fputcsv($out, $line, ';', '"', '\\');
        }
        rewind($out);

        return "\xEF\xBB\xBF" . stream_get_contents($out);
    }
}
