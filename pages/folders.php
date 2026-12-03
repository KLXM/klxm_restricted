<?php

declare(strict_types=1);

/*
 * Geschützte Ordner: Liste, mit category_id die Einstellungen eines Ordners („Zugriff einstellen“)
 */

if (rex_get('category_id', 'int', 0) > 0) {
    echo '<p><a href="' . rex_url::backendPage('klxm_restricted/folders') . '"><i class="rex-icon fa-arrow-left" aria-hidden="true"></i> Alle geschützten Ordner</a></p>';
    include __DIR__ . '/folders.edit.php';
    return;
}
include __DIR__ . '/folders.list.php';
