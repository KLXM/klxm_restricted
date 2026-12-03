<?php

declare(strict_types=1);

namespace KLXM\Restricted\Backend;

/**
 * Bausteine für Übersicht und Listen im Backend (Kacheln nach Vorbild von upkeep, Styles in assets/backend.css)
 */
final class Ui
{
    /** @param ''|'ok'|'warn'|'violet' $tone */
    public static function icon(string $faIcon, string $tone = ''): string
    {
        return '<span class="kx-icon' . ($tone !== '' ? ' kx-icon--' . $tone : '') . '" aria-hidden="true"><i class="rex-icon ' . rex_escape($faIcon) . '"></i></span>';
    }

    public static function hero(string $title, string $intro, string $iconHtml, string $actionsHtml = ''): string
    {
        return '<div class="kx-hero"><div class="kx-hero-main">' . $iconHtml
            . '<div><h2>' . rex_escape($title) . '</h2>' . ($intro !== '' ? '<p>' . rex_escape($intro) . '</p>' : '') . '</div></div>'
            . ($actionsHtml !== '' ? '<div class="kx-hero-actions">' . $actionsHtml . '</div>' : '') . '</div>';
    }

    public static function tile(string $title, string $iconHtml, string $bodyHtml, string $footHtml = '', string $extraClass = ''): string
    {
        return '<section class="kx-tile' . ($extraClass !== '' ? ' ' . rex_escape($extraClass) : '') . '">'
            . '<div class="kx-tile-head">' . $iconHtml . '<h3>' . rex_escape($title) . '</h3></div>'
            . $bodyHtml
            . ($footHtml !== '' ? '<div class="kx-tile-foot">' . $footHtml . '</div>' : '')
            . '</section>';
    }

    /** @param array<string, string|int> $facts Beschriftung → Wert (Werte werden escaped) */
    public static function facts(array $facts): string
    {
        $html = '<ul class="kx-facts">';
        foreach ($facts as $label => $value) {
            $html .= '<li><span>' . rex_escape((string) $label) . '</span><span>' . rex_escape((string) $value) . '</span></li>';
        }

        return $html . '</ul>';
    }
}
