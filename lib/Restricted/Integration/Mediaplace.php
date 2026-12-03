<?php

declare(strict_types=1);

namespace KLXM\Restricted\Integration;

use KLXM\Restricted\Media\BoardShareService;
use KLXM\Restricted\PermissionManager;
use rex;
use rex_addon;
use rex_extension;
use rex_extension_point;
use rex_url;

/**
 * Dateifreigaben direkt aus mediaplace (ab 3.7): „Freigabe erstellen“ für die Mehrfachauswahl und im Detailfenster
 * die Freigaben der Datei mit ihren Downloads. Ohne mediaplace oder ohne Recht passiert nichts.
 */
final class Mediaplace
{
    public static function register(): void
    {
        if (!rex_addon::get('mediaplace')->isAvailable()) {
            return;
        }
        $user = rex::getUser();
        if ($user === null || (!$user->isAdmin() && !$user->hasPerm('klxm_restricted[share]'))) {
            return;
        }

        $addon = rex_addon::get('klxm_restricted');
        \rex_view::addCssFile($addon->getAssetsUrl('mediaplace.css') . '?v=' . $addon->getVersion());

        rex_extension::register('MEDIAPLACE_BATCH_ACTIONS', static function (rex_extension_point $ep): array {
            $actions = (array) $ep->getSubject();
            $actions[] = [
                'label' => 'Schnell teilen',
                'icon' => 'fa-solid fa-link',
                'url' => rex_url::backendController(['page' => 'mediapool/klxm_restricted_quick_share'], false),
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

        rex_extension::register('MEDIAPLACE_DETAIL_TOOLS', static function (rex_extension_point $ep): string {
            return (string) $ep->getSubject() . self::detailTools((string) $ep->getParam('filename'));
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
            'page' => 'mediapool/klxm_restricted_file_share',
            'func' => 'new_share',
        ], $params), false);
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
                    'page' => 'mediapool/klxm_restricted_file_share',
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
        $quickUrl = rex_url::backendController(['page' => 'mediapool/klxm_restricted_quick_share', 'files' => $filename], false);
        if (!\KLXM\Restricted\Media\SharePermission::canShareFile($filename)) {
            return $html . '<p class="klxm-restricted-mp-empty">Teilen nicht möglich – kein Zugriff auf diese Medienkategorie.</p></div>';
        }
        $html .= '<div class="mp-video-tools">'
            . '<a class="mp-video-tool" href="' . rex_escape($quickUrl) . '" target="_blank" rel="noopener" title="Link, optional mit Passwort – ohne Ausgabeseite"><i class="fa-solid fa-link" aria-hidden="true"></i> Schnell teilen</a>'
            . '<a class="mp-video-tool" href="' . rex_escape(self::newShareUrl(['files' => $filename])) . '" target="_blank" rel="noopener" title="Freigabe mit Ausgabeseite, Anfrageformular und allen Optionen"><i class="fa-solid fa-share-nodes" aria-hidden="true"></i> Freigabe</a>'
            . '</div>';
        $html .= '</div>';

        return $html;
    }
}
