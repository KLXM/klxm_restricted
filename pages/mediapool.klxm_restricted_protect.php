<?php

declare(strict_types=1);

namespace KLXM\Restricted;

use KLXM\Restricted\Media\CategoryProtection;
use rex;
use rex_csrf_token;
use rex_media_category;
use rex_request;
use rex_view;

/*
 * Zugriff auf einen Medienordner einstellen – geöffnet aus dem Dreipunkt-Menü von mediaplace („Zugriff einstellen …“).
 * Aufruf: ?page=mediapool/klxm_restricted_protect&category_id=ID
 */

$categoryId = rex_request('category_id', 'int', 0);
$category = rex_media_category::get($categoryId);
if ($category === null || !CategoryProtection::canManage($categoryId)) {
    echo rex_view::error('Keine Berechtigung für diesen Ordner.');
    return;
}

$csrf = rex_csrf_token::factory('klxm_restricted_protect');
$choices = CategoryProtection::roleChoices();
$ownRoles = CategoryProtection::ownRoles($categoryId);
// Bestehende Sonderfälle anzeigen, auch wenn sie hier sonst nicht angeboten werden
if (in_array(PermissionManager::ROLE_GUEST, $ownRoles, true)) {
    $choices[PermissionManager::ROLE_GUEST] = ['name' => 'Nur nicht Angemeldete', 'hint' => 'Schützt nicht: Besucher ohne Anmeldung kommen an die Dateien.'];
}
$message = '';

if (rex_request::post('protect_save', 'int', 0) === 1) {
    if (!$csrf->isValid()) {
        $message = rex_view::error('Aktion abgelehnt (ungültiger CSRF-Token).');
    } else {
        $mode = rex_request::post('mode', 'string', 'inherit');
        $roles = [];
        if ($mode === 'public') {
            $roles = [PermissionManager::ROLE_PUBLIC];
        } elseif ($mode === 'roles') {
            $roles = array_values(array_filter(array_map('intval', rex_request::post('roles', 'array', [])), static fn (int $id): bool => isset($choices[$id])));
            if ($roles === []) {
                $roles = [PermissionManager::ROLE_SHARE_ONLY];
            }
        }
        CategoryProtection::setRoles($categoryId, $roles);
        $ownRoles = CategoryProtection::ownRoles($categoryId);
        $message = rex_view::success('Gespeichert.');
        if (!CategoryProtection::isProtected($categoryId) && CategoryProtection::activeSharesInTree($categoryId) > 0) {
            $message .= rex_view::warning('Achtung: Aktive Freigaben enthalten Dateien aus diesem Ordner. Da der Ordner jetzt nicht mehr geschützt ist, sind diese Dateien auch ohne Link erreichbar, und neue Freigaben daraus sind nicht möglich.');
        }
    }
}

$mode = $ownRoles === [] ? 'inherit' : (in_array(PermissionManager::ROLE_PUBLIC, $ownRoles, true) ? 'public' : 'roles');
$parentId = (int) $category->getParentId();
$parentProtected = $parentId > 0 && CategoryProtection::isProtected($parentId);
$parentSource = $parentProtected ? rex_media_category::get(CategoryProtection::sourceId($parentId)) : null;
$isProtected = CategoryProtection::isProtected($categoryId);
$path = [];
foreach ($category->getPathAsArray() as $ancestorId) {
    $ancestor = rex_media_category::get((int) $ancestorId);
    if ($ancestor !== null) {
        $path[] = $ancestor->getName();
    }
}
$path[] = $category->getName();
$activeShares = CategoryProtection::activeSharesInTree($categoryId);

echo '<div class="klxm-share-form klxm-protect">';
echo '<div class="klxm-share-head"><h2 class="klxm-share-title"><i class="rex-icon fa-folder-o" aria-hidden="true"></i> ' . rex_escape(implode(' / ', $path)) . '</h2></div>';
echo $message;

echo '<section class="panel ' . ($isProtected ? 'panel-success' : 'panel-warning') . ' klxm-share-section"><div class="panel-body">';
if ($isProtected) {
    $roleNames = PermissionManager::roleNames(CategoryProtection::effectiveRoles($categoryId));
    $source = rex_media_category::get(CategoryProtection::sourceId($categoryId));
    echo '<p><strong><i class="rex-icon fa-lock" aria-hidden="true"></i> Geschützt</strong> – auf der Website nur für: ' . rex_escape(implode(', ', $roleNames))
        . ($source !== null && $source->getId() !== $categoryId ? ' <span class="text-muted">(übernommen von „' . rex_escape($source->getName()) . '“)</span>' : '') . '.</p>';
    echo '<p class="help-block">Aus diesem Ordner darf geteilt werden. Freigabe-Links funktionieren immer, egal welche Gruppen hier gewählt sind.</p>';
} else {
    echo '<p><strong><i class="rex-icon fa-unlock" aria-hidden="true"></i> Nicht geschützt</strong> – die Dateien sind für alle über ihre Adresse erreichbar.</p>';
    echo '<p class="help-block">Aus ungeschützten Ordnern kann nicht geteilt werden.</p>';
}
if ($activeShares > 0) {
    echo '<p class="help-block">' . $activeShares . ' aktive Freigabe' . ($activeShares === 1 ? '' : 'n') . ' mit Dateien aus diesem Ordner.</p>';
}
echo '</div></section>';

echo '<form method="post" action="' . \rex_url::backendPage('mediapool/klxm_restricted_protect', ['category_id' => $categoryId]) . '">';
echo '<input type="hidden" name="_csrf_token" value="' . rex_escape($csrf->getValue()) . '">';
echo '<input type="hidden" name="protect_save" value="1">';
echo '<section class="panel panel-default klxm-share-section"><header class="panel-heading"><h3 class="panel-title">Wer darf die Dateien auf der Website öffnen?</h3></header><div class="panel-body">';

$inheritLabel = $parentId === 0
    ? 'Keine eigene Regel – frei zugänglich'
    : 'Wie der übergeordnete Ordner – ' . ($parentProtected ? 'geschützt' . ($parentSource !== null ? ' (durch „' . rex_escape($parentSource->getName()) . '“)' : '') : 'nicht geschützt');
echo '<div class="radio"><label><input type="radio" name="mode" value="inherit"' . ($mode === 'inherit' ? ' checked' : '') . '> ' . $inheritLabel . '</label></div>';
echo '<div class="radio"><label><input type="radio" name="mode" value="roles"' . ($mode === 'roles' ? ' checked' : '') . '> <strong>Geschützt</strong> – nur diese Gruppen:</label></div>';
echo '<div class="klxm-protect-roles">';
foreach ($choices as $roleId => $choice) {
    $checked = in_array($roleId, $ownRoles, true) || ($ownRoles === [] && $roleId === PermissionManager::ROLE_SHARE_ONLY);
    echo '<div class="checkbox"><label><input type="checkbox" name="roles[]" value="' . $roleId . '"' . ($checked ? ' checked' : '') . '> ' . rex_escape($choice['name'])
        . ' <small class="text-muted">' . rex_escape($choice['hint']) . '</small></label></div>';
}
echo '</div>';
if ($parentProtected) {
    echo '<div class="radio"><label><input type="radio" name="mode" value="public"' . ($mode === 'public' ? ' checked' : '') . '> Ausnahme: <strong>öffentlich</strong>, obwohl der übergeordnete Ordner geschützt ist</label></div>';
}
echo '<p class="help-block">Unterordner übernehmen diese Einstellung, solange sie keine eigene haben. Angemeldete Redakteure im Backend sehen immer alles.</p>';
echo '</div></section>';
echo '<div class="klxm-share-actions"><button type="submit" class="btn btn-save">Speichern</button></div>';
echo '</form></div>';
