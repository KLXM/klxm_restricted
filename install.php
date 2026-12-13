<?php

declare(strict_types=1);

namespace KLXM\Restricted;

use rex;
use rex_addon;
use rex_file;
use rex_sql;
use rex_sql_table;
use rex_sql_column;
use rex_sql_index;
use rex_yform_manager_table;
use rex_yform_manager_table_api;
use KLXM\Restricted\Tools\SetupHelper;

$addon = rex_addon::get('klxm_restricted');

// 1. Create native Matrix Table for efficient lookups without YForm overhead
rex_sql_table::get(rex::getTable('klxm_restricted_matrix'))
    ->ensurePrimaryIdColumn()
    ->ensureColumn(new rex_sql_column('item_type', 'varchar(50)')) // 'article', 'category', 'media', 'media_category'
    ->ensureColumn(new rex_sql_column('item_id', 'int(10) unsigned'))
    ->ensureColumn(new rex_sql_column('role_id', 'int(10) unsigned'))
    ->ensureIndex(new rex_sql_index('idx_item', ['item_type', 'item_id']))
    ->ensure();

// 2. Passkey Storage Table
rex_sql_table::get(rex::getTable('klxm_restricted_passkey'))
    ->ensurePrimaryIdColumn()
    ->ensureColumn(new rex_sql_column('credential_id', 'varchar(255)'))
    ->ensureColumn(new rex_sql_column('user_handle', 'varchar(255)'))
    ->ensureColumn(new rex_sql_column('credential_data', 'text'))
    ->ensureIndex(new rex_sql_index('idx_credential', ['credential_id'], rex_sql_index::UNIQUE))
    ->ensure();

// 3. Access request inbox table (optional feature)
rex_sql_table::get(rex::getTable('klxm_restricted_access_request'))
    ->ensurePrimaryIdColumn()
    ->ensureColumn(new rex_sql_column('article_id', 'int(10) unsigned'))
    ->ensureColumn(new rex_sql_column('user_id', 'int(10) unsigned', true))
    ->ensureColumn(new rex_sql_column('email', 'varchar(191)'))
    ->ensureColumn(new rex_sql_column('message', 'text', true))
    ->ensureColumn(new rex_sql_column('status', 'varchar(32)', false, 'open'))
    ->ensureColumn(new rex_sql_column('createdate', 'datetime'))
    ->ensureColumn(new rex_sql_column('updatedate', 'datetime'))
    ->ensureColumn(new rex_sql_column('handled_by', 'varchar(191)', true))
    ->ensureColumn(new rex_sql_column('handled_note', 'text', true))
    ->ensureIndex(new rex_sql_index('idx_request_article', ['article_id']))
    ->ensureIndex(new rex_sql_index('idx_request_status', ['status']))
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

// 4. Database-backed frontend sessions
rex_sql_table::get(rex::getTable('klxm_restricted_session'))
    ->ensurePrimaryIdColumn()
    ->ensureColumn(new rex_sql_column('session_id', 'varchar(191)'))
    ->ensureColumn(new rex_sql_column('user_id', 'int(10) unsigned'))
    ->ensureColumn(new rex_sql_column('ip', 'varchar(45)', true))
    ->ensureColumn(new rex_sql_column('useragent', 'varchar(255)', true))
    ->ensureColumn(new rex_sql_column('starttime', 'datetime'))
    ->ensureColumn(new rex_sql_column('last_activity', 'datetime'))
    ->ensureIndex(new rex_sql_index('idx_klxm_session_id', ['session_id'], rex_sql_index::UNIQUE))
    ->ensureIndex(new rex_sql_index('idx_klxm_session_user', ['user_id']))
    ->ensure();

// 5. One-time pastebin entries with optional media attachments
rex_sql_table::get(rex::getTable('klxm_restricted_pastebin'))
    ->ensurePrimaryIdColumn()
    ->ensureColumn(new rex_sql_column('token_hash', 'varchar(64)'))
    ->ensureColumn(new rex_sql_column('token_hint', 'varchar(16)', true))
    ->ensureColumn(new rex_sql_column('title', 'varchar(191)', true))
    ->ensureColumn(new rex_sql_column('secret_content', 'longtext'))
    ->ensureColumn(new rex_sql_column('attachment_files', 'text', true))
    ->ensureColumn(new rex_sql_column('password_hash', 'varchar(255)', true))
    ->ensureColumn(new rex_sql_column('expires_at', 'datetime', true))
    ->ensureColumn(new rex_sql_column('status', 'tinyint(1)', false, '1'))
    ->ensureColumn(new rex_sql_column('view_count', 'int(10) unsigned', false, '0'))
    ->ensureColumn(new rex_sql_column('created_by', 'varchar(191)', true))
    ->ensureColumn(new rex_sql_column('destroyedate', 'datetime', true))
    ->ensureColumn(new rex_sql_column('createdate', 'datetime'))
    ->ensureColumn(new rex_sql_column('updatedate', 'datetime'))
    ->ensureIndex(new rex_sql_index('idx_klxm_paste_token', ['token_hash'], rex_sql_index::UNIQUE))
    ->ensureIndex(new rex_sql_index('idx_klxm_paste_status', ['status']))
    ->ensure();

// 6. Page-bound file share boards (uikit3 output module)
rex_sql_table::get(rex::getTable('klxm_restricted_file_share'))
    ->ensurePrimaryIdColumn()
    ->ensureColumn(new rex_sql_column('token_hash', 'varchar(64)'))
    ->ensureColumn(new rex_sql_column('token_plain', 'varchar(64)', true))
    ->ensureColumn(new rex_sql_column('token_hint', 'varchar(16)', true))
    ->ensureColumn(new rex_sql_column('share_mode', 'varchar(16)', false, 'article'))
    ->ensureColumn(new rex_sql_column('article_id', 'int(10) unsigned'))
    ->ensureColumn(new rex_sql_column('source_mode', 'varchar(16)', false, 'category'))
    ->ensureColumn(new rex_sql_column('media_category_id', 'int(10) unsigned', true))
    ->ensureColumn(new rex_sql_column('grouped_files', 'longtext', true))
    ->ensureColumn(new rex_sql_column('request_enabled', 'tinyint(1)', false, '1'))
    ->ensureColumn(new rex_sql_column('request_valid_days', 'int(10) unsigned', false, '3'))
    ->ensureColumn(new rex_sql_column('request_form_json', 'longtext', true))
    ->ensureColumn(new rex_sql_column('request_intro_text', 'text', true))
    ->ensureColumn(new rex_sql_column('title', 'varchar(191)', true))
    ->ensureColumn(new rex_sql_column('description', 'text', true))
    ->ensureColumn(new rex_sql_column('allow_zip', 'tinyint(1)', false, '1'))
    ->ensureColumn(new rex_sql_column('password_hash', 'varchar(255)', true))
    ->ensureColumn(new rex_sql_column('expires_at', 'datetime', true))
    ->ensureColumn(new rex_sql_column('max_downloads', 'int(10) unsigned', true))
    ->ensureColumn(new rex_sql_column('file_download_limits_json', 'longtext', true))
    ->ensureColumn(new rex_sql_column('download_count', 'int(10) unsigned', false, '0'))
    ->ensureColumn(new rex_sql_column('status', 'tinyint(1)', false, '1'))
    ->ensureColumn(new rex_sql_column('created_by', 'varchar(191)', true))
    ->ensureColumn(new rex_sql_column('last_download', 'datetime', true))
    // Rechtliches je Freigabe: Artikel (redaxo://ID) oder Adresse; AGB optional zu bestätigen
    ->ensureColumn(new rex_sql_column('legal_imprint', 'varchar(255)', true))
    ->ensureColumn(new rex_sql_column('legal_privacy', 'varchar(255)', true))
    ->ensureColumn(new rex_sql_column('legal_terms', 'varchar(255)', true))
    ->ensureColumn(new rex_sql_column('legal_terms_required', 'tinyint(1)', false, '0'))
    // Freiwillige Statistik-Angaben je Freigabe
    ->ensureColumn(new rex_sql_column('survey_enabled', 'tinyint(1)', false, '0'))
    ->ensureColumn(new rex_sql_column('survey_intro', 'text', true))
    ->ensureColumn(new rex_sql_column('survey_questions', 'text', true))
    ->ensureColumn(new rex_sql_column('file_sort', 'varchar(16)', false, 'title'))
    ->ensureColumn(new rex_sql_column('file_order', 'longtext', true))
    ->ensureColumn(new rex_sql_column('createdate', 'datetime'))
    ->ensureColumn(new rex_sql_column('updatedate', 'datetime'))
    ->ensureIndex(new rex_sql_index('idx_klxm_file_share_token', ['token_hash'], rex_sql_index::UNIQUE))
    ->ensureIndex(new rex_sql_index('idx_klxm_file_share_mode', ['share_mode']))
    ->ensureIndex(new rex_sql_index('idx_klxm_file_share_article', ['article_id']))
    ->ensure();

// 7. Request log for share requests (statistics + CSV export)
rex_sql_table::get(rex::getTable('klxm_restricted_file_share_request'))
    ->ensurePrimaryIdColumn()
    ->ensureColumn(new rex_sql_column('share_id', 'int(10) unsigned'))
    ->ensureColumn(new rex_sql_column('article_id', 'int(10) unsigned'))
    ->ensureColumn(new rex_sql_column('request_email', 'varchar(191)'))
    ->ensureColumn(new rex_sql_column('request_payload', 'longtext', true))
    ->ensureColumn(new rex_sql_column('access_token_hash', 'varchar(64)'))
    ->ensureColumn(new rex_sql_column('access_token_plain', 'varchar(64)', true))
    ->ensureColumn(new rex_sql_column('valid_until', 'datetime'))
    ->ensureColumn(new rex_sql_column('mail_sent', 'tinyint(1)', false, '0'))
    ->ensureColumn(new rex_sql_column('anonymized_at', 'datetime', true))
    ->ensureColumn(new rex_sql_column('ip', 'varchar(45)', true))
    ->ensureColumn(new rex_sql_column('ip_hash', 'varchar(64)', true))
    ->ensureColumn(new rex_sql_column('useragent', 'varchar(255)', true))
    ->ensureColumn(new rex_sql_column('createdate', 'datetime'))
    ->ensureColumn(new rex_sql_column('updatedate', 'datetime'))
    ->ensureIndex(new rex_sql_index('idx_klxm_file_share_request_share', ['share_id']))
    ->ensureIndex(new rex_sql_index('idx_klxm_file_share_request_email', ['request_email']))
    ->ensureIndex(new rex_sql_index('idx_klxm_file_share_request_valid', ['valid_until']))
    ->ensureIndex(new rex_sql_index('idx_klxm_file_share_request_token', ['access_token_hash'], rex_sql_index::UNIQUE))
    ->ensure();

// 8. Download events per file for statistics
rex_sql_table::get(rex::getTable('klxm_restricted_file_share_download'))
    ->ensurePrimaryIdColumn()
    ->ensureColumn(new rex_sql_column('share_id', 'int(10) unsigned'))
    ->ensureColumn(new rex_sql_column('article_id', 'int(10) unsigned'))
    ->ensureColumn(new rex_sql_column('request_id', 'int(10) unsigned', true))
    ->ensureColumn(new rex_sql_column('filename', 'varchar(255)'))
    ->ensureColumn(new rex_sql_column('download_mode', 'varchar(16)', false, 'file'))
    // ein Download-Vorgang (ZIP mit vielen Dateien = ein Vorgang), Land wenn ermittelbar, Statistik-Angaben der Sitzung
    ->ensureColumn(new rex_sql_column('event_key', 'varchar(32)', true))
    ->ensureColumn(new rex_sql_column('country', 'varchar(2)', true))
    ->ensureColumn(new rex_sql_column('survey_id', 'int(10) unsigned', true))
    ->ensureColumn(new rex_sql_column('createdate', 'datetime'))
    ->ensureIndex(new rex_sql_index('idx_klxm_file_share_download_share', ['share_id']))
    ->ensureIndex(new rex_sql_index('idx_klxm_file_share_download_file', ['filename']))
    ->ensureIndex(new rex_sql_index('idx_klxm_file_share_download_created', ['createdate']))
    ->ensure();

// 8a. Freiwillige Statistik-Angaben je Freigabe (ohne IP, nur Land wenn ermittelbar)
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

// 9. Async ZIP jobs for file shares
rex_sql_table::get(rex::getTable('klxm_restricted_file_share_zip_job'))
    ->ensurePrimaryIdColumn()
    ->ensureColumn(new rex_sql_column('job_token', 'varchar(64)'))
    ->ensureColumn(new rex_sql_column('share_id', 'int(10) unsigned'))
    ->ensureColumn(new rex_sql_column('article_id', 'int(10) unsigned'))
    ->ensureColumn(new rex_sql_column('request_id', 'int(10) unsigned', true))
    ->ensureColumn(new rex_sql_column('download_mode', 'varchar(16)', false, 'zip_all'))
    ->ensureColumn(new rex_sql_column('selected_files', 'longtext'))
    ->ensureColumn(new rex_sql_column('status', 'varchar(16)', false, 'queued'))
    ->ensureColumn(new rex_sql_column('zip_path', 'varchar(255)', true))
    ->ensureColumn(new rex_sql_column('error_message', 'text', true))
    ->ensureColumn(new rex_sql_column('expires_at', 'datetime'))
    ->ensureColumn(new rex_sql_column('createdate', 'datetime'))
    ->ensureColumn(new rex_sql_column('updatedate', 'datetime'))
    ->ensureIndex(new rex_sql_index('idx_klxm_file_share_zip_job_token', ['job_token'], rex_sql_index::UNIQUE))
    ->ensureIndex(new rex_sql_index('idx_klxm_file_share_zip_job_share', ['share_id']))
    ->ensureIndex(new rex_sql_index('idx_klxm_file_share_zip_job_status', ['status']))
    ->ensure();

if ((string) $addon->getConfig('request_ip_hash_salt', '') === '') {
    $addon->setConfig('request_ip_hash_salt', bin2hex(random_bytes(16)));
}

if ((string) $addon->getConfig('backend_menu_title', '') === '') {
    $addon->setConfig('backend_menu_title', 'KLXM Restricted');
}

if ((string) $addon->getConfig('share_limit_reached_display', '') === '') {
    $addon->setConfig('share_limit_reached_display', 'disabled');
}

// 10. Import YForm tables for Users and Roles
$tablesetPath = $addon->getPath('install/tablesets/yform_restricted.json');
if (file_exists($tablesetPath)) {
    $tableset = rex_file::get($tablesetPath);
    if ($tableset) {
        // Keep YForm metadata/cache consistent across uninstall/reinstall cycles.
        rex_yform_manager_table::deleteCache();

        $yformTableNames = [
            rex::getTable('klxm_restricted_user'),
            rex::getTable('klxm_restricted_role'),
        ];
        $placeholders = implode(',', array_fill(0, count($yformTableNames), '?'));
        $sql = rex_sql::factory();
        $sql->setQuery('DELETE FROM ' . rex::getTable('yform_field') . ' WHERE table_name IN (' . $placeholders . ')', $yformTableNames);
        $sql->setQuery('DELETE FROM ' . rex::getTable('yform_table') . ' WHERE table_name IN (' . $placeholders . ')', $yformTableNames);

        rex_yform_manager_table_api::importTablesets($tableset);
        rex_yform_manager_table::deleteCache();
        SetupHelper::createDefaultUserIfEmpty();
    }
}

// 11. Ensure additional security columns on user table (added after initial install)
rex_sql_table::get(rex::getTable('klxm_restricted_user'))
    ->ensureColumn(new rex_sql_column('last_login', 'datetime', true))
    ->ensureColumn(new rex_sql_column('failed_logins', 'int(10) unsigned', false, '0'))
    ->ensureColumn(new rex_sql_column('login_locked_until', 'datetime', true))
    ->ensureColumn(new rex_sql_column('email_verified', 'tinyint(1)', false, '1'))
    ->ensureColumn(new rex_sql_column('email_verification_token', 'varchar(64)', true))
    ->ensureIndex(new rex_sql_index('idx_email', ['email'], rex_sql_index::UNIQUE))
    ->ensure();

// 12. Media-Manager-Typ für den geschützten Direktzugriff auf /media/ (siehe Einstellungen)
\KLXM\Restricted\Media\DirectAccessGuard::ensureMediaType();

// 13. Datenschutz: YForm-Tabelle „Freigabe-Anfragen“, Frist für die Anonymisierung
\KLXM\Restricted\Media\RequestPrivacy::ensureYformTable();
if ($addon->getConfig('request_retention_days') === null) {
    $addon->setConfig('request_retention_days', \KLXM\Restricted\Media\RequestPrivacy::DEFAULT_DAYS);
}
