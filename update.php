<?php

declare(strict_types=1);

// Spalten, die nach der Erstinstallation dazugekommen sind (install.php legt sie bei Neuinstallation an)
rex_sql_table::get(rex::getTable('klxm_restricted_file_share'))
    ->ensureColumn(new rex_sql_column('legal_imprint', 'varchar(255)', true))
    ->ensureColumn(new rex_sql_column('legal_privacy', 'varchar(255)', true))
    ->ensureColumn(new rex_sql_column('legal_terms', 'varchar(255)', true))
    ->ensureColumn(new rex_sql_column('legal_terms_required', 'tinyint(1)', false, '0'))
    ->alter();

// Media-Manager-Typ für den geschützten Direktzugriff, .htaccess-Block auf neuen Stand
require_once __DIR__ . '/lib/Restricted/Media/DirectAccessGuard.php';
\KLXM\Restricted\Media\DirectAccessGuard::ensureMediaType();
