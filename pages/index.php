<?php

declare(strict_types=1);

namespace KLXM\Restricted;

use rex_addon;
use rex_be_controller;
use rex_view;

$addon = rex_addon::get('klxm_restricted');

$pageTitle = trim((string) $addon->getConfig('backend_menu_title', ''));
if ($pageTitle === '') {
	$pageTitle = $addon->i18n('klxm_restricted_title');
}

echo rex_view::title($pageTitle);

// Render the subpage
rex_be_controller::includeCurrentPageSubPath();
