<?php

declare(strict_types=1);

namespace KLXM\Restricted;

use KLXM\Restricted\Backend\Ui;
use KLXM\Restricted\Media\CategoryProtection;
use rex;
use rex_csrf_token;
use rex_media_category;
use rex_request;
use rex_sql;
use rex_url;
use rex_view;

/*
 * Geschützte Ordner: alle Medienordner mit eigener Regel, Ordner schützen und Schutz aufheben –
 * dasselbe wie im Dreipunkt-Menü von mediaplace, auch ohne mediaplace nutzbar.
 */

$csrf = rex_csrf_token::factory('klxm_restricted_folders');
$message = '';

$folderPath = static function (rex_media_category $category): string {
    $names = [];
    foreach ($category->getPathAsArray() as $ancestorId) {
        $ancestor = rex_media_category::get((int) $ancestorId);
        if ($ancestor !== null) {
            $names[] = $ancestor->getName();
        }
    }
    $names[] = $category->getName();

    return implode(' / ', $names);
};

if (rex_request::post('folder_action', 'string', '') !== '') {
    $categoryId = rex_request::post('category_id', 'int', 0);
    $category = rex_media_category::get($categoryId);
    if (!$csrf->isValid()) {
        $message = rex_view::error('Aktion abgelehnt (ungültiger CSRF-Token).');
    } elseif ($category === null || !CategoryProtection::canManage($categoryId)) {
        $message = rex_view::error('Keine Berechtigung für diesen Ordner.');
    } elseif (rex_request::post('folder_action', 'string') === 'protect') {
        if (CategoryProtection::isProtected($categoryId)) {
            $message = rex_view::info('„' . rex_escape($category->getName()) . '“ ist bereits geschützt.');
        } else {
            CategoryProtection::setRoles($categoryId, [PermissionManager::ROLE_SHARE_ONLY]);
            $message = rex_view::success('„' . rex_escape($category->getName()) . '“ ist jetzt geschützt – Dateien nur noch über Freigabe-Links erreichbar.');
        }
    } elseif (rex_request::post('folder_action', 'string') === 'unprotect') {
        CategoryProtection::setRoles($categoryId, []);
        $message = CategoryProtection::isProtected($categoryId)
            ? rex_view::info('Eigene Regel entfernt – „' . rex_escape($category->getName()) . '“ bleibt durch einen übergeordneten Ordner geschützt.')
            : rex_view::success('Schutz für „' . rex_escape($category->getName()) . '“ aufgehoben.');
    }
}

echo Ui::hero(
    'Geschützte Ordner',
    'Dateien darin sind auf der Website nicht frei erreichbar. Nur aus diesen Ordnern kann geteilt werden.',
    Ui::icon('fa-folder', 'violet'),
);
echo $message;

// Ordner mit eigener Regel
$ids = array_map(static fn (array $row): int => (int) $row['item_id'], rex_sql::factory()->getArray(
    'SELECT DISTINCT item_id FROM ' . rex::getTable('klxm_restricted_matrix') . ' WHERE item_type = ?',
    ['media_category'],
));
$rows = [];
foreach ($ids as $id) {
    $category = rex_media_category::get($id);
    if ($category === null || !Media\SharePermission::canAccessCategory($id)) {
        continue;
    }
    $rows[$folderPath($category)] = $category;
}
ksort($rows, SORT_NATURAL | SORT_FLAG_CASE);

$tableRows = '';
foreach ($rows as $path => $category) {
    $id = $category->getId();
    $protected = CategoryProtection::isProtected($id);
    $roles = PermissionManager::roleNames(CategoryProtection::ownRoles($id));
    $shares = CategoryProtection::activeSharesInTree($id);
    $canManage = CategoryProtection::canManage($id);
    $actions = '';
    if ($canManage) {
        $actions .= '<a class="btn btn-default btn-xs" href="' . rex_url::backendPage('klxm_restricted/folders', ['category_id' => $id]) . '"><i class="rex-icon fa-sliders"></i> Zugriff einstellen</a> ';
        $confirm = 'Schutz für „' . $category->getName() . '“ aufheben? Die Dateien sind danach für alle erreichbar.' . ($shares > 0 ? ' ' . $shares . ' aktive Freigabe(n) betroffen.' : '');
        $actions .= '<form method="post" style="display:inline" onsubmit="return confirm(' . rex_escape(json_encode($confirm, JSON_UNESCAPED_UNICODE), 'html_attr') . ')">'
            . '<input type="hidden" name="_csrf_token" value="' . rex_escape($csrf->getValue()) . '">'
            . '<input type="hidden" name="folder_action" value="unprotect"><input type="hidden" name="category_id" value="' . $id . '">'
            . '<button class="btn btn-default btn-xs" type="submit"><i class="rex-icon fa-unlock"></i> Regel entfernen</button></form>';
    }
    $tableRows .= '<tr><td><i class="rex-icon ' . ($protected ? 'fa-lock' : 'fa-unlock') . '" aria-hidden="true"></i> ' . rex_escape($path) . '</td>'
        . '<td>' . ($protected ? '<span class="kx-chip kx-chip--ok">geschützt</span>' : '<span class="kx-chip kx-chip--warn">Ausnahme: öffentlich</span>') . '</td>'
        . '<td>' . rex_escape(implode(', ', $roles)) . '</td>'
        . '<td class="kx-num">' . $shares . '</td>'
        . '<td style="text-align:right;white-space:nowrap">' . $actions . '</td></tr>';
}

$body = $tableRows === ''
    ? '<p class="kx-tile-text">Noch kein Ordner geschützt. Wählt unten einen Ordner aus – oder in MediaPlace über ⋮ am Ordner → Ordner schützen.</p>'
    : '<table class="kx-table"><thead><tr><th>Ordner</th><th>Status</th><th>nur für</th><th class="kx-num">aktive Freigaben</th><th></th></tr></thead><tbody>' . $tableRows . '</tbody></table>';
echo '<div class="kx-tiles">' . Ui::tile('Ordner mit eigener Regel', Ui::icon('fa-lock', 'violet'), $body, '<span class="kx-muted">Unterordner übernehmen die Regel, solange sie keine eigene haben.</span>', 'kx-tile--wide') . '</div>';

// Ordner schützen
$options = '';
$buildOptions = static function (array $categories, int $level) use (&$buildOptions, &$options): void {
    foreach ($categories as $category) {
        if (!$category instanceof rex_media_category) {
            continue;
        }
        $id = $category->getId();
        if (Media\SharePermission::canAccessCategory($id)) {
            $protected = CategoryProtection::isProtected($id);
            $options .= '<option value="' . $id . '"' . ($protected || !CategoryProtection::canManage($id) ? ' disabled' : '') . '>'
                . str_repeat('  ', $level) . rex_escape($category->getName()) . ($protected ? ' (geschützt)' : '') . '</option>';
        }
        $buildOptions($category->getChildren(), $level + 1);
    }
};
$buildOptions(rex_media_category::getRootCategories(), 0);
if (!preg_match('/<option value="\\d+">/', $options)) {
    $form = '<p class="kx-tile-text">Alle Ordner, auf die ihr Zugriff habt, sind bereits geschützt. Neue Ordner legt ihr in MediaPlace oder im Medienpool an.</p>';
    echo '<div class="kx-tiles">' . Ui::tile('Ordner schützen', Ui::icon('fa-plus', 'ok'), $form, '', 'kx-tile--wide') . '</div>';

    return;
}
$form = '<form method="post" class="form-inline">'
    . '<input type="hidden" name="_csrf_token" value="' . rex_escape($csrf->getValue()) . '">'
    . '<input type="hidden" name="folder_action" value="protect">'
    . '<select name="category_id" class="form-control" style="min-width:280px;white-space:pre" required><option value="">Ordner wählen …</option>' . $options . '</select> '
    . '<button type="submit" class="btn btn-primary"><i class="rex-icon fa-lock"></i> Ordner schützen</button></form>'
    . '<p class="kx-tile-text">Der Ordner ist danach auf der Website für niemanden mehr direkt erreichbar – nur über Freigabe-Links. Bilder daraus erscheinen nicht mehr auf der Website.</p>';
echo '<div class="kx-tiles">' . Ui::tile('Ordner schützen', Ui::icon('fa-plus', 'ok'), $form, '', 'kx-tile--wide') . '</div>';
