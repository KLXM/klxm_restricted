<?php

declare(strict_types=1);

namespace KLXM\Restricted;

use KLXM\Restricted\Backend\Ui;
use KLXM\Restricted\Media\BoardShareService;
use KLXM\Restricted\Media\CategoryProtection;
use KLXM\Restricted\Media\DirectAccessGuard;
use rex;
use rex_addon;
use rex_media_category;
use rex_sql;
use rex_url;

/*
 * Übersicht: Freigaben, Downloads, Anfragen und geschützte Ordner auf einen Blick, dazu die nächsten Schritte.
 */

$user = rex::requireUser();
$isAdmin = $user->isAdmin();
$canShare = Media\SharePermission::canShare();
$canProtect = CategoryProtection::canProtect();
$mediaplace = rex_addon::get('mediaplace')->isAvailable();
$mediaUrl = rex_url::backendPage('mediapool/media');

// Zahlen
$shares = BoardShareService::getShares();
$active = array_values(array_filter($shares, static fn (array $s): bool => (int) ($s['status'] ?? 0) === 1 && !BoardShareService::isExpired($s)));
$activeQuick = count(array_filter($active, static fn (array $s): bool => ($s['share_mode'] ?? '') === BoardShareService::QUICK_MODE));
$expiringSoon = count(array_filter($active, static fn (array $s): bool => ($s['expires_at'] ?? null) && strtotime((string) $s['expires_at']) < time() + 7 * 86400));

$since30 = date('Y-m-d H:i:s', time() - 30 * 86400);
$dlTable = rex::getTable('klxm_restricted_file_share_download');
$downloads30 = (int) rex_sql::factory()->getArray('SELECT COUNT(*) AS c FROM ' . $dlTable . ' WHERE createdate >= ?', [$since30])[0]['c'];
$downloadsAll = (int) rex_sql::factory()->getArray('SELECT COUNT(*) AS c FROM ' . $dlTable)[0]['c'];
$reqTable = rex::getTable('klxm_restricted_file_share_request');
$requests30 = (int) rex_sql::factory()->getArray('SELECT COUNT(*) AS c FROM ' . $reqTable . ' WHERE createdate >= ?', [$since30])[0]['c'];
$requestsOpen = (int) rex_sql::factory()->getArray('SELECT COUNT(*) AS c FROM ' . $reqTable . ' WHERE anonymized_at IS NULL')[0]['c'];

$protectedRoots = [];
foreach (rex_sql::factory()->getArray('SELECT DISTINCT item_id FROM ' . rex::getTable('klxm_restricted_matrix') . ' WHERE item_type = ?', ['media_category']) as $row) {
    $id = (int) $row['item_id'];
    if (rex_media_category::get($id) !== null && CategoryProtection::ownRoles($id) !== [] && CategoryProtection::isProtected($id) && CategoryProtection::sourceId($id) === $id) {
        $protectedRoots[] = $id;
    }
}

// Kopf
$actions = '';
if ($canShare) {
    $actions .= '<a class="btn btn-primary" href="' . rex_url::backendPage('klxm_restricted/shares/list', ['func' => 'new_share']) . '"><i class="rex-icon fa-plus"></i> Freigabe erstellen</a>';
}
$actions .= '<a class="btn btn-default" href="' . $mediaUrl . '"><i class="rex-icon fa-picture-o"></i> ' . ($mediaplace ? 'MediaPlace öffnen' : 'Medienpool öffnen') . '</a>';
echo Ui::hero(
    'Dateien geschützt teilen',
    'Nur aus geschützten Ordnern – nur wer den Link hat, kommt an die Dateien.',
    Ui::icon('fa-lock', 'violet'),
    $actions,
);

// Hinweise, die Handeln verlangen
$notes = [];
if ($protectedRoots === []) {
    $notes[] = 'Noch kein Ordner geschützt – ohne geschützten Ordner kann nicht geteilt werden.'
        . ($mediaplace ? ' In MediaPlace über ⋮ am Ordner → <strong>Ordner schützen</strong>.' : '');
}
if (!DirectAccessGuard::isEnabled()) {
    $notes[] = 'Der Direktzugriff auf <code>/media/</code> ist nicht abgesichert. Prüfen, ob die YRewrite-Regel aktiv ist, oder'
        . ($isAdmin ? ' unter <a href="' . rex_url::backendPage('klxm_restricted/settings/general') . '">Einstellungen</a>' : ' in den Einstellungen')
        . ' „Direktzugriff auf /media/ schützen“ einschalten.';
}
$legalMissing = array_filter(['Impressum' => 'imprint', 'Datenschutz' => 'privacy'], static fn (string $key): bool => BoardShareService::centralLegalTarget($key) === '');
if ($legalMissing !== []) {
    $notes[] = 'Für Empfänger-Seiten fehlt noch: ' . implode(', ', array_keys($legalMissing)) . '.'
        . ($isAdmin ? ' <a href="' . rex_url::backendPage('klxm_restricted/settings/general') . '">Einstellungen → Rechtliches</a>' : '');
}
foreach ($notes as $note) {
    echo \rex_view::warning($note);
}

// Kacheln
$tiles = [];
if ($canShare) {
    $tiles[] = Ui::tile('Aktive Freigaben', Ui::icon('fa-share-alt'),
        '<div class="kx-tile-value">' . count($active) . ' <small>aktiv</small></div>'
        . Ui::facts(['davon Schnell-Links' => $activeQuick, 'laufen in 7 Tagen ab' => $expiringSoon, 'insgesamt angelegt' => count($shares)]),
        '<a href="' . rex_url::backendPage('klxm_restricted/shares/list') . '">Alle Freigaben</a>');
    $tiles[] = Ui::tile('Downloads', Ui::icon('fa-download', 'ok'),
        '<div class="kx-tile-value">' . $downloads30 . ' <small>in 30 Tagen</small></div>'
        . Ui::facts(['insgesamt' => $downloadsAll]),
        '<a href="' . rex_url::backendPage('klxm_restricted/shares/stats') . '">Statistik</a>');
    $tiles[] = Ui::tile('Anfragen', Ui::icon('fa-envelope-o', 'warn'),
        '<div class="kx-tile-value">' . $requests30 . ' <small>in 30 Tagen</small></div>'
        . Ui::facts(['mit persönlichen Daten' => $requestsOpen]),
        '<a href="' . rex_url::backendPage('klxm_restricted/shares/stats') . '">Anfragen ansehen</a>');
}
if ($canProtect || $canShare) {
    $tiles[] = Ui::tile('Geschützte Ordner', Ui::icon('fa-folder', 'violet'),
        '<div class="kx-tile-value">' . count($protectedRoots) . ' <small>' . (count($protectedRoots) === 1 ? 'Ordner' : 'Ordner') . ' mit eigener Regel</small></div>'
        . '<p class="kx-tile-text">Unterordner sind mit geschützt.</p>',
        $canProtect ? '<a href="' . rex_url::backendPage('klxm_restricted/folders') . '">Ordner verwalten</a>' : '');
}
echo '<div class="kx-tiles">' . implode('', $tiles) . '</div>';

// So geht's
echo '<div class="kx-tiles">' . Ui::tile('So geht’s', Ui::icon('fa-lightbulb-o', 'warn'),
    '<ol class="kx-steps">'
    . '<li><strong>Ordner schützen</strong><span>In MediaPlace über ⋮ am Ordner. Das Schloss zeigt: geschützt.</span></li>'
    . '<li><strong>Dateien hineinlegen</strong><span>Hochladen oder verschieben. Auf der Website sind sie dann nicht mehr frei erreichbar.</span></li>'
    . '<li><strong>Teilen</strong><span>Dateien auswählen → Schnell teilen (Link, optional mit Passwort) oder Freigabe mit Seite und Anfrageformular.</span></li>'
    . '</ol>',
    '<a href="' . rex_url::backendPage('klxm_restricted/help/editorial') . '">Handbuch</a>',
    'kx-tile--wide') . '</div>';

// Zuletzt angelegte Freigaben
if ($canShare && $shares !== []) {
    $rows = '';
    foreach (array_slice($shares, 0, 6) as $share) {
        $isQuick = ($share['share_mode'] ?? '') === BoardShareService::QUICK_MODE;
        $state = (int) ($share['status'] ?? 0) !== 1 ? '<span class="kx-chip">inaktiv</span>'
            : (BoardShareService::isExpired($share) ? '<span class="kx-chip kx-chip--warn">abgelaufen</span>' : '<span class="kx-chip kx-chip--ok">aktiv</span>');
        $url = $isQuick
            ? rex_url::backendPage('klxm_restricted/shares/quick', ['share_id' => (int) $share['id']])
            : rex_url::backendPage('klxm_restricted/shares/list', ['func' => 'edit_share', 'share_id' => (int) $share['id']]);
        $title = trim((string) ($share['title'] ?? '')) !== '' ? (string) $share['title'] : 'Freigabe #' . (int) $share['id'];
        $rows .= '<tr><td><a href="' . $url . '">' . rex_escape($title) . '</a></td>'
            . '<td>' . ($isQuick ? 'Schnell-Link' : 'Freigabe') . '</td>'
            . '<td>' . $state . '</td>'
            . '<td>' . (($share['expires_at'] ?? null) ? date('d.m.Y', (int) strtotime((string) $share['expires_at'])) : '<span class="kx-muted">unbegrenzt</span>') . '</td>'
            . '<td class="kx-num">' . (int) ($share['download_count'] ?? 0) . '</td></tr>';
    }
    echo '<div class="kx-tiles">' . Ui::tile('Zuletzt angelegt', Ui::icon('fa-clock-o'),
        '<table class="kx-table"><thead><tr><th>Titel</th><th>Art</th><th>Status</th><th>gültig bis</th><th class="kx-num">Downloads</th></tr></thead><tbody>' . $rows . '</tbody></table>',
        '<a href="' . rex_url::backendPage('klxm_restricted/shares/list') . '">Alle Freigaben</a>',
        'kx-tile--wide') . '</div>';
}
