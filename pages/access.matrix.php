<?php

declare(strict_types=1);

namespace KLXM\Restricted;

use rex;
use rex_addon;
use rex_category;
use rex_csrf_token;
use rex_fragment;
use rex_media_category;
use rex_sql;
use rex_url;
use rex_view;

use function in_array;

$addon = rex_addon::get('klxm_restricted');
$ycomActive = rex_addon::get('ycom')->isAvailable();

if ($ycomActive) {
    echo rex_view::info('YCom ist aktiv. Die Struktur-Matrix bleibt ausgeblendet, die Medienpool-Matrix steht für Schutzregeln weiterhin zur Verfügung.');
}

// Generate CSRF Token for the API Call
$csrfToken = rex_csrf_token::factory('rex_api_klxm_restricted_matrix_update')->getValue();
echo '<script>var klxm_matrix_csrf = "' . $csrfToken . '";</script>';

$sql = rex_sql::factory();
$roles = $sql->getArray('SELECT id, name FROM ' . rex::getTable('klxm_restricted_role') . ' ORDER BY name ASC');

// Add pseudo roles for easy configuration
array_unshift($roles, ['id' => PermissionManager::ROLE_GUEST, 'name' => '🚷 Nur nicht eingeloggte Besucher']);
array_unshift($roles, ['id' => PermissionManager::ROLE_LOGGED_IN, 'name' => '🔑 Alle Angemeldeten']);
array_unshift($roles, ['id' => PermissionManager::ROLE_PUBLIC, 'name' => '🌍 Öffentlich (Jeder)']);

$roleTooltips = [
    PermissionManager::ROLE_PUBLIC => 'Alle dürfen zugreifen (eingeloggt und nicht eingeloggt).',
    PermissionManager::ROLE_LOGGED_IN => 'Nur eingeloggte Benutzer dürfen zugreifen.',
    PermissionManager::ROLE_GUEST => 'Nur nicht eingeloggte Besucher dürfen zugreifen. Eingeloggte sind ausgeschlossen.',
    PermissionManager::ROLE_SHARE_ONLY => 'Auf der Website für niemanden direkt erreichbar – nur über Freigabe-Links.',
];

// Helper to fetch directly assigned roles for fast rendering
$pm = new PermissionManager();

// Baum: Zeilen kennen ihren Elternknoten, Kategorien mit Inhalt bekommen einen Auf/Zu-Knopf (assets/matrix-tree.js)
$treeRow = static function (string $node, string $parent, int $depth, string $name, int $id, bool $hasChildren, bool $own): string {
    return '<tr class="kx-tree-row" data-node="' . $node . '" data-parent="' . $parent . '" data-depth="' . $depth . '"'
        . ' data-search="' . htmlspecialchars(mb_strtolower($name . ' ' . $id)) . '"' . ($hasChildren ? ' data-has-children="1"' : '') . ($own ? ' data-own="1"' : '') . '>';
};
$treeCell = static function (int $depth, string $icon, string $name, int $id, bool $hasChildren, bool $own, bool $strong = true): string {
    $label = htmlspecialchars($name);
    $toggle = $hasChildren
        ? '<button type="button" class="kx-tree-toggle" aria-expanded="false" aria-label="Unterpunkte von ' . $label . ' anzeigen"><i class="rex-icon fa-caret-right" aria-hidden="true"></i></button>'
        : '<span class="kx-tree-spacer" aria-hidden="true"></span>';

    return '<td class="kx-tree-cell" style="padding-left: ' . ($depth * 20 + 6) . 'px;">' . $toggle
        . '<i class="rex-icon ' . $icon . '" aria-hidden="true"></i> '
        . ($strong ? '<strong class="kx-tree-name">' . $label . '</strong>' : '<span class="kx-tree-name">' . $label . '</span>')
        . ' <small class="text-muted">[' . $id . ']</small>'
        . ($own ? ' <span class="label label-info kx-own">eigene Regel</span>' : '')
        . '</td>';
};
$treeToolbar = static function (string $id, string $what): string {
    return '<div class="kx-tree-toolbar" data-kx-tree-for="' . $id . '">'
        . '<label class="sr-only" for="' . $id . '-search">' . $what . ' durchsuchen</label>'
        . '<input type="search" class="form-control kx-tree-search" id="' . $id . '-search" placeholder="' . $what . ' durchsuchen (Name oder ID) …" autocomplete="off">'
        . '<button type="button" class="btn btn-default btn-sm" data-kx-tree="expand"><i class="rex-icon fa-plus-square-o" aria-hidden="true"></i> Alle aufklappen</button>'
        . '<button type="button" class="btn btn-default btn-sm" data-kx-tree="collapse"><i class="rex-icon fa-minus-square-o" aria-hidden="true"></i> Alle zuklappen</button>'
        . '<label class="checkbox-inline"><input type="checkbox" data-kx-tree="own"> Nur eigene Regeln</label>'
        . '<span class="kx-tree-count text-muted" role="status" aria-live="polite"></span>'
        . '</div>';
};


$renderStructureMatrix = !$ycomActive;
if ($renderStructureMatrix) {
    $content = $treeToolbar('kx-matrix-structure', 'Struktur') . '<div class="kx-tree-scroll"><table class="table table-hover kx-tree-table" id="kx-matrix-structure">';
    $content .= '<thead><tr>';
    $content .= '<th>Struktur (Kategorie/Artikel)</th>';
    foreach ($roles as $role) {
        $roleId = (int) ($role['id'] ?? 0);
        $roleName = (string) ($role['name'] ?? '');
        $tooltip = $roleTooltips[$roleId] ?? '';
        if ($tooltip !== '') {
            $content .= '<th class="text-center"><span title="' . htmlspecialchars($tooltip) . '">' . htmlspecialchars($roleName) . '</span></th>';
        } else {
            $content .= '<th class="text-center">' . htmlspecialchars($roleName) . '</th>';
        }
    }
    $content .= '<th class="text-center">Zugriff anfragen</th>';
    $content .= '</tr></thead>';
    $content .= '<tbody>';

// Recursive function to render the category tree
$renderCategory = static function (rex_category $category, int $depth = 0) use (&$renderCategory, $roles, $pm, $treeRow, $treeCell) {
    $indent = $depth * 20;

    // Explicit roles
    $assignedRoles = $pm->getRolesForItem('category', $category->getId());
    $inheritedRoles = $pm->getInheritedRolesForCategory($category->getParentId());

    // If no roles are set and none are inherited, it is effectively public by default
    $isPublicDefault = empty($assignedRoles) && empty($inheritedRoles);

    $articlesInCat = array_filter($category->getArticles(false), static fn (\rex_article $a): bool => !$a->isStartArticle());
    $hasChildren = [] !== $category->getChildren(false) || [] !== $articlesInCat;
    $own = [] !== $assignedRoles;
    $html = $treeRow('c' . $category->getId(), $category->getParentId() > 0 ? 'c' . $category->getParentId() : '', $depth, $category->getName(), $category->getId(), $hasChildren, $own);
    $html .= $treeCell($depth, 'rex-icon-category', $category->getName(), $category->getId(), $hasChildren, $own);

    foreach ($roles as $role) {
        $checked = in_array((int) $role['id'], $assignedRoles, true) ? 'checked' : '';
        $disabled = '';
        $opacity = '';
        if ('' === $checked && in_array((int) $role['id'], $inheritedRoles, true)) {
            $checked = 'checked';
            $disabled = 'disabled title="Von übergeordneter Kategorie vererbt"';
            $opacity = 'style="opacity: 0.4;"';
        }
        if ('' === $checked && $isPublicDefault && PermissionManager::ROLE_PUBLIC === $role['id']) {
            $checked = 'checked';
            $disabled = 'disabled title="Standard (Öffentlich vererbt)"';
            $opacity = 'style="opacity: 0.4;"';
        }
        $html .= '<td class="text-center">';
        $html .= '<input type="checkbox" class="klxm-matrix-checkbox" ' . $checked . ' ' . $disabled . ' ' . $opacity . ' aria-label="' . htmlspecialchars($role['name'] . ': ' . $category->getName()) . '" ';
        $html .= 'data-item-type="category" data-item-id="' . $category->getId() . '" data-role-id="' . $role['id'] . '">';
        $html .= '</td>';
    }

    $requestEnabled = in_array(PermissionManager::REQUEST_ENABLED, $pm->getRolesForItem('request_category', $category->getId()), true);
    $html .= '<td class="text-center">';
    $html .= '<input type="checkbox" class="klxm-request-checkbox" ' . ($requestEnabled ? 'checked' : '') . ' aria-label="' . htmlspecialchars('Zugriff anfragen: ' . $category->getName()) . '" ';
    $html .= 'data-item-type="request_category" data-item-id="' . $category->getId() . '" data-role-id="' . PermissionManager::REQUEST_ENABLED . '">';
    $html .= '</td>';
    $html .= '</tr>';

    // Articles inside this category
    foreach ($articlesInCat as $article) {

        $artAssignedRoles = $pm->getRolesForItem('article', $article->getId());
        $artInheritedRoles = $pm->getInheritedRolesForCategory($article->getCategoryId());

        // If neither the article nor its parent category tree has roles, it is effectively public
        $isArtPublicDefault = empty($artAssignedRoles) && empty($artInheritedRoles);

        $artOwn = [] !== $artAssignedRoles;
        $html .= $treeRow('a' . $article->getId(), 'c' . $category->getId(), $depth + 1, $article->getName(), $article->getId(), false, $artOwn);
        $html .= $treeCell($depth + 1, 'rex-icon-article', $article->getName(), $article->getId(), false, $artOwn, false);

        foreach ($roles as $role) {
            $checkedArt = in_array((int) $role['id'], $artAssignedRoles, true) ? 'checked' : '';
            $disabledArt = '';
            $opacityArt = '';
            if ('' === $checkedArt && in_array((int) $role['id'], $artInheritedRoles, true)) {
                $checkedArt = 'checked';
                $disabledArt = 'disabled title="Von übergeordneter Kategorie vererbt"';
                $opacityArt = 'style="opacity: 0.4;"';
            }
            if ('' === $checkedArt && $isArtPublicDefault && PermissionManager::ROLE_PUBLIC === $role['id']) {
                $checkedArt = 'checked';
                $disabledArt = 'disabled title="Standard (Öffentlich vererbt)"';
                $opacityArt = 'style="opacity: 0.4;"';
            }
            $html .= '<td class="text-center">';
            $html .= '<input type="checkbox" class="klxm-matrix-checkbox" ' . $checkedArt . ' ' . $disabledArt . ' ' . $opacityArt . ' aria-label="' . htmlspecialchars($role['name'] . ': ' . $article->getName()) . '" ';
            $html .= 'data-item-type="article" data-item-id="' . $article->getId() . '" data-role-id="' . $role['id'] . '">';
            $html .= '</td>';
        }

        $requestAssigned = in_array(PermissionManager::REQUEST_ENABLED, $pm->getRolesForItem('request_article', $article->getId()), true);
        $requestInherited = !$requestAssigned && $pm->isAccessRequestEnabledForCategory($article->getCategoryId());

        $html .= '<td class="text-center">';
        $html .= '<input type="checkbox" class="klxm-request-checkbox" ' . ($requestAssigned || $requestInherited ? 'checked' : '') . ' aria-label="' . htmlspecialchars('Zugriff anfragen: ' . $article->getName()) . '" ';
        if ($requestInherited) {
            $html .= 'disabled title="Von Kategorie vererbt" style="opacity: 0.4;" ';
        }
        $html .= 'data-item-type="request_article" data-item-id="' . $article->getId() . '" data-role-id="' . PermissionManager::REQUEST_ENABLED . '">';
        $html .= '</td>';
        $html .= '</tr>';
    }

    $children = $category->getChildren(false);
    foreach ($children as $child) {
        $html .= $renderCategory($child, $depth + 1);
    }

    return $html;
};

    // Start parsing root categories
    $rootCategories = rex_category::getRootCategories(false);
    foreach ($rootCategories as $rootCategory) {
        $content .= $renderCategory($rootCategory, 0);
    }

    $content .= '</tbody></table></div>';

    $fragment = new rex_fragment();
    $fragment->setVar('class', 'success', false);
    $fragment->setVar('title', 'Zentrale Rechte-Matrix (Struktur)', false);
    $fragment->setVar('body', $content, false);

    echo $fragment->parse('core/page/section.php');
}

// --- MEDIA CATEGORIES MATRIX ---
// Medienordner zusätzlich: „Nur per Freigabe“ (geschützt, aber für keine Gruppe direkt erreichbar)
$mediaRoles = $roles;
array_splice($mediaRoles, 1, 0, [['id' => PermissionManager::ROLE_SHARE_ONLY, 'name' => '🔗 Nur per Freigabe']]);

$mediaContent = $treeToolbar('kx-matrix-media', 'Medienordner') . '<div class="kx-tree-scroll"><table class="table table-hover kx-tree-table" id="kx-matrix-media">';
$mediaContent .= '<thead><tr>';
$mediaContent .= '<th>Medienpool-Kategorien</th>';
foreach ($mediaRoles as $role) {
    $roleId = (int) ($role['id'] ?? 0);
    $roleName = (string) ($role['name'] ?? '');
    $tooltip = $roleTooltips[$roleId] ?? '';
    if ($tooltip !== '') {
        $mediaContent .= '<th class="text-center"><span title="' . htmlspecialchars($tooltip) . '">' . htmlspecialchars($roleName) . '</span></th>';
    } else {
        $mediaContent .= '<th class="text-center">' . htmlspecialchars($roleName) . '</th>';
    }
}
$mediaContent .= '</tr></thead>';
$mediaContent .= '<tbody>';

// Recursive function to render the media category tree
$renderMediaCategory = static function (rex_media_category $category, int $depth = 0) use (&$renderMediaCategory, $mediaRoles, $pm, $treeRow, $treeCell) {
    $roles = $mediaRoles;
    $indent = $depth * 20;

    // Explicit roles
    $assignedRoles = $pm->getRolesForItem('media_category', $category->getId());
    $inheritedRoles = $pm->getInheritedRolesForMediaCategory($category->getParentId());

    // If no explicit rules on media_category anywhere in tree
    $isPublicDefault = empty($assignedRoles) && empty($inheritedRoles);

    $children = $category->getChildren();
    $own = [] !== $assignedRoles;
    $html = $treeRow('m' . $category->getId(), $category->getParentId() > 0 ? 'm' . $category->getParentId() : '', $depth, $category->getName(), $category->getId(), [] !== $children, $own);
    $html .= $treeCell($depth, 'rex-icon-media-category', $category->getName(), $category->getId(), [] !== $children, $own);

    foreach ($roles as $role) {
        $checked = in_array((int) $role['id'], $assignedRoles, true) ? 'checked' : '';
        $disabled = '';
        $opacity = '';
        if ('' === $checked && in_array((int) $role['id'], $inheritedRoles, true)) {
            $checked = 'checked';
            $disabled = 'disabled title="Von übergeordneter Kategorie vererbt"';
            $opacity = 'style="opacity: 0.4;"';
        }
        if ('' === $checked && $isPublicDefault && PermissionManager::ROLE_PUBLIC === $role['id']) {
            $checked = 'checked';
            $disabled = 'disabled title="Standard (Öffentlich vererbt)"';
            $opacity = 'style="opacity: 0.4;"';
        }
        $html .= '<td class="text-center">';
        $html .= '<input type="checkbox" class="klxm-matrix-checkbox" ' . $checked . ' ' . $disabled . ' ' . $opacity . ' aria-label="' . htmlspecialchars($role['name'] . ': ' . $category->getName()) . '" ';
        $html .= 'data-item-type="media_category" data-item-id="' . $category->getId() . '" data-role-id="' . $role['id'] . '">';
        $html .= '</td>';
    }
    $html .= '</tr>';

    foreach ($children as $child) {
        $html .= $renderMediaCategory($child, $depth + 1);
    }

    return $html;
};

// Start parsing root media categories
$rootMediaCategories = rex_media_category::getRootCategories();
foreach ($rootMediaCategories as $rootMediaCategory) {
    $mediaContent .= $renderMediaCategory($rootMediaCategory, 0);
}

$mediaContent .= '</tbody></table></div>';

$fragmentMedia = new rex_fragment();
$fragmentMedia->setVar('class', 'info', false);
$fragmentMedia->setVar('title', 'Zentrale Rechte-Matrix (Medienpool)', false);
$fragmentMedia->setVar('body', $mediaContent, false);

echo $fragmentMedia->parse('core/page/section.php');
