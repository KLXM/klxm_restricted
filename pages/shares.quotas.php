<?php

declare(strict_types=1);

namespace KLXM\Restricted;

use KLXM\Restricted\Media\BoardShareService;
use KLXM\Restricted\Media\FileQuota;
use KLXM\Restricted\Media\SharePermission;
use rex;
use rex_csrf_token;
use rex_fragment;
use rex_media;
use rex_url;
use rex_var_media;
use rex_view;

/*
 * Download-Kontingente je Datei: wie oft eine Datei insgesamt geladen werden darf – über alle Freigaben,
 * Dateien in ZIPs zählen mit. Gepflegt wird hier oder direkt im Detailfenster von mediaplace.
 */

rex::requireUser();
if (!SharePermission::canShare()) {
    echo rex_view::error('Keine Berechtigung.');
    return;
}

$csrf = rex_csrf_token::factory('klxm_restricted_file_quota_page');
$func = rex_request('func', 'string', '');

if ($func !== '') {
    $file = trim(rex_request('file', 'string', ''));
    if (!$csrf->isValid()) {
        echo rex_view::error('Sicherheits-Token ungültig. Bitte erneut versuchen.');
    } elseif ($file === '' || rex_media::get($file) === null) {
        echo rex_view::warning('Bitte eine Datei aus dem Medienpool wählen.');
    } elseif (SharePermission::reason($file) === 'access') {
        echo rex_view::error('Kein Zugriff auf diese Datei.');
    } elseif ($func === 'save') {
        $max = max(0, rex_request('max', 'int', 0));
        FileQuota::set($file, $max);
        echo rex_view::success($max > 0 ? '„' . rex_escape($file) . '“ darf insgesamt ' . $max . '-mal geladen werden.' : 'Kontingent für „' . rex_escape($file) . '“ entfernt.');
    } elseif ($func === 'reset') {
        FileQuota::reset($file);
        echo rex_view::success('Zähler für „' . rex_escape($file) . '“ zurückgesetzt – das Kontingent gilt ab jetzt neu.');
    } elseif ($func === 'delete') {
        FileQuota::set($file, 0);
        echo rex_view::success('Kontingent für „' . rex_escape($file) . '“ entfernt – die Datei ist wieder unbegrenzt ladbar.');
    }
}

echo '<p class="klxm-share-lead">Ein <strong>Download-Kontingent</strong> legt fest, wie oft eine Datei insgesamt geladen werden darf – '
    . 'über <strong>alle Freigaben</strong> zusammen. Auch Dateien in ZIP-Downloads zählen mit. Ist das Kontingent ausgeschöpft, '
    . 'wird die Datei in keiner Freigabe mehr angeboten. Am einfachsten legt ihr es direkt in <strong>mediaplace</strong> fest: '
    . 'Datei öffnen → Bereich <em>Freigaben</em> → <em>Download-Kontingent</em>.</p>';

// Neues Kontingent
$form = '<form method="post" action="' . rex_url::currentBackendPage() . '" class="form-inline">'
    . $csrf->getHiddenField()
    . '<input type="hidden" name="func" value="save">'
    . '<div class="form-group" style="min-width:320px;margin-right:10px">' . rex_var_media::getWidget(1, 'file', '') . '</div> '
    . '<div class="form-group" style="margin-right:10px"><label for="klxm-quota-new-max" class="sr-only">Downloads insgesamt</label>'
    . '<input id="klxm-quota-new-max" class="form-control" type="number" min="1" step="1" name="max" placeholder="z. B. 100" required></div> '
    . '<button type="submit" class="btn btn-save">Kontingent festlegen</button>'
    . '</form>';
$fragment = new rex_fragment();
$fragment->setVar('title', 'Kontingent für eine Datei festlegen', false);
$fragment->setVar('body', $form, false);
echo $fragment->parse('core/page/section.php');

// Liste
$quotas = FileQuota::all();
$counts = FileQuota::counts();
$sharesByFile = BoardShareService::activeSharesByFile();
if ($quotas === []) {
    $body = '<p class="text-muted" style="padding:10px 15px">Noch keine Kontingente. Ohne Kontingent ist eine Datei unbegrenzt ladbar (solange die Freigabe gilt).</p>';
} else {
    uksort($quotas, static fn (string $a, string $b): int => strnatcasecmp($a, $b));
    $body = '<table class="table table-hover"><thead><tr><th>Datei</th><th>Aktive Freigaben</th><th class="text-right">Geladen</th><th class="text-right">Kontingent</th><th>Stand</th><th class="rex-table-action" colspan="3">Aktion</th></tr></thead><tbody>';
    foreach ($quotas as $file => $quota) {
        $count = $counts[$file] ?? 0;
        $remaining = max(0, $quota['max'] - $count);
        $media = rex_media::get($file);
        $title = $media !== null && trim((string) $media->getTitle()) !== '' ? (string) $media->getTitle() : '';
        $shares = array_map(static fn (array $s): string => $s['title'], $sharesByFile[$file] ?? []);
        $status = $remaining === 0
            ? '<span class="label label-danger">ausgeschöpft</span>'
            : '<span class="label label-success">noch ' . $remaining . '</span>';
        if ($quota['counted_from'] !== null) {
            $status .= '<br><small class="text-muted">gezählt ab ' . rex_escape(date('d.m.Y H:i', (int) strtotime($quota['counted_from']))) . '</small>';
        }
        $hidden = $csrf->getHiddenField() . '<input type="hidden" name="file" value="' . rex_escape($file) . '">';
        $body .= '<tr>'
            . '<td>' . ($title !== '' ? '<strong>' . rex_escape($title) . '</strong><br>' : '') . '<small class="text-muted">' . rex_escape($file) . '</small>'
            . ($media === null ? '<br><span class="label label-warning">Datei fehlt</span>' : '') . '</td>'
            . '<td>' . ($shares === [] ? '<span class="text-muted">–</span>' : rex_escape(implode(', ', $shares))) . '</td>'
            . '<td class="text-right">' . $count . '</td>'
            . '<td class="text-right"><form method="post" action="' . rex_url::currentBackendPage() . '" class="form-inline" style="white-space:nowrap">' . $hidden
            . '<input type="hidden" name="func" value="save"><label class="sr-only" for="klxm-q-' . md5($file) . '">Kontingent für ' . rex_escape($file) . '</label>'
            . '<input id="klxm-q-' . md5($file) . '" class="form-control input-sm" type="number" min="0" step="1" name="max" value="' . $quota['max'] . '" style="width:6em"> '
            . '<button class="btn btn-default btn-xs" type="submit">ändern</button></form></td>'
            . '<td>' . $status . '</td>'
            . '<td class="rex-table-action"><form method="post" action="' . rex_url::currentBackendPage() . '">' . $hidden
            . '<input type="hidden" name="func" value="reset"><button class="btn btn-link btn-xs" type="submit" data-confirm="Zähler zurücksetzen? Bisherige Downloads zählen dann nicht mehr zum Kontingent. Die Statistik bleibt erhalten."><i class="rex-icon fa-rotate-left"></i> Zähler zurücksetzen</button></form></td>'
            . '<td class="rex-table-action"><form method="post" action="' . rex_url::currentBackendPage() . '">' . $hidden
            . '<input type="hidden" name="func" value="delete"><button class="btn btn-link btn-xs" type="submit" data-confirm="Kontingent entfernen? Die Datei ist dann wieder unbegrenzt ladbar."><i class="rex-icon rex-icon-delete"></i> entfernen</button></form></td>'
            . '</tr>';
    }
    $body .= '</tbody></table>';
}
$fragment = new rex_fragment();
$fragment->setVar('title', 'Dateien mit Kontingent', false);
$fragment->setVar('content', $body, false);
echo $fragment->parse('core/page/section.php');
