<?php

declare(strict_types=1);

namespace KLXM\Restricted;

use KLXM\Restricted\Media\MediaGuard;
use KLXM\Restricted\Media\BoardShareService;
use KLXM\Restricted\Cronjob\ZipJobCleanupCronjob;
use KLXM\Restricted\Backend\ArticleSidebar;
use KLXM\Restricted\Frontend\LoginController;
use KLXM\Restricted\Frontend\PastebinService;
use rex;
use rex_extension;
use rex_extension_point;
use rex_article;
use rex_category;
use rex_response;
use rex_addon;
use rex_config;
use rex_csrf_token;
use rex_clang;
use rex_dir;
use rex_file;
use rex_request;
use rex_path;
use rex_cronjob_manager;
use rex_cronjob_manager_sql;
use rex_sql;
use rex_url;
use rex_view;
use rex_be_controller;
use rex_be_page;

if (rex_addon::get('cronjob')->isAvailable() && !rex::isSafeMode()) {
    rex_cronjob_manager::registerType(ZipJobCleanupCronjob::class);
    rex_cronjob_manager::registerType(Cronjob\AnonymizeRequestsCronjob::class);

    // Anonymisierung täglich um 3 Uhr (einmal anlegen; danach unter Cronjobs änderbar)
    if (!rex_config::get('klxm_restricted', 'anonymize_cronjob_seeded', false)) {
        $hasAnonymize = rex_sql::factory()->getArray('SELECT id FROM ' . rex::getTable('cronjob') . ' WHERE type = ? LIMIT 1', [Cronjob\AnonymizeRequestsCronjob::class]);
        if ($hasAnonymize === []) {
            $interval = ['minutes' => '0', 'hours' => '3', 'days' => 'all', 'weekdays' => 'all', 'month' => 'all'];
            $sql = rex_sql::factory();
            $sql->setTable(rex::getTable('cronjob'));
            $sql->setValue('name', '[klxm_restricted] Anfragen anonymisieren');
            $sql->setValue('description', 'Entfernt E-Mail und Angaben aus Anfragen nach der Frist in den Einstellungen (DSGVO).');
            $sql->setValue('type', Cronjob\AnonymizeRequestsCronjob::class);
            $sql->setValue('parameters', '[]');
            $sql->setValue('interval', (string) json_encode($interval));
            $sql->setValue('nexttime', rex_sql::datetime(rex_cronjob_manager_sql::calculateNextTime($interval)));
            $sql->setValue('environment', '|frontend|backend|script|');
            $sql->setValue('execution_moment', 0);
            $sql->setValue('execution_start', '0000-00-00 00:00:00');
            $sql->setValue('status', 1);
            $sql->addGlobalUpdateFields('klxm_restricted');
            $sql->addGlobalCreateFields('klxm_restricted');
            $sql->insert();
        }
        rex_config::set('klxm_restricted', 'anonymize_cronjob_seeded', true);
    }

    $cronSetupKey = 'zip_cleanup_cronjob_seeded';
    if (!rex_config::get('klxm_restricted', $cronSetupKey, false)) {
        $sql = rex_sql::factory();
        $existing = $sql->getArray(
            'SELECT id FROM ' . rex::getTable('cronjob') . ' WHERE type = ? LIMIT 1',
            [ZipJobCleanupCronjob::class]
        );

        if ($existing === []) {
            $interval = [
                'minutes' => '0',
                'hours' => 'all',
                'days' => 'all',
                'weekdays' => 'all',
                'month' => 'all',
            ];

            $sql->setTable(rex::getTable('cronjob'));
            $sql->setValue('name', '[klxm_restricted] ZIP-Job-Bereinigung');
            $sql->setValue('description', 'Entfernt abgelaufene Dateiablage-ZIP-Jobs und verwaiste ZIP-Dateien.');
            $sql->setValue('type', ZipJobCleanupCronjob::class);
            $sql->setValue('parameters', '[]');
            $sql->setValue('interval', (string) json_encode($interval));
            $sql->setValue('nexttime', rex_sql::datetime(rex_cronjob_manager_sql::calculateNextTime($interval)));
            $sql->setValue('environment', '|frontend|backend|script|');
            $sql->setValue('execution_moment', 0);
            $sql->setValue('execution_start', '0000-00-00 00:00:00');
            $sql->setValue('status', 1);
            $sql->addGlobalUpdateFields('klxm_restricted');
            $sql->addGlobalCreateFields('klxm_restricted');
            $sql->insert();
        }

        rex_config::set('klxm_restricted', $cronSetupKey, true);
    }
}

// Setup in the backend navigation for admin panel
// Direktzugriff auf /media/ schützen: Liste geschützter Dateien in media/.htaccess aktuell halten
if (\KLXM\Restricted\Media\DirectAccessGuard::isEnabled()) {
    foreach (['MEDIA_ADDED', 'MEDIA_UPDATED', 'MEDIA_DELETED', 'MEDIA_MOVED', 'MEDIA_CATEGORY_DELETED', 'MEDIAPLACE_MEDIA_RENAMED'] as $mediaEvent) {
        rex_extension::register($mediaEvent, static function (rex_extension_point $ep) {
            \KLXM\Restricted\Media\DirectAccessGuard::sync();
            return $ep->getSubject();
        }, rex_extension::LATE);
    }
    // nach einem Update den Block einmal neu schreiben
    if (rex_addon::get('klxm_restricted')->getConfig('htaccess_resync', false)) {
        rex_extension::register('PACKAGES_INCLUDED', static function () {
            rex_addon::get('klxm_restricted')->removeConfig('htaccess_resync');
            \KLXM\Restricted\Media\DirectAccessGuard::sync();
        });
    }
}

// Download-Kontingent je Datei: beim Umbenennen (mediaplace) mitnehmen, beim Löschen entfernen
rex_extension::register('MEDIAPLACE_MEDIA_RENAMED', static function (rex_extension_point $ep) {
    \KLXM\Restricted\Media\FileQuota::rename((string) $ep->getParam('old_filename'), (string) $ep->getParam('new_filename'));
    \KLXM\Restricted\Media\BoardShareService::renameInFileOrders((string) $ep->getParam('old_filename'), (string) $ep->getParam('new_filename'));
    return $ep->getSubject();
});
rex_extension::register('MEDIA_DELETED', static function (rex_extension_point $ep) {
    \KLXM\Restricted\Media\FileQuota::set((string) $ep->getParam('filename'), 0);
    return $ep->getSubject();
});

if (rex::isBackend() && rex::getUser()) {
    // mediaplace (ab 3.7): Freigabe aus der Auswahl erstellen, Freigaben im Detailfenster
    Integration\Mediaplace::register();
    // Datenschutz: Anonymisierung auch ohne Cronjob, höchstens einmal am Tag
    Media\RequestPrivacy::runDaily();
    if (str_starts_with(\rex_be_controller::getCurrentPage() . '/', 'klxm_restricted/')) {
        $kxAddon = rex_addon::get('klxm_restricted');
        rex_view::addCssFile($kxAddon->getAssetsUrl('backend.css') . '?v=' . $kxAddon->getVersion());
    }
    if (in_array(\rex_be_controller::getCurrentPage(), ['klxm_restricted/shares/list', 'klxm_restricted/shares/quick', 'klxm_restricted/folders', 'klxm_restricted/shares/stats'], true)) {
        $shareAddon = rex_addon::get('klxm_restricted');
        rex_view::addCssFile($shareAddon->getAssetsUrl('file-share.css') . '?v=' . $shareAddon->getVersion());
    }
    rex_extension::register('PACKAGES_INCLUDED', static function (): void {
        $addon = rex_addon::get('klxm_restricted');
        $customMenuTitle = trim((string) $addon->getConfig('backend_menu_title', ''));

        if ($customMenuTitle === '') {
            return;
        }

        $page = $addon->getProperty('page');
        if (!is_array($page)) {
            return;
        }

        $page['title'] = $customMenuTitle;
        $addon->setProperty('page', $page);
    }, rex_extension::EARLY);

    rex_extension::register('PAGES_PREPARED', static function (): void {
        $addon = rex_addon::get('klxm_restricted');
        $customMenuTitle = trim((string) $addon->getConfig('backend_menu_title', ''));
        $pageObject = rex_be_controller::getPageObject('klxm_restricted');

        if ($pageObject instanceof rex_be_page && $customMenuTitle !== '') {
            $pageObject->setTitle($customMenuTitle);
        }

        if (!$pageObject instanceof rex_be_page) {
            return;
        }
        $user = rex::getUser();

        // Wer nur Ordner schützen darf (ohne Teilen), kommt trotzdem ins AddOn – zu „Geschützte Ordner“
        if ($user !== null && !$user->isAdmin() && !$user->hasPerm('klxm_restricted[share]') && $user->hasPerm('klxm_restricted[protect]')) {
            $pageObject->setRequiredPermissions('klxm_restricted[protect]');
        }

        // Mit YCom übernimmt YCom Benutzer, Rollen und Anmeldung – hier bleiben die medienbezogenen Seiten
        $ycomHidden = rex_addon::get('ycom')->isAvailable() ? ['access/roles', 'access/users', 'access/sessions', 'access/requests', 'settings/setup'] : [];

        // Unterseiten ohne Recht ausblenden, damit die erste sichtbare Seite auch geöffnet werden kann
        $filter = static function (rex_be_page $page, string $prefix) use (&$filter, $user, $ycomHidden): void {
            $subpages = $page->getSubpages();
            foreach ($subpages as $key => $subpage) {
                $path = ltrim($prefix . '/' . $subpage->getKey(), '/');
                if (in_array($path, $ycomHidden, true) || ($user !== null && !$subpage->checkPermission($user))) {
                    unset($subpages[$key]);
                    continue;
                }
                $filter($subpage, $path);
            }
            $page->setSubpages($subpages);
        };
        $filter($pageObject, '');
    });

    // Inject Matrix JS logic only on the respective backend page
    rex_extension::register('PACKAGES_INCLUDED', static function () {
        $addon = rex_addon::get('klxm_restricted');
        $ycomActive = rex_addon::get('ycom')->isAvailable();
        $currentPage = rawurldecode(rex_request::get('page', 'string'));
        $syncAsset = static function (string $filename): void {
            $source = rex_path::addon('klxm_restricted', 'assets/' . $filename);
            $target = rex_path::addonAssets('klxm_restricted', $filename);

            if (!is_file($source)) {
                return;
            }

            if (!is_file($target) || (int) @filemtime($target) < (int) @filemtime($source)) {
                rex_dir::create(dirname($target));
                rex_file::copy($source, $target);
            }
        };

        if ($currentPage === 'klxm_restricted/access/matrix') {
            $syncAsset('matrix.js');
            $syncAsset('matrix-tree.js');
            rex_view::addJsFile($addon->getAssetsUrl('matrix.js'));
            rex_view::addJsFile($addon->getAssetsUrl('matrix-tree.js') . '?v=' . $addon->getVersion());
        }

        if ($currentPage === 'klxm_restricted/shares/list') {
            $syncAsset('share-links.js');
            $syncAsset('file-share.js');
            rex_view::addJsFile($addon->getAssetsUrl('share-links.js'));
            rex_view::addJsFile($addon->getAssetsUrl('file-share.js'));
        }

        if ($currentPage === 'klxm_restricted/shares/stats') {
            $syncAsset('share-requests.js');
            $echartsAddon = rex_addon::get('echarts');
            if ($echartsAddon->isAvailable()) {
                rex_view::addJsFile($echartsAddon->getAssetsUrl('echarts.min.js'));
            }
            rex_view::addJsFile($addon->getAssetsUrl('share-requests.js'));
        }

        // Article sidebar: show assigned roles for the current article
        if (!$ycomActive) {
            rex_extension::register('STRUCTURE_CONTENT_SIDEBAR', static function (rex_extension_point $ep): string {
                return ArticleSidebar::render($ep);
            });
        }
    });
}

// Frontend Permissions
if (rex::isFrontend()) {
    $ycomActive = rex_addon::get('ycom')->isAvailable();

    if (PastebinService::handleFrontendRequest()) {
        exit;
    }

    if (BoardShareService::handleFrontendDownloadRequest()) {
        exit;
    }

    // Schnell-Link-Seite erst, wenn alle AddOns geladen sind (Links auf Impressum/Datenschutz brauchen die Struktur)
    rex_extension::register('PACKAGES_INCLUDED', static function (): void {
        if (BoardShareService::handleFrontendDirectShareRequest()) {
            exit;
        }
    }, rex_extension::EARLY);

    if (!$ycomActive) {
        // Guard against self-referential returnTo loops from third-party auth forms.
        $returnTo = trim(rex_request::get('returnTo', 'string', ''));
        if ($returnTo !== '' && str_starts_with($returnTo, '/') && !str_starts_with($returnTo, '//') && !str_starts_with($returnTo, '/\\') && !str_contains($returnTo, '://')) {
            $currentPath = (string) parse_url((string) rex_request::server('REQUEST_URI', 'string', ''), PHP_URL_PATH);
            if ($currentPath !== '' && rtrim($currentPath, '/') === rtrim($returnTo, '/')) {
                rex_response::cleanOutputBuffers();
                rex_response::sendCacheControl();
                rex_response::sendContent(LoginController::processRequest());
                exit;
            }
        }
    }

    if (!$ycomActive) {
        // 1. Article Access Check (early hook similar to accessdenied)
        rex_extension::register('PACKAGES_INCLUDED', static function (rex_extension_point $ep) {
        $articleId = rex_article::getCurrentId();
        if ($articleId === 0) {
            return;
        }

        $auth = new Auth();
        $permissionManager = new PermissionManager();
        
        $configuredLoginArticleId = (int) rex_addon::get('klxm_restricted')->getConfig('login_article');
        $loginArticleId = $configuredLoginArticleId;
        if ($loginArticleId === 0) {
            $loginArticleId = (int) rex_article::getSiteStartArticleId();
        }

        // Never bypass protection silently on login article.
        // If login article itself is restricted, render login output directly to avoid loops.
        if ($configuredLoginArticleId > 0 && $articleId === $configuredLoginArticleId && !$permissionManager->checkArticleAccess($auth->getUser(), $articleId)) {
            rex_response::cleanOutputBuffers();
            rex_response::sendCacheControl();
            rex_response::sendContent(LoginController::processRequest());
            exit;
        }

        if ($configuredLoginArticleId > 0 && $articleId === $configuredLoginArticleId) {
            return;
        }

        if (!$permissionManager->checkArticleAccess($auth->getUser(), $articleId)) {
            // Freigegebene Zugriffsanfrage: gültiger Zugangslink öffnet genau diesen Artikel
            if (\KLXM\Restricted\Frontend\AccessToken::grantsArticle($articleId)) {
                return;
            }
            // Einstellung: Seiten ohne Anfrage-Möglichkeit als „nicht gefunden“ ausgeben statt zum Login zu leiten
            if (rex_addon::get('klxm_restricted')->getConfig('denied_behavior', 'login') === 'notfound'
                && !$permissionManager->isAccessRequestEnabledForArticle($articleId)) {
                $notFoundId = (int) rex_article::getNotfoundArticleId();
                rex_response::setStatus(rex_response::HTTP_NOT_FOUND);
                if ($notFoundId > 0 && $notFoundId !== $articleId && $permissionManager->checkArticleAccess($auth->getUser(), $notFoundId)) {
                    rex_addon::get('structure')->setProperty('article_id', $notFoundId);

                    return;
                }
                rex_response::sendCacheControl();
                rex_response::sendContent('Seite nicht gefunden.');
                exit;
            }
            if ($configuredLoginArticleId === 0 && $articleId === $loginArticleId) {
                rex_response::setStatus(rex_response::HTTP_FORBIDDEN);
                rex_response::sendCacheControl();
                rex_response::sendContent('Access denied. Bitte in den Addon-Einstellungen einen Login-Artikel konfigurieren.');
                exit;
            }

            // Access Denied! Redirect to login page.
            // Use '&' as separator (not default '&amp;') to avoid HTML-encoded URLs in HTTP redirects
            rex_response::sendRedirect(\rex_getUrl($loginArticleId, rex_clang::getCurrentId(), ['redirect_to' => rex_article::getCurrentId()], '&'));
        }
        });
    }

    if (!$ycomActive) {
        // Compatibility guard: prevent endless self-redirects emitted by YCom auth init.
        rex_extension::register('YCOM_AUTH_INIT', static function (rex_extension_point $ep): array {
        /** @var array<string, mixed> $params */
        $params = $ep->getSubject();
        $redirect = (string) ($params['redirect'] ?? '');
        if ($redirect === '') {
            return $params;
        }

        $requestUri = (string) rex_request::server('REQUEST_URI', 'string', '');
        $currentPath = (string) parse_url($requestUri, PHP_URL_PATH);
        $currentQuery = (string) parse_url($requestUri, PHP_URL_QUERY);

        $redirectPath = (string) parse_url($redirect, PHP_URL_PATH);
        $redirectQuery = (string) parse_url($redirect, PHP_URL_QUERY);

        $samePath = $currentPath !== '' && rtrim($currentPath, '/') === rtrim($redirectPath, '/');
        if (!$samePath) {
            return $params;
        }

        // If redirect points to the same URL (with/without query variations), drop it.
        if ($redirectQuery === '' || $redirectQuery === $currentQuery || str_contains($redirectQuery, 'returnTo=')) {
            $params['redirect'] = '';
        }

        return $params;
        }, rex_extension::EARLY);
    }

    if (!$ycomActive) {
        // 2. Hide restricted articles/categories in navigations via isPermitted()
        rex_extension::register('ART_IS_PERMITTED', static function (rex_extension_point $ep) {
        // If already false by another add-on, don't override to true
        if (!$ep->getSubject()) {
             return false;
        }

        $article = $ep->getParam('element');
        $auth = new Auth();
        $permissionManager = new PermissionManager();

        return $permissionManager->checkArticleAccess($auth->getUser(), $article->getId());
        });

        rex_extension::register('CAT_IS_PERMITTED', static function (rex_extension_point $ep) {
        if (!$ep->getSubject()) {
             return false;
        }

        $category = $ep->getParam('element');
        $auth = new Auth();
        $permissionManager = new PermissionManager();

        return $permissionManager->checkCategoryAccess($auth->getUser(), $category->getId());
        });
    }

    if (!$ycomActive) {
        // 3. Media access check via Media Manager (e.g. index.php?rex_media_file=...)
        rex_extension::register('MEDIA_MANAGER_BEFORE_SEND', static function (rex_extension_point $ep) {
            $mediaManager = $ep->getSubject();
            $media = $mediaManager->getMedia();
            if (!$media) {
                return;
            }

            // Only enforce restrictions for real mediapool files.
            // Custom Media Manager source paths (e.g. assets folders) must stay unaffected.
            if (rex_path::media($media->getMediaFilename()) !== $media->getMediaPath()) {
                return;
            }

            $filename = $media->getMediaFilename();
            if (!MediaGuard::hasAccess($filename)) {
                rex_response::cleanOutputBuffers();
                rex_response::setStatus(rex_response::HTTP_FORBIDDEN);
                rex_response::sendCacheControl();
                rex_response::sendContent('');
                exit;
            }
        }, rex_extension::EARLY);

        // To affect rex_media::isPermitted() if used in templates:
        rex_extension::register('MEDIA_IS_PERMITTED', static function (rex_extension_point $ep) {
            if (!$ep->getSubject()) {
                 return false;
            }
            $media = $ep->getParam('element');
            return MediaGuard::hasAccess($media->getFileName());
        });
    }

    if (!$ycomActive) {
        // 4. Visible control bar while admin impersonation is active.
        rex_extension::register('OUTPUT_FILTER', static function (rex_extension_point $ep): string {
        $subject = (string) $ep->getSubject();
        $auth = new Auth();

        if (!$auth->isImpersonated() || !$auth->isLoggedIn()) {
            return $subject;
        }

        $user = $auth->getUser();
        $displayName = trim($user->firstname . ' ' . $user->lastname);
        if ($displayName === '') {
            $displayName = $user->email;
        }

        $byName = $auth->getImpersonatedByName();
        $stopUrl = rex_url::backendController(array_merge([
            'page' => 'klxm_restricted/access/users',
            'func' => 'klxm_stop_impersonate',
        ], rex_csrf_token::factory('klxm_restricted_impersonate')->getUrlParams()));

        $bar = '<div class="alert alert-warning" style="margin:0;border-radius:0;text-align:center;z-index:10000;">'
            . 'Admin-Imitation aktiv: Ansicht als <strong>' . htmlspecialchars($displayName) . '</strong>'
            . ($byName !== '' ? ' (gestartet von ' . htmlspecialchars($byName) . ')' : '')
            . ' - <a href="' . htmlspecialchars($stopUrl) . '">Imitation beenden</a>'
            . '</div>';

        return $bar . $subject;
        }, rex_extension::LATE);
    }
}
