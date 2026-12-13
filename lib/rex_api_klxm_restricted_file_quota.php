<?php

declare(strict_types=1);

use KLXM\Restricted\Media\FileQuota;
use KLXM\Restricted\Media\SharePermission;

/**
 * Download-Kontingent einer Datei setzen oder den Zähler zurücksetzen – aus dem Detailfenster von mediaplace.
 * POST index.php?rex-api-call=klxm_restricted_file_quota&_csrf_token=… mit file, action=set|reset, max
 * Antwort: {ok: bool, message: string, text: string}
 */
class rex_api_klxm_restricted_file_quota extends rex_api_function
{
    protected $published = false;

    public function requiresCsrfProtection(): bool
    {
        return true;
    }

    public function execute(): rex_api_result
    {
        rex_response::cleanOutputBuffers();

        $file = rex_request('file', 'string', '');
        $action = rex_request('action', 'string', 'set');
        $media = rex_media::get($file);
        if ('post' !== rex_request_method() || null === $media || !SharePermission::canShare() || SharePermission::reason($file) === 'access') {
            self::send(false, 'Keine Berechtigung für diese Datei.', $file);
        }

        if ('reset' === $action) {
            FileQuota::reset($file);
            self::send(true, 'Zähler zurückgesetzt – das Kontingent gilt ab jetzt neu.', $file);
        }

        $max = max(0, rex_request('max', 'int', 0));
        FileQuota::set($file, $max);
        self::send(true, $max > 0 ? 'Kontingent gespeichert.' : 'Kontingent entfernt – die Datei ist unbegrenzt ladbar.', $file);
    }

    /** Kurzer Stand für die Anzeige, z. B. „12 von 50 geladen, noch 38“ */
    public static function stateText(string $file): string
    {
        $state = FileQuota::state($file);
        if (null === $state) {
            return 'Kein Kontingent – unbegrenzt.';
        }
        if (0 === $state['remaining']) {
            return sprintf('Ausgeschöpft: %d von %d geladen. Die Datei wird in keiner Freigabe mehr angeboten.', $state['count'], $state['max']);
        }

        return sprintf('%d von %d geladen, noch %d.', $state['count'], $state['max'], $state['remaining']);
    }

    private static function send(bool $ok, string $message, string $file): never
    {
        rex_response::sendJson(['ok' => $ok, 'message' => $message, 'text' => $ok ? self::stateText($file) : '', 'exhausted' => (FileQuota::state($file)['remaining'] ?? 1) === 0]);
        exit;
    }
}
