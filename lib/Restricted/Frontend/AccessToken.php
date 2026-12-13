<?php

declare(strict_types=1);

namespace KLXM\Restricted\Frontend;

use rex;
use rex_addon;
use rex_clang;
use rex_mailer;
use rex_request;
use rex_response;
use rex_sql;

/**
 * Zugang per Link für freigegebene Zugriffsanfragen (auch für Gäste ohne Konto):
 * Token je Anfrage und Artikel, nur als Hash gespeichert, mit Ablauf und Widerruf.
 * Ein gültiger Link öffnet genau diesen Artikel für die laufende Sitzung des Browsers.
 */
final class AccessToken
{
    public const DEFAULT_DAYS = 7;
    private const PARAM = 'klxm_access_token';
    private const SESSION_KEY = 'klxm_restricted_access_tokens';

    public static function table(): string
    {
        return rex::getTable('klxm_restricted_access_token');
    }

    public static function validDays(): int
    {
        $days = (int) rex_addon::get('klxm_restricted')->getConfig('access_token_valid_days', self::DEFAULT_DAYS);

        return $days > 0 ? min($days, 365) : self::DEFAULT_DAYS;
    }

    /**
     * Neuen Zugang für eine Anfrage erzeugen; ältere aktive Zugänge derselben Anfrage werden widerrufen
     *
     * @return array{token: string, url: string, expires_at: string, mail_sent: bool}|null
     */
    public static function issue(int $requestId, string $issuedBy = '', bool $sendMail = true): ?array
    {
        $request = rex_sql::factory()->getArray(
            'SELECT id, article_id, email FROM ' . rex::getTable('klxm_restricted_access_request') . ' WHERE id = ? LIMIT 1',
            [$requestId],
        )[0] ?? null;
        if ($request === null || (int) $request['article_id'] <= 0 || \rex_article::get((int) $request['article_id']) === null) {
            return null;
        }

        self::revoke($requestId, $issuedBy);

        $token = bin2hex(random_bytes(24));
        $expiresAt = rex_sql::datetime(time() + self::validDays() * 86400);
        $sql = rex_sql::factory();
        $sql->setTable(self::table());
        $sql->setValue('request_id', $requestId);
        $sql->setValue('article_id', (int) $request['article_id']);
        $sql->setValue('email', (string) $request['email']);
        $sql->setValue('token_hash', hash('sha256', $token));
        $sql->setValue('expires_at', $expiresAt);
        $sql->setValue('status', 'active');
        $sql->setValue('use_count', 0);
        $sql->setValue('created_by', $issuedBy);
        $sql->setValue('createdate', rex_sql::datetime(time()));
        $sql->insert();

        $url = self::url((int) $request['article_id'], $token);
        $mailSent = $sendMail && self::sendMail((string) $request['email'], (int) $request['article_id'], $url, $expiresAt);

        return ['token' => $token, 'url' => $url, 'expires_at' => $expiresAt, 'mail_sent' => $mailSent];
    }

    /** Alle aktiven Zugänge einer Anfrage widerrufen */
    public static function revoke(int $requestId, string $revokedBy = ''): int
    {
        $sql = rex_sql::factory();
        $sql->setQuery(
            'UPDATE ' . self::table() . ' SET status = ?, revoked_at = ?, revoked_by = ? WHERE request_id = ? AND status = ?',
            ['revoked', rex_sql::datetime(time()), $revokedBy, $requestId, 'active'],
        );

        return $sql->getRows();
    }

    /**
     * Neuester Zugang je Anfrage (für die Übersicht im Backend)
     *
     * @param list<int> $requestIds
     * @return array<int, array<string, mixed>>
     */
    public static function latestForRequests(array $requestIds): array
    {
        if ($requestIds === []) {
            return [];
        }
        $sql = rex_sql::factory();
        $rows = $sql->getArray(
            'SELECT * FROM ' . self::table() . ' WHERE request_id IN (' . $sql->in($requestIds) . ') ORDER BY id ASC',
        );
        $latest = [];
        foreach ($rows as $row) {
            $latest[(int) $row['request_id']] = $row;
        }

        return $latest;
    }

    /**
     * Darf der aktuelle Besucher diesen Artikel per Zugangslink sehen?
     * Ein Token in der Adresse wird geprüft, in der Sitzung gemerkt und aus der Adresse entfernt (Weiterleitung).
     */
    public static function grantsArticle(int $articleId): bool
    {
        \rex_login::startSession();
        $token = trim(rex_request::get(self::PARAM, 'string', ''));
        if ($token !== '') {
            $row = self::findValid($token, $articleId);
            if ($row !== null) {
                $granted = (array) rex_request::session(self::SESSION_KEY, 'array', []);
                $granted[$articleId] = (string) $row['token_hash'];
                rex_request::setSession(self::SESSION_KEY, $granted);
                rex_sql::factory()->setQuery(
                    'UPDATE ' . self::table() . ' SET use_count = use_count + 1, last_used_at = ? WHERE id = ?',
                    [rex_sql::datetime(time()), (int) $row['id']],
                );
                // Token nicht in Adresse, Verlauf und Referer stehen lassen
                rex_response::sendRedirect(rex_getUrl($articleId, rex_clang::getCurrentId(), [], '&'));
            }

            return false;
        }

        $granted = (array) rex_request::session(self::SESSION_KEY, 'array', []);
        $hash = (string) ($granted[$articleId] ?? '');
        if ($hash === '') {
            return false;
        }
        // Bei jedem Aufruf neu prüfen: Ablauf und Widerruf gelten sofort
        $row = rex_sql::factory()->getArray(
            'SELECT id, token_hash FROM ' . self::table() . ' WHERE token_hash = ? AND article_id = ? AND status = ? AND expires_at > ? LIMIT 1',
            [$hash, $articleId, 'active', rex_sql::datetime(time())],
        )[0] ?? null;
        if ($row === null || !hash_equals((string) $row['token_hash'], $hash)) {
            unset($granted[$articleId]);
            rex_request::setSession(self::SESSION_KEY, $granted);

            return false;
        }

        return true;
    }

    /**
     * Wurde in dieser Sitzung ein (nicht mehr) gültiger Link für den Artikel geöffnet? Für die Hinweisseite.
     */
    public static function hasTokenParam(): bool
    {
        return trim(rex_request::get(self::PARAM, 'string', '')) !== '';
    }

    /**
     * Personenbezogene Daten abgelaufener oder widerrufener Zugänge entfernen
     */
    public static function anonymize(string $cutoff): int
    {
        $sql = rex_sql::factory();
        $sql->setQuery(
            'UPDATE ' . self::table() . " SET email = '' WHERE email <> '' AND (expires_at < ? OR (status = 'revoked' AND revoked_at < ?))",
            [$cutoff, $cutoff],
        );

        return $sql->getRows();
    }

    /** @return array<string, mixed>|null */
    private static function findValid(string $token, int $articleId): ?array
    {
        if (!preg_match('/^[a-f0-9]{48}$/', $token)) {
            return null;
        }
        $hash = hash('sha256', $token);
        $row = rex_sql::factory()->getArray(
            'SELECT id, token_hash FROM ' . self::table() . ' WHERE token_hash = ? AND article_id = ? AND status = ? AND expires_at > ? LIMIT 1',
            [$hash, $articleId, 'active', rex_sql::datetime(time())],
        )[0] ?? null;

        return $row !== null && hash_equals((string) $row['token_hash'], $hash) ? $row : null;
    }

    private static function url(int $articleId, string $token): string
    {
        $url = rex_getUrl($articleId, rex_clang::getStartId(), [self::PARAM => $token], '&');
        if (!preg_match('#^https?://#i', $url)) {
            $url = rtrim((string) rex::getServer(), '/') . '/' . ltrim($url, '/');
        }

        return $url;
    }

    private static function sendMail(string $email, int $articleId, string $url, string $expiresAt): bool
    {
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !class_exists(rex_mailer::class)) {
            return false;
        }
        $article = \rex_article::get($articleId);
        $title = $article !== null ? $article->getName() : 'Inhalt';
        $until = date('d.m.Y, H:i', (int) strtotime($expiresAt));
        $siteName = (string) rex::getServerName();
        $footer = trim((string) rex_addon::get('klxm_restricted')->getConfig('share_request_mail_footer', ''));

        $plain = "Guten Tag,\n\nIhre Anfrage für „" . $title . "“ wurde freigegeben. Über diesen Link öffnen Sie die Seite:\n\n"
            . $url . "\n\nDer Link gilt bis " . $until . " Uhr und nur für diese Seite. Bitte geben Sie ihn nicht weiter."
            . ($footer !== '' ? "\n\n" . $footer : '');
        $esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES);
        $html = '<!doctype html><html lang="de"><head><meta charset="UTF-8"></head><body style="margin:0;padding:24px;background:#f3f6fb;font-family:Arial,Helvetica,sans-serif;color:#12202f;">'
            . '<div style="max-width:600px;margin:0 auto;background:#fff;border:1px solid #d8e0ea;border-radius:8px;padding:28px 32px;">'
            . '<h1 style="margin:0 0 12px;font-size:22px;">Ihre Anfrage wurde freigegeben</h1>'
            . '<p style="font-size:15px;line-height:1.6;margin:0 0 18px;">Sie haben jetzt Zugriff auf <strong>' . $esc($title) . '</strong>' . ($siteName !== '' ? ' (' . $esc($siteName) . ')' : '') . '.</p>'
            . '<p style="margin:0 0 18px;"><a href="' . $esc($url) . '" style="display:inline-block;padding:12px 22px;background:#0f6eb8;color:#fff;font-weight:bold;text-decoration:none;border-radius:6px;">Seite öffnen</a></p>'
            . '<p style="font-size:14px;line-height:1.6;margin:0 0 8px;"><strong>Gültig bis:</strong> ' . $esc($until) . ' Uhr – nur für diese Seite. Bitte geben Sie den Link nicht weiter.</p>'
            . '<p style="font-size:12px;line-height:1.6;color:#5f7286;margin:16px 0 0;">Falls der Knopf nicht funktioniert, kopieren Sie diese Adresse in den Browser:<br><span style="word-break:break-all;">' . $esc($url) . '</span></p>'
            . ($footer !== '' ? '<p style="font-size:12px;line-height:1.6;color:#5f7286;margin:16px 0 0;">' . nl2br($esc($footer), false) . '</p>' : '')
            . '</div></body></html>';

        try {
            $mailer = new rex_mailer();
            $mailer->addAddress($email);
            $mailer->Subject = 'Zugriff freigegeben: ' . $title;
            $mailer->isHTML(true);
            $mailer->Body = $html;
            $mailer->AltBody = $plain;

            return (bool) $mailer->send();
        } catch (\Throwable) {
            return false;
        }
    }
}
