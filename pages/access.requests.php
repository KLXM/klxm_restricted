<?php

declare(strict_types=1);

namespace KLXM\Restricted;

use KLXM\Restricted\Frontend\AccessToken;
use rex;
use rex_csrf_token;
use rex_request;
use rex_sql;
use rex_url;
use rex_view;

$token = rex_csrf_token::factory('klxm_restricted_requests');
$func = rex_request::get('func', 'string', '');
$requestId = rex_request::get('request_id', 'int', 0);

$actor = rex::getUser()?->getLogin() ?? '';
if ($func !== '' && $requestId > 0) {
    if (!$token->isValid()) {
        echo rex_view::error('Aktion abgelehnt (ungueltiger CSRF-Token).');
    } else {
        $setStatus = static function (string $status) use ($requestId): void {
            $sqlUpdate = rex_sql::factory();
            $sqlUpdate->setTable(rex::getTable('klxm_restricted_access_request'));
            $sqlUpdate->setWhere(['id' => $requestId]);
            $sqlUpdate->setValue('status', $status);
            $sqlUpdate->setValue('updatedate', date('Y-m-d H:i:s'));
            $sqlUpdate->setValue('handled_by', rex::getUser()?->getName() ?? '');
            $sqlUpdate->update();
        };
        // Freigeben (oder neuen Link senden): Zugangslink für genau diesen Artikel erzeugen und per E-Mail schicken
        $currentStatus = (string) (rex_sql::factory()->getArray('SELECT status FROM ' . rex::getTable('klxm_restricted_access_request') . ' WHERE id = ?', [$requestId])[0]['status'] ?? '');
        // Neu laden der Seite soll keinen weiteren Link erzeugen: Freigeben nur bei offenen, neu senden nur bei freigegebenen Anfragen
        if (($func === 'approve' && $currentStatus !== 'open') || ($func === 'resend' && $currentStatus !== 'approved')) {
            echo rex_view::info('Diese Anfrage wurde bereits bearbeitet.');
        } elseif ($func === 'approve' || $func === 'resend') {
            $issued = AccessToken::issue($requestId, $actor);
            if ($issued === null) {
                echo rex_view::error('Für diese Anfrage konnte kein Zugang erstellt werden (Artikel nicht gefunden).');
            } else {
                $setStatus('approved');
                $until = date('d.m.Y, H:i', (int) strtotime($issued['expires_at']));
                echo rex_view::success(
                    ($func === 'resend' ? 'Neuer Zugangslink erstellt, der vorherige gilt nicht mehr. ' : 'Anfrage freigegeben. ')
                    . ($issued['mail_sent'] ? 'Der Link wurde per E-Mail verschickt' : '<strong>Die E-Mail konnte nicht verschickt werden</strong> – bitte den Link selbst weitergeben')
                    . ', gültig bis ' . $until . ' Uhr.'
                    . '<div class="input-group" style="margin-top:8px;max-width:760px;"><input type="text" class="form-control" readonly value="' . htmlspecialchars($issued['url']) . '" aria-label="Zugangslink" onfocus="this.select()">'
                    . '<span class="input-group-addon">nur jetzt sichtbar</span></div>'
                );
            }
        } elseif ($func === 'revoke') {
            $count = AccessToken::revoke($requestId, $actor);
            echo $count > 0 ? rex_view::success('Zugang widerrufen – der Link funktioniert nicht mehr.') : rex_view::info('Es gab keinen aktiven Zugang.');
        } elseif ($func === 'reject') {
            AccessToken::revoke($requestId, $actor);
            $setStatus('rejected');
            echo rex_view::success('Anfrage abgelehnt.');
        }
    }
}

$filter = rex_request::get('status_filter', 'string', 'open');
$allowedFilter = ['open', 'approved', 'rejected', 'all'];
if (!in_array($filter, $allowedFilter, true)) {
    $filter = 'open';
}

$sql = rex_sql::factory();
$query = 'SELECT r.id, r.article_id, r.user_id, r.email, r.message, r.status, r.createdate, r.updatedate, r.handled_by, u.firstname, u.lastname '
    . 'FROM ' . rex::getTable('klxm_restricted_access_request') . ' r '
    . 'LEFT JOIN ' . rex::getTable('klxm_restricted_user') . ' u ON u.id = r.user_id';
$params = [];
if ($filter !== 'all') {
    $query .= ' WHERE r.status = ?';
    $params[] = $filter;
}
$query .= ' ORDER BY r.createdate DESC';
$rows = $sql->getArray($query, $params);
$tokens = AccessToken::latestForRequests(array_map('intval', array_column($rows, 'id')));

$filterLinks = [];
foreach ($allowedFilter as $filterOption) {
    $url = rex_url::backendController([
        'page' => 'klxm_restricted/access/requests',
        'status_filter' => $filterOption,
    ]);
    $label = strtoupper($filterOption);
    if ($filterOption === 'all') {
        $label = 'ALLE';
    }
    $filterLinks[] = $filterOption === $filter ? '<strong>' . $label . '</strong>' : '<a href="' . $url . '">' . $label . '</a>';
}

echo '<p>Status: ' . implode(' | ', $filterLinks) . '</p>';
echo '<p class="help-block"><strong>Freigeben</strong> erstellt einen Zugangslink für genau die angefragte Seite und schickt ihn per E-Mail (gültig ' . AccessToken::validDays() . ' Tage, einstellbar unter Einstellungen). Der Link öffnet die Seite auch ohne Konto. <strong>Widerrufen</strong> sperrt ihn sofort.</p>';

if (count($rows) === 0) {
    echo rex_view::info('Keine Zugriffsanfragen vorhanden.');
    return;
}

$table = '<table class="table table-striped table-hover">';
$table .= '<thead><tr>'
    . '<th>ID</th>'
    . '<th>Inhalt</th>'
    . '<th>Nutzer / E-Mail</th>'
    . '<th>Nachricht</th>'
    . '<th>Status</th>'
    . '<th>Zugang</th>'
    . '<th>Erstellt</th>'
    . '<th>Aktion</th>'
    . '</tr></thead><tbody>';

foreach ($rows as $row) {
    $articleId = (int) $row['article_id'];
    $article = \rex_article::get($articleId);
    $articleLabel = $article ? $article->getName() . ' [' . $articleId . ']' : 'Artikel ' . $articleId;

    $userLabel = trim((string) ($row['firstname'] ?? '') . ' ' . (string) ($row['lastname'] ?? ''));
    if ($userLabel === '') {
        $userLabel = '-';
    }
    $email = (string) $row['email'];
    $message = nl2br(htmlspecialchars((string) ($row['message'] ?? '')));
    $status = (string) $row['status'];

    $actionUrl = static fn (string $action): string => rex_url::backendController(array_merge([
        'page' => 'klxm_restricted/access/requests',
        'func' => $action,
        'request_id' => (int) $row['id'],
        'status_filter' => $filter,
    ], $token->getUrlParams()));

    $access = $tokens[(int) $row['id']] ?? null;
    $accessLabel = '–';
    $accessActive = false;
    if ($access !== null) {
        $expired = strtotime((string) $access['expires_at']) <= time();
        $accessActive = $access['status'] === 'active' && !$expired;
        $uses = (int) $access['use_count'];
        $usesLabel = $uses > 0 ? $uses . '× geöffnet, zuletzt ' . date('d.m.Y', (int) strtotime((string) $access['last_used_at'])) : 'noch nicht geöffnet';
        if ($access['status'] === 'revoked') {
            $accessLabel = '<span class="label label-default">widerrufen</span><br><small>' . htmlspecialchars($usesLabel) . '</small>';
        } elseif ($expired) {
            $accessLabel = '<span class="label label-default">abgelaufen</span><br><small>am ' . date('d.m.Y', (int) strtotime((string) $access['expires_at'])) . ', ' . htmlspecialchars($usesLabel) . '</small>';
        } else {
            $accessLabel = '<span class="label label-success">aktiv</span><br><small>bis ' . date('d.m.Y, H:i', (int) strtotime((string) $access['expires_at'])) . ' Uhr, ' . htmlspecialchars($usesLabel) . '</small>';
        }
    }

    $actions = [];
    if ($status === 'open') {
        $actions[] = '<a class="btn btn-xs btn-success" href="' . $actionUrl('approve') . '" title="Zugangslink erstellen und per E-Mail senden">Freigeben</a>';
        $actions[] = '<a class="btn btn-xs btn-danger" href="' . $actionUrl('reject') . '">Ablehnen</a>';
    } elseif ($status === 'approved') {
        $actions[] = '<a class="btn btn-xs btn-default" href="' . $actionUrl('resend') . '" data-confirm="Neuen Link erstellen und senden? Der bisherige Link gilt dann nicht mehr.">Neuen Link senden</a>';
        if ($accessActive) {
            $actions[] = '<a class="btn btn-xs btn-danger" href="' . $actionUrl('revoke') . '" data-confirm="Zugang widerrufen? Der Link funktioniert danach nicht mehr.">Widerrufen</a>';
        }
    }
    $actions = $actions === [] ? '-' : implode(' ', $actions);

    $table .= '<tr>'
        . '<td>' . (int) $row['id'] . '</td>'
        . '<td>' . htmlspecialchars($articleLabel) . '</td>'
        . '<td>' . htmlspecialchars($userLabel) . '<br><small>' . htmlspecialchars($email) . '</small></td>'
        . '<td>' . $message . '</td>'
        . '<td>' . htmlspecialchars($status) . '</td>'
        . '<td>' . $accessLabel . '</td>'
        . '<td>' . htmlspecialchars((string) $row['createdate']) . '</td>'
        . '<td>' . $actions . '</td>'
        . '</tr>';
}

$table .= '</tbody></table>';

echo $table;
