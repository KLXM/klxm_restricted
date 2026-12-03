<?php

declare(strict_types=1);

/*
 * Alte Adressen (bis 2.5 unter „Medienpool“) auf die neuen Seiten im AddOn umleiten – Parameter bleiben erhalten.
 */

$map = [
    'mediapool/klxm_restricted_file_share' => 'klxm_restricted/shares/list',
    'mediapool/klxm_restricted_quick_share' => 'klxm_restricted/shares/quick',
    'mediapool/klxm_restricted_protect' => 'klxm_restricted/folders',
];
$target = $map[rex_be_controller::getCurrentPage()] ?? 'klxm_restricted/overview';
$params = $_GET;
unset($params['page']);
rex_response::sendRedirect(rex_url::backendPage($target, $params, false));
