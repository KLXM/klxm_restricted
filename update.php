<?php

declare(strict_types=1);

// Spalten, die nach der Erstinstallation dazugekommen sind (install.php legt sie bei Neuinstallation an)
rex_sql_table::get(rex::getTable('klxm_restricted_file_share'))
    ->ensureColumn(new rex_sql_column('legal_imprint', 'varchar(255)', true))
    ->ensureColumn(new rex_sql_column('legal_privacy', 'varchar(255)', true))
    ->ensureColumn(new rex_sql_column('legal_terms', 'varchar(255)', true))
    ->ensureColumn(new rex_sql_column('legal_terms_required', 'tinyint(1)', false, '0'))
    ->ensureColumn(new rex_sql_column('survey_enabled', 'tinyint(1)', false, '0'))
    ->ensureColumn(new rex_sql_column('survey_intro', 'text', true))
    ->ensureColumn(new rex_sql_column('survey_questions', 'text', true))
    ->ensureColumn(new rex_sql_column('file_sort', 'varchar(16)', false, 'title'))
    ->ensureColumn(new rex_sql_column('file_order', 'longtext', true))
    ->alter();

rex_sql_table::get(rex::getTable('klxm_restricted_file_share_download'))
    ->ensureColumn(new rex_sql_column('event_key', 'varchar(32)', true))
    ->ensureColumn(new rex_sql_column('country', 'varchar(2)', true))
    ->ensureColumn(new rex_sql_column('survey_id', 'int(10) unsigned', true))
    ->alter();

rex_sql_table::get(rex::getTable('klxm_restricted_file_share_survey'))
    ->ensurePrimaryIdColumn()
    ->ensureColumn(new rex_sql_column('share_id', 'int(10) unsigned'))
    ->ensureColumn(new rex_sql_column('request_id', 'int(10) unsigned', true))
    ->ensureColumn(new rex_sql_column('answers', 'text', true))
    ->ensureColumn(new rex_sql_column('skipped', 'tinyint(1)', false, '0'))
    ->ensureColumn(new rex_sql_column('country', 'varchar(2)', true))
    ->ensureColumn(new rex_sql_column('createdate', 'datetime'))
    ->ensureIndex(new rex_sql_index('idx_klxm_file_share_survey_share', ['share_id']))
    ->ensure();

// Zugangslinks für freigegebene Zugriffsanfragen (auch Gäste): Token nur als Hash, mit Ablauf und Widerruf
rex_sql_table::get(rex::getTable('klxm_restricted_access_token'))
    ->ensurePrimaryIdColumn()
    ->ensureColumn(new rex_sql_column('request_id', 'int(10) unsigned'))
    ->ensureColumn(new rex_sql_column('article_id', 'int(10) unsigned'))
    ->ensureColumn(new rex_sql_column('email', 'varchar(191)', false, ''))
    ->ensureColumn(new rex_sql_column('token_hash', 'varchar(64)'))
    ->ensureColumn(new rex_sql_column('expires_at', 'datetime'))
    ->ensureColumn(new rex_sql_column('status', 'varchar(16)', false, 'active'))
    ->ensureColumn(new rex_sql_column('use_count', 'int(10) unsigned', false, '0'))
    ->ensureColumn(new rex_sql_column('last_used_at', 'datetime', true))
    ->ensureColumn(new rex_sql_column('created_by', 'varchar(191)', true))
    ->ensureColumn(new rex_sql_column('createdate', 'datetime'))
    ->ensureColumn(new rex_sql_column('revoked_at', 'datetime', true))
    ->ensureColumn(new rex_sql_column('revoked_by', 'varchar(191)', true))
    ->ensureIndex(new rex_sql_index('idx_klxm_access_token_hash', ['token_hash'], rex_sql_index::UNIQUE))
    ->ensureIndex(new rex_sql_index('idx_klxm_access_token_request', ['request_id']))
    ->ensure();

// Download-Kontingent je Datei (gilt für alle Freigaben, Einzel- und ZIP-Downloads)
rex_sql_table::get(rex::getTable('klxm_restricted_file_quota'))
    ->ensurePrimaryIdColumn()
    ->ensureColumn(new rex_sql_column('filename', 'varchar(191)'))
    ->ensureColumn(new rex_sql_column('max_downloads', 'int(10) unsigned', false, '0'))
    ->ensureColumn(new rex_sql_column('counted_from', 'datetime', true))
    ->ensureColumn(new rex_sql_column('createdate', 'datetime'))
    ->ensureColumn(new rex_sql_column('updatedate', 'datetime'))
    ->ensureColumn(new rex_sql_column('updateuser', 'varchar(191)', true))
    ->ensureIndex(new rex_sql_index('idx_klxm_file_quota_filename', ['filename'], rex_sql_index::UNIQUE))
    ->ensure();

// Media-Manager-Typ für den geschützten Direktzugriff, .htaccess-Block auf neuen Stand
require_once __DIR__ . '/lib/Restricted/Media/DirectAccessGuard.php';
\KLXM\Restricted\Media\DirectAccessGuard::ensureMediaType();
// Block beim nächsten Aufruf neu schreiben (2.9.1: Regel für Media-Manager-URLs /media/<typ>/<datei>)
rex_addon::get('klxm_restricted')->setConfig('htaccess_resync', true);

rex_sql_table::get(rex::getTable('klxm_restricted_file_share_request'))
    ->ensureColumn(new rex_sql_column('anonymized_at', 'datetime', true))
    ->alter();

// Datenschutz: YForm-Tabelle „Freigabe-Anfragen“ und Frist (Standard 90 Tage nach Ablauf des Links)
require_once __DIR__ . '/lib/Restricted/Media/RequestPrivacy.php';
\KLXM\Restricted\Media\RequestPrivacy::ensureYformTable();
if (rex_addon::get('klxm_restricted')->getConfig('request_retention_days') === null) {
    rex_addon::get('klxm_restricted')->setConfig('request_retention_days', \KLXM\Restricted\Media\RequestPrivacy::DEFAULT_DAYS);
}
