<?php

declare(strict_types=1);

use KLXM\Restricted\Media\CategoryProtection;
use KLXM\Restricted\PermissionManager;

/**
 * Medienordner schützen / Schutz aufheben – aus dem Dreipunkt-Menü von mediaplace (MEDIAPLACE_CATEGORY_ACTIONS).
 * POST index.php?rex-api-call=klxm_restricted_media_protect&action=protect|unprotect&category_id=ID&_csrf_token=…
 * Antwort: {ok: bool, message: string}
 */
class rex_api_klxm_restricted_media_protect extends rex_api_function
{
    protected $published = false;

    public function requiresCsrfProtection(): bool
    {
        return true;
    }

    public function execute(): rex_api_result
    {
        rex_response::cleanOutputBuffers();

        $categoryId = rex_request('category_id', 'int', 0);
        $action = rex_request('action', 'string', '');
        $category = rex_media_category::get($categoryId);

        if ('post' !== rex_request_method() || null === $category || !CategoryProtection::canManage($categoryId)) {
            self::send(false, 'Keine Berechtigung für diesen Ordner.');
        }

        $name = $category->getName();
        if ('protect' === $action) {
            if (CategoryProtection::isProtected($categoryId)) {
                self::send(true, '„' . $name . '“ ist bereits geschützt.');
            }
            CategoryProtection::setRoles($categoryId, [PermissionManager::ROLE_SHARE_ONLY]);
            self::send(true, '„' . $name . '“ ist jetzt geschützt – Dateien nur noch über Freigabe-Links erreichbar.');
        }

        if ('unprotect' === $action) {
            if (CategoryProtection::ownRoles($categoryId) === []) {
                self::send(false, self::inheritedText($categoryId, $name));
            }
            CategoryProtection::setRoles($categoryId, []);
            if (CategoryProtection::isProtected($categoryId)) {
                self::send(true, 'Eigene Regeln entfernt. ' . self::inheritedText($categoryId, $name));
            }
            self::send(true, 'Schutz für „' . $name . '“ aufgehoben – die Dateien sind wieder frei erreichbar.');
        }

        self::send(false, 'Unbekannte Aktion.');
    }

    private static function inheritedText(int $categoryId, string $name): string
    {
        $source = rex_media_category::get(CategoryProtection::sourceId($categoryId));

        return $source !== null
            ? '„' . $name . '“ bleibt geschützt, weil der übergeordnete Ordner „' . $source->getName() . '“ geschützt ist. Dort den Schutz aufheben oder unter „Zugriff einstellen …“ eine Ausnahme festlegen.'
            : '„' . $name . '“ hat keinen eigenen Schutz.';
    }

    private static function send(bool $ok, string $message): never
    {
        rex_response::sendJson(['ok' => $ok, 'message' => $message]);
        exit;
    }
}
