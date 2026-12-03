<?php

declare(strict_types=1);

namespace KLXM\Restricted;

use KLXM\Restricted\Media\BoardShareService;
use rex;
use rex_addon;
use rex_csrf_token;
use rex_media;
use rex_request;
use rex_url;
use rex_view;

/*
 * Schnell teilen: Link (optional mit Passwort und Ablauf) für Dateien aus mediaplace – ohne Ausgabeseite.
 * Aufruf: ?page=mediapool/klxm_restricted_quick_share&files=a.pdf,b.jpg  bzw. &share_id=ID zum Ändern.
 */

$user = rex::requireUser();
if (!$user->isAdmin() && !$user->hasPerm('klxm_restricted[share]')) {
    echo rex_view::error('Keine Berechtigung für Dateifreigaben.');
    return;
}

$addon = rex_addon::get('klxm_restricted');
rex_view::addJsFile($addon->getAssetsUrl('share-links.js'));
$csrf = rex_csrf_token::factory('klxm_restricted_quick_share');
$listUrl = rex_url::backendPage('mediapool/klxm_restricted_file_share');
$settingsUrl = rex_url::backendPage('klxm_restricted/settings');

$shareId = rex_request('share_id', 'int', 0);
$share = $shareId > 0 ? BoardShareService::getShareById($shareId) : null;
if ($share !== null && ($share['share_mode'] ?? '') !== BoardShareService::QUICK_MODE) {
    $share = null;
}

$files = [];
if ($share !== null) {
    $files = BoardShareService::filesOfShare($share);
} else {
    foreach (explode(',', rex_request('files', 'string', '')) as $file) {
        $file = trim($file);
        if ($file !== '' && basename($file) === $file && rex_media::get($file)) {
            $files[] = $file;
        }
    }
    $files = array_values(array_unique($files));
}

// Nur Dateien aus geschützten Ordnern, auf die der Benutzer im Medienpool Zugriff hat
$deniedFiles = [];
$unprotectedFiles = [];
if ($share === null) {
    $split = Media\SharePermission::split($files);
    $files = $split['allowed'];
    $unprotectedFiles = $split['unprotected'];
    $deniedFiles = array_values(array_diff($split['denied'], $unprotectedFiles));
}

$expiryChoices = ['7' => '7 Tage', '30' => '30 Tage', '90' => '90 Tage', '0' => 'unbegrenzt'];
$created = null;
$message = '';

if (rex_request::post('quick_share_save', 'int', 0) === 1) {
    if (!$csrf->isValid()) {
        $message = rex_view::error('Aktion abgelehnt (ungültiger CSRF-Token).');
    } else {
        $title = trim(rex_request::post('title', 'string', ''));
        $password = rex_request::post('password', 'string', '');
        $days = rex_request::post('expiry_days', 'string', '30');
        $expiresAt = array_key_exists($days, $expiryChoices) && $days !== '0' ? date('Y-m-d H:i:s', strtotime('+' . (int) $days . ' days')) : null;
        $allowZip = rex_request::post('allow_zip', 'int', 0) === 1;
        $note = mb_substr(trim(rex_request::post('note', 'string', '')), 0, 1000);
        if ($share !== null) {
            $keepExpiry = $days === 'keep';
            BoardShareService::updateQuickShare(
                (int) $share['id'],
                $title,
                $password,
                rex_request::post('clear_password', 'int', 0) === 1,
                $keepExpiry ? (($share['expires_at'] ?? null) ?: null) : $expiresAt,
                $allowZip,
                rex_request::post('active', 'int', 0) === 1,
                $note,
            );
            $share = BoardShareService::getShareById((int) $share['id']);
            $message = rex_view::success('Schnell-Link gespeichert.');
        } elseif ($files === []) {
            $message = rex_view::error('Keine gültigen Dateien gewählt.');
        } else {
            $created = BoardShareService::createQuickShare($files, $title, $password, $expiresAt, $allowZip, $user->getLogin(), $note);
            $share = BoardShareService::getShareById($created['id']);
        }
    }
}

echo '<div class="klxm-share-form klxm-quick">';
echo '<div class="klxm-share-head"><a class="btn btn-default btn-sm" href="' . $listUrl . '"><i class="rex-icon fa-list" aria-hidden="true"></i> Alle Freigaben</a>';
echo '<h2 class="klxm-share-title">' . ($share !== null && $created === null ? 'Schnell-Link bearbeiten' : 'Schnell teilen') . '</h2></div>';
echo $message;
if ($unprotectedFiles !== []) {
    echo rex_view::warning('Nicht übernommen – aus ungeschützten Ordnern kann nicht geteilt werden: ' . htmlspecialchars(implode(', ', $unprotectedFiles))
        . '<br>Diese Dateien sind ohnehin für alle erreichbar. Zum Teilen den Ordner in MediaPlace über ⋮ → <strong>Ordner schützen</strong> schützen.');
}
if ($deniedFiles !== []) {
    echo rex_view::warning('Nicht übernommen – kein Zugriff auf die Medienkategorie: ' . htmlspecialchars(implode(', ', $deniedFiles)));
}

$legalMissing = [];
foreach (['imprint' => 'Impressum', 'privacy' => 'Datenschutz'] as $key => $label) {
    if (BoardShareService::centralLegalTarget($key) === '') {
        $legalMissing[] = $label;
    }
}
if ($legalMissing !== []) {
    echo rex_view::warning('Für die Seite der Empfänger ist noch kein ' . implode(' und kein ', $legalMissing) . ' hinterlegt – unter <a href="' . $settingsUrl . '">Einstellungen → Rechtliches für Freigaben</a>.');
}

// Erstellt: Link groß, mit Kopieren und Öffnen
$token = $share !== null ? trim((string) ($share['token_plain'] ?? '')) : '';
if ($share !== null && $token !== '') {
    $url = BoardShareService::quickShareUrl($token);
    echo '<section class="panel ' . ($created !== null ? 'panel-success' : 'panel-default') . ' klxm-share-created"><header class="panel-heading"><h3 class="panel-title">'
        . ($created !== null ? '<i class="rex-icon fa-check" aria-hidden="true"></i> Link erstellt' : '<i class="rex-icon fa-link" aria-hidden="true"></i> Link') . '</h3></header><div class="panel-body">';
    echo '<div class="input-group"><input id="klxm-quick-link" class="form-control" type="text" readonly value="' . htmlspecialchars($url) . '" onfocus="this.select()">';
    echo '<span class="input-group-btn"><button type="button" class="btn btn-primary klxm-copy-share-link" data-link="' . htmlspecialchars($url) . '"><i class="rex-icon fa-clipboard" aria-hidden="true"></i> Link kopieren</button>';
    echo '<a class="btn btn-default" href="' . htmlspecialchars($url) . '" target="_blank" rel="noopener"><i class="rex-icon fa-external-link" aria-hidden="true"></i> Öffnen</a></span></div>';
    $facts = [];
    $facts[] = (string) ($share['password_hash'] ?? '') !== '' ? '<i class="rex-icon fa-lock"></i> mit Passwort' : '<i class="rex-icon fa-unlock"></i> ohne Passwort';
    $facts[] = ($share['expires_at'] ?? null) ? 'gültig bis ' . date('d.m.Y', (int) strtotime((string) $share['expires_at'])) : 'ohne Ablauf';
    $facts[] = (int) ($share['status'] ?? 0) === 1 ? 'aktiv' : '<strong>deaktiviert</strong>';
    echo '<p class="help-block">' . implode(' · ', $facts) . '. Das Passwort gebt ihr getrennt weiter (z. B. telefonisch).</p>';
    echo '</div></section>';
}

// Formular
echo '<form method="post"' . ($share !== null ? ' action="' . rex_url::backendPage('mediapool/klxm_restricted_quick_share', ['share_id' => (int) $share['id']]) . '"' : '') . '>';
echo '<input type="hidden" name="_csrf_token" value="' . htmlspecialchars($csrf->getValue()) . '">';
echo '<input type="hidden" name="quick_share_save" value="1">';

echo '<section class="panel panel-default klxm-share-section"><header class="panel-heading"><h3 class="panel-title"><i class="rex-icon fa-files-o" aria-hidden="true"></i> Dateien (' . count($files) . ')</h3></header><div class="panel-body">';
if ($files === []) {
    echo '<p>Keine Dateien gewählt. In mediaplace Dateien aus einem <strong>geschützten Ordner</strong> auswählen und <strong>Schnell teilen</strong> wählen.</p>';
} else {
    echo '<ul class="klxm-quick-files">';
    foreach ($files as $file) {
        $media = rex_media::get($file);
        $label = $media && trim((string) $media->getTitle()) !== '' ? (string) $media->getTitle() : $file;
        echo '<li><i class="rex-icon fa-file-o" aria-hidden="true"></i> ' . htmlspecialchars($label) . ' <small class="text-muted">' . htmlspecialchars($file) . '</small></li>';
    }
    echo '</ul>';
    if ($share !== null) {
        echo '<p class="help-block">Dateien ändern: als vollständige Freigabe unter <a href="' . $listUrl . '">Alle Freigaben</a> neu anlegen.</p>';
    }
}
echo '</div></section>';

if ($files !== [] && ($created === null || $share !== null)) {
    $currentTitle = $share !== null ? (string) ($share['title'] ?? '') : '';
    echo '<section class="panel panel-default klxm-share-section"><header class="panel-heading"><h3 class="panel-title"><i class="rex-icon fa-shield" aria-hidden="true"></i> Link</h3></header><div class="panel-body">';
    echo '<div class="row">';
    echo '<div class="col-md-6"><div class="form-group"><label for="title">Titel für die Empfänger</label><input id="title" class="form-control" type="text" name="title" maxlength="191" placeholder="z. B. Unterlagen zum Termin" value="' . htmlspecialchars($currentTitle) . '"></div></div>';
    echo '<div class="col-md-3"><div class="form-group"><label for="password">Passwort <small class="text-muted">optional</small></label><input id="password" class="form-control" type="text" name="password" autocomplete="off"'
        . ($share !== null && (string) ($share['password_hash'] ?? '') !== '' ? ' placeholder="leer = unverändert"' : '') . '>';
    if ($share !== null && (string) ($share['password_hash'] ?? '') !== '') {
        echo '<div class="checkbox"><label><input type="checkbox" name="clear_password" value="1"> Passwort entfernen</label></div>';
    }
    echo '</div></div>';
    echo '<div class="col-md-3"><div class="form-group"><label for="expiry_days">Gültig</label><select id="expiry_days" class="form-control" name="expiry_days">';
    if ($share !== null) {
        echo '<option value="keep" selected>' . (($share['expires_at'] ?? null) ? 'bis ' . date('d.m.Y', (int) strtotime((string) $share['expires_at'])) . ' (unverändert)' : 'unbegrenzt (unverändert)') . '</option>';
    }
    foreach ($expiryChoices as $value => $label) {
        echo '<option value="' . $value . '"' . ($share === null && $value === '30' ? ' selected' : '') . '>' . ($share !== null && $value !== '0' ? 'ab heute ' : '') . $label . '</option>';
    }
    echo '</select></div></div>';
    echo '</div>';
    echo '<div class="form-group"><label for="note">Kurzer Hinweis für die Empfänger <small class="text-muted">optional</small></label>'
        . '<textarea id="note" class="form-control" name="note" rows="2" maxlength="1000" placeholder="z. B. Hier die Unterlagen zu unserem Gespräch. Viele Grüße">' . htmlspecialchars($share !== null ? (string) ($share['description'] ?? '') : '') . '</textarea></div>';
    $zipChecked = $share !== null ? (int) ($share['allow_zip'] ?? 0) === 1 : true;
    if (count($files) > 1) {
        echo '<div class="checkbox"><label><input type="checkbox" name="allow_zip" value="1"' . ($zipChecked ? ' checked' : '') . '> „Alle als ZIP herunterladen“ anbieten</label></div>';
    } else {
        echo '<input type="hidden" name="allow_zip" value="' . ($zipChecked ? '1' : '0') . '">';
    }
    if ($share !== null) {
        echo '<div class="checkbox"><label><input type="checkbox" name="active" value="1"' . ((int) ($share['status'] ?? 0) === 1 ? ' checked' : '') . '> Link aktiv</label></div>';
    }
    echo '<p class="help-block">Die Empfänger sehen eine schlichte Seite mit den Dateien, darunter Impressum und Datenschutz aus den Einstellungen. Downloads erscheinen in der Medienstatistik.</p>';
    echo '</div></section>';
    echo '<div class="klxm-share-actions"><button type="submit" class="btn btn-save">' . ($share !== null ? 'Speichern' : 'Link erstellen') . '</button> <a class="btn btn-default" href="' . $listUrl . '">Abbrechen</a></div>';
}
echo '</form>';
echo '</div>';
