<?php

declare(strict_types=1);

namespace KLXM\Restricted\Integration;

use KLXM\Restricted\Media\BoardShareService;
use KLXM\Restricted\Media\CategoryProtection;
use KLXM\Restricted\Media\FileQuota;
use KLXM\Restricted\Media\SharePermission;
use KLXM\Restricted\PermissionManager;
use rex;
use rex_addon;
use rex_extension;
use rex_extension_point;
use rex_url;

/**
 * Dateifreigaben direkt aus mediaplace (ab 3.7): „Freigabe erstellen“ für die Mehrfachauswahl und im Detailfenster
 * die Freigaben der Datei mit ihren Downloads. Ab mediaplace 3.8 zusätzlich „Ordner schützen“ und „Zugriff einstellen …“
 * im Dreipunkt-Menü einer Kategorie (Recht klxm_restricted[protect]). Ohne mediaplace oder ohne Recht passiert nichts.
 */
final class Mediaplace
{
    public static function register(): void
    {
        if (!rex_addon::get('mediaplace')->isAvailable()) {
            return;
        }
        $canShare = SharePermission::canShare();
        $canProtect = CategoryProtection::canProtect();
        if (!$canShare && !$canProtect) {
            return;
        }

        $addon = rex_addon::get('klxm_restricted');
        \rex_view::addCssFile($addon->getAssetsUrl('mediaplace.css') . '?v=' . $addon->getVersion());
        if ($canShare) {
            \rex_view::addJsFile($addon->getAssetsUrl('mediaplace-quota.js') . '?v=' . $addon->getVersion());
        }

        if ($canProtect) {
            rex_extension::register('MEDIAPLACE_CATEGORY_ACTIONS', static function (rex_extension_point $ep): array {
                return array_merge((array) $ep->getSubject(), self::categoryActions((int) $ep->getParam('category_id')));
            });
        }

        if (!$canShare) {
            self::registerBadges();

            return;
        }

        rex_extension::register('MEDIAPLACE_BATCH_ACTIONS', static function (rex_extension_point $ep): array {
            $actions = (array) $ep->getSubject();
            $actions[] = [
                'label' => 'Schnell teilen',
                'icon' => 'fa-solid fa-link',
                'url' => rex_url::backendController(['page' => 'klxm_restricted/shares/quick'], false),
                'param' => 'files',
                'target' => '_blank',
            ];
            $actions[] = [
                'label' => 'Freigabe erstellen',
                'icon' => 'fa-solid fa-share-nodes',
                'url' => self::newShareUrl(),
                'param' => 'files',
                'target' => '_blank',
            ];

            return $actions;
        });

        self::registerBadges();

        rex_extension::register('MEDIAPLACE_DETAIL_TOOLS', static function (rex_extension_point $ep): string {
            return (string) $ep->getSubject() . self::detailTools((string) $ep->getParam('filename'));
        });
    }

    /**
     * Einträge im Dreipunkt-Menü eines Ordners
     *
     * @return list<array<string, string>>
     */
    private static function categoryActions(int $categoryId): array
    {
        if (!CategoryProtection::canManage($categoryId)) {
            return [];
        }
        $apiUrl = static fn (string $action): string => rex_url::backendController(array_merge(
            \rex_api_klxm_restricted_media_protect::getUrlParams(),
            ['action' => $action, 'category_id' => $categoryId],
        ), false);
        $settings = [
            'label' => 'Zugriff einstellen …',
            'icon' => 'fa-solid fa-user-lock',
            'type' => 'link',
            'url' => rex_url::backendController(['page' => 'klxm_restricted/folders', 'category_id' => $categoryId], false),
        ];

        if (CategoryProtection::ownRoles($categoryId) !== [] && CategoryProtection::isProtected($categoryId)) {
            $shares = CategoryProtection::activeSharesInTree($categoryId);
            $confirm = 'Schutz aufheben? Die Dateien in diesem Ordner und seinen Unterordnern sind danach für alle über ihre Adresse erreichbar, und aus dem Ordner kann nicht mehr geteilt werden.';
            if ($shares > 0) {
                $confirm .= "\n\nAchtung: " . $shares . ' aktive Freigabe' . ($shares === 1 ? ' enthält' : 'n enthalten') . ' Dateien aus diesem Ordner.';
            }

            return [
                ['label' => 'Schutz aufheben', 'icon' => 'fa-solid fa-lock-open', 'type' => 'post', 'url' => $apiUrl('unprotect'), 'confirm' => $confirm, 'tone' => 'danger'],
                $settings,
            ];
        }
        if (CategoryProtection::isProtected($categoryId)) {
            // geerbter Schutz: nur Einstellungen (z. B. Ausnahme)
            return [$settings];
        }

        return [
            [
                'label' => 'Ordner schützen',
                'icon' => 'fa-solid fa-lock',
                'type' => 'post',
                'url' => $apiUrl('protect'),
                'confirm' => 'Ordner schützen? Die Dateien in diesem Ordner und seinen Unterordnern sind dann auf der Website nicht mehr frei erreichbar – nur noch über Freigabe-Links. Bereits verwendete Bilder auf der Website werden dann nicht mehr angezeigt.',
                'tone' => 'warning',
            ],
            $settings,
        ];
    }

    private static function registerBadges(): void
    {
        // Schilder: Schloss an geschützten Kategorien und Dateien, Teilen-Symbol an Dateien in aktiven Freigaben
        rex_extension::register('MEDIAPLACE_CATEGORY_BADGES', static function (rex_extension_point $ep): array {
            $badges = (array) $ep->getSubject();
            $pm = new PermissionManager();
            foreach ((array) $ep->getParam('category_ids') as $id) {
                $protection = $pm->describeMediaCategoryProtection((int) $id);
                if ($protection !== null) {
                    $badges[(string) $id][] = self::lockBadge($protection);
                }
            }

            return $badges;
        });

        rex_extension::register('MEDIAPLACE_FILE_BADGES', static function (rex_extension_point $ep): array {
            $badges = (array) $ep->getSubject();
            $pm = new PermissionManager();
            $shares = BoardShareService::activeSharesByFile();
            foreach ((array) $ep->getParam('filenames') as $filename) {
                $media = \rex_media::get((string) $filename);
                $protection = $media ? $pm->describeMediaCategoryProtection((int) $media->getCategoryId()) : null;
                if ($protection !== null) {
                    $badges[$filename][] = self::lockBadge($protection);
                }
                if (isset($shares[$filename])) {
                    $titles = array_map(static fn (array $s): string => $s['title'], $shares[$filename]);
                    $badges[$filename][] = ['icon' => 'fa-solid fa-share-nodes', 'label' => 'In Freigabe: ' . implode(', ', $titles), 'tone' => 'info'];
                }
            }

            return $badges;
        });
    }

    /** @param array{roles: list<string>, source_id: int, inherited: bool} $protection */
    private static function lockBadge(array $protection): array
    {
        return ['icon' => 'fa-solid fa-lock', 'label' => 'Geschützt: ' . implode(', ', $protection['roles']), 'tone' => 'warning'];
    }

    /** @param array{roles: list<string>, source_id: int, inherited: bool} $protection */
    private static function protectionText(array $protection): string
    {
        $text = 'Nur für: ' . implode(', ', $protection['roles']);
        if ($protection['inherited']) {
            $source = \rex_media_category::get($protection['source_id']);
            $text .= ' – geerbt von „' . ($source ? $source->getName() : '#' . $protection['source_id']) . '“';
        }

        return $text;
    }

    private static function newShareUrl(array $params = []): string
    {
        return rex_url::backendController(array_merge([
            'page' => 'klxm_restricted/shares/list',
            'func' => 'new_share',
        ], $params), false);
    }

    /**
     * Download-Kontingent der Datei: gilt für alle Freigaben zusammen, Dateien in ZIPs zählen mit.
     * Gespeichert wird per rex-api (assets/mediaplace-quota.js), unabhängig vom Speichern der Metadaten.
     */
    private static function quotaField(string $filename): string
    {
        $max = FileQuota::max($filename);
        $id = 'klxm-quota-' . substr(md5($filename), 0, 8);
        $api = rex_url::backendController(\rex_api_klxm_restricted_file_quota::getUrlParams(), false);

        return '<div class="klxm-restricted-quota" data-api="' . rex_escape($api) . '" data-file="' . rex_escape($filename) . '">'
            . '<label class="mp-edit-label" for="' . $id . '">Download-Kontingent</label>'
            . '<p class="klxm-restricted-mp-meta klxm-restricted-quota-state">' . rex_escape(\rex_api_klxm_restricted_file_quota::stateText($filename)) . '</p>'
            . '<div class="klxm-restricted-quota-row">'
            . '<input type="number" min="0" step="1" inputmode="numeric" id="' . $id . '" class="form-control klxm-restricted-quota-max" value="' . ($max > 0 ? $max : '') . '" placeholder="unbegrenzt" aria-describedby="' . $id . '-help">'
            . '<button type="button" class="mp-video-tool" data-klxm-quota="set"><i class="fa-solid fa-check" aria-hidden="true"></i> Speichern</button>'
            . '<button type="button" class="mp-video-tool" data-klxm-quota="reset"' . ($max > 0 ? '' : ' hidden') . ' title="Bisherige Downloads nicht mehr mitzählen"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i> Zähler zurücksetzen</button>'
            . '</div>'
            . '<p class="klxm-restricted-mp-meta" id="' . $id . '-help">Wie oft die Datei insgesamt geladen werden darf – über alle Freigaben, auch in ZIPs. Danach wird sie nicht mehr angeboten. Leer = unbegrenzt.</p>'
            . '<p class="klxm-restricted-quota-msg" role="status" aria-live="polite"></p>'
            . '</div>';
    }

    /** Freigaben dieser Datei mit Downloads, dazu „Freigabe erstellen“ */
    private static function detailTools(string $filename): string
    {
        if ($filename === '') {
            return '';
        }
        $shares = BoardShareService::sharesForFile($filename);

        $media = \rex_media::get($filename);
        $protection = $media ? (new PermissionManager())->describeMediaCategoryProtection((int) $media->getCategoryId()) : null;

        $html = '<div class="mp-edit-field klxm-restricted-mp" data-field-key="klxm_restricted_access">';
        $html .= '<label class="mp-edit-label">Zugriff</label>';
        $html .= $protection === null
            ? '<p class="klxm-restricted-mp-empty"><i class="fa-solid fa-lock-open" aria-hidden="true"></i> Frei zugänglich (Kategorie ohne Schutz).</p>'
            : '<p class="klxm-restricted-mp-protected"><i class="fa-solid fa-lock" aria-hidden="true"></i> ' . rex_escape(self::protectionText($protection)) . '</p>';
        $html .= '</div>';

        $html .= '<div class="mp-edit-field klxm-restricted-mp" data-field-key="klxm_restricted_shares">';
        $html .= '<label class="mp-edit-label">Freigaben</label>';
        if ($shares === []) {
            $html .= '<p class="klxm-restricted-mp-empty">In keiner Freigabe.</p>';
        } else {
            $html .= '<ul class="klxm-restricted-mp-list">';
            foreach ($shares as $share) {
                $editUrl = rex_url::backendController([
                    'page' => 'klxm_restricted/shares/list',
                    'func' => 'edit_share',
                    'share_id' => $share['id'],
                ], false);
                $state = !$share['active'] ? 'inaktiv' : ($share['expired'] ? 'abgelaufen' : 'aktiv');
                $html .= '<li><a href="' . rex_escape($editUrl) . '" target="_blank" rel="noopener">' . rex_escape($share['title']) . '</a>'
                    . '<span class="klxm-restricted-mp-meta">' . $state . ' · '
                    . sprintf('%d× geladen (Freigabe gesamt: %d)', $share['downloads_file'], $share['downloads_total'])
                    . '</span></li>';
            }
            $html .= '</ul>';
        }
        $quickUrl = rex_url::backendController(['page' => 'klxm_restricted/shares/quick', 'files' => $filename], false);
        $reason = SharePermission::reason($filename);
        if ($reason === 'unprotected') {
            $hint = CategoryProtection::canProtect()
                ? 'Erst den Ordner schützen: im Ordnerbaum über ⋮ → <strong>Ordner schützen</strong>.'
                : 'Bitte jemanden mit dem Recht „Ordner schützen“, den Ordner zu schützen.';

            return $html . '<p class="klxm-restricted-mp-hint"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> Teilen nur aus geschützten Ordnern. ' . $hint . '</p></div>';
        }
        if ($reason !== null) {
            return $html . '<p class="klxm-restricted-mp-empty">Teilen nicht möglich – kein Zugriff auf diese Medienkategorie.</p></div>';
        }
        $html .= self::quotaField($filename);
        $html .= '<div class="mp-video-tools">'
            . '<a class="mp-video-tool" href="' . rex_escape($quickUrl) . '" target="_blank" rel="noopener" title="Link, optional mit Passwort – ohne Ausgabeseite"><i class="fa-solid fa-link" aria-hidden="true"></i> Schnell teilen</a>'
            . '<a class="mp-video-tool" href="' . rex_escape(self::newShareUrl(['files' => $filename])) . '" target="_blank" rel="noopener" title="Freigabe mit Ausgabeseite, Anfrageformular und allen Optionen"><i class="fa-solid fa-share-nodes" aria-hidden="true"></i> Freigabe</a>'
            . '</div>';
        $html .= '</div>';

        return $html;
    }
}
