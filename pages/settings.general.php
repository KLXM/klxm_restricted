<?php

declare(strict_types=1);

namespace KLXM\Restricted;

use rex_addon;
use rex_config_form;
use rex_fragment;

$addon = rex_addon::get('klxm_restricted');

$form = rex_config_form::factory($addon->getName());

$field = $form->addInputField('text', 'backend_menu_title', null, ['class' => 'form-control']);
$field->setLabel('Backend-Menüeintrag: Titel');
$field->setNotice('Optional. Überschreibt den Namen des Addon-Menüeintrags in der REDAXO-Navigation. Leer lassen verwendet den Standardtitel.');

$field = $form->addLinkmapField('login_article');
$field->setLabel('Login Artikel');
$field->setNotice('Der Artikel, auf den Weitergeleitet wird, wenn Rechte fehlen.');

$field = $form->addLinkmapField('redirect_article_after_login');
$field->setLabel('Nach Login hierhin (Standard)');
$field->setNotice('Fallback-Artikel, auf den Weitergeleitet wird, wenn keine `redirect_to` Parameter gesetzt wurde.');

$field = $form->addSelectField('theme_framework');
$field->setLabel('CSS Framework für Formulare');
$select = $field->getSelect();
$select->addOption('Bootstrap', 'bootstrap');
$select->addOption('UIkit 3', 'uikit3');
$select->addOption('Tailwind', 'tailwind');

$field = $form->addInputField('number', 'max_login_attempts', null, ['min' => '1', 'max' => '20', 'class' => 'form-control']);
$field->setLabel('Max. Anmeldeversuche');
$field->setNotice('Anzahl Fehlversuche, bevor ein Konto vorübergehend gesperrt wird (Standard: 5).');
if ((string) $field->getValue() === '') {
    $field->setValue('5');
}

$field = $form->addInputField('number', 'lockout_minutes', null, ['min' => '1', 'max' => '1440', 'class' => 'form-control']);
$field->setLabel('Sperrdauer (Minuten)');
$field->setNotice('Wie lange ein Konto nach zu vielen Fehlversuchen gesperrt bleibt (Standard: 15).');
if ((string) $field->getValue() === '') {
    $field->setValue('15');
}

$field = $form->addInputField('number', 'session_timeout_minutes', null, ['min' => '1', 'max' => '1440', 'class' => 'form-control']);
$field->setLabel('Session Timeout (Minuten)');
$field->setNotice('Inaktivitaetsgrenze fuer DB-Sessions (Standard: 120).');
if ((string) $field->getValue() === '') {
    $field->setValue('120');
}

$field = $form->addInputField('number', 'session_max_lifetime_minutes', null, ['min' => '5', 'max' => '10080', 'class' => 'form-control']);
$field->setLabel('Maximale Session-Laufzeit (Minuten)');
$field->setNotice('Absolute Laufzeit einer Session unabhaengig von Aktivitaet (Standard: 1440).');
if ((string) $field->getValue() === '') {
    $field->setValue('1440');
}

$field = $form->addCheckboxField('require_email_verification');
$field->setLabel('E-Mail-Verifizierung erforderlich');
$field->addOption('Neue Nutzer müssen E-Mail-Adresse bestätigen', '1');

$form->addFieldset('Anfragen');
$field = $form->addInputField('text', 'share_request_notify_email', null, ['class' => 'form-control', 'placeholder' => 'presse@example.org']);
$field->setLabel('Benachrichtigung bei neuer Anfrage an');
$field->setNotice('Eine oder mehrere Adressen (mit Komma getrennt). Bei jeder Anfrage über das Formular einer Freigabe kommt eine kurze Mail mit Freigabe, E-Mail und Angaben. Leer = keine Benachrichtigung; die Anfragen stehen immer unter Medienstatistik.');

$field = $form->addInputField('number', 'request_retention_days', null, ['class' => 'form-control', 'min' => '0', 'max' => '3650']);
$field->setLabel('Anfragen anonymisieren nach (Tagen)');
$field->setNotice('Tage nach Ablauf des persönlichen Links. Danach werden E-Mail, Formularangaben, Browserkennung und Zugangsschlüssel entfernt (auch in der Tabelle „Freigabe-Anfragen“) und Freitexte der Statistik-Angaben geleert; Datum, Freigabe und Zahlen bleiben für die Statistik. 0 = nie (nicht empfohlen). Läuft täglich per Cronjob, ohne Cronjob einmal am Tag beim Aufruf des Backends.');
if ((string) $field->getValue() === '') {
    $field->setValue((string) Media\RequestPrivacy::DEFAULT_DAYS);
}

$form->addFieldset('Rechtliches für Freigaben');
foreach (['imprint' => 'Impressum', 'privacy' => 'Datenschutzerklärung', 'terms' => 'AGB / Nutzungsbedingungen'] as $legalKey => $legalLabel) {
    $field = $form->addLinkmapField('legal_' . $legalKey . '_article');
    $field->setLabel($legalLabel . ' – Seite');
    $field = $form->addInputField('text', 'legal_' . $legalKey . '_url', null, ['class' => 'form-control', 'placeholder' => 'https://…']);
    $field->setLabel($legalLabel . ' – oder Adresse');
}
$field = $form->addRawField('<p class="help-block">Gilt für Schnell-Links aus mediaplace und als Standard für alle Freigaben; eine Freigabe kann eigene Angaben haben. Die Adresse hat Vorrang vor der Seite.</p>');

$form->addFieldset('Schutz');
$field = $form->addCheckboxField('protect_direct_media');
$field->setLabel('Direktzugriff auf /media/ schützen');
$field->addOption('Dateien aus geschützten Medienkategorien auch beim direkten Aufruf /media/datei prüfen (Apache)', '1');
$field->setNotice('Schreibt für jede geschützte Datei eine Regel in media/.htaccess, die den Aufruf über die Zugriffsprüfung leitet; alle anderen Dateien liefert der Webserver weiter direkt aus. Die Liste wird bei Änderungen an Matrix und Medien neu geschrieben. Für nginx siehe README.');

$field = $form->addCheckboxField('allow_guest_access_requests');
$field->setLabel('Zugriffsanfragen von Gästen');
$field->addOption('Nicht eingeloggte Besucher dürfen Zugriffsanfragen stellen', '1');
if ((string) $field->getValue() === '') {
    $field->setValue('1');
}

$field = $form->addSelectField('denied_behavior');
$field->setLabel('Geschützte Seite ohne Zugriff');
$select = $field->getSelect();
$select->addOption('Zur Login-Seite leiten (mit Anfrageformular, wenn Anfragen erlaubt sind)', 'login');
$select->addOption('„Seite nicht gefunden“ (404), wenn für die Seite keine Anfragen erlaubt sind', 'notfound');
if ((string) $field->getValue() === '') {
    $field->setValue('login');
}
$field->setNotice('Mit 404 bleibt verborgen, dass es die Seite gibt. Seiten mit erlaubten Anfragen (Rechte-Matrix: „Anfrage erlaubt“) leiten weiter zur Login-Seite mit Anfrageformular. Wer ein Konto hat, kann sich trotzdem über die Login-Seite anmelden und die Seite danach öffnen.');

$field = $form->addInputField('number', 'access_token_valid_days', null, ['class' => 'form-control', 'min' => '1', 'max' => '365', 'step' => '1']);
$field->setLabel('Zugangslink gültig (Tage)');
$field->setNotice('Beim Freigeben einer Zugriffsanfrage bekommt die Person einen Link per E-Mail, der genau die angefragte Seite öffnet. Leer = ' . \KLXM\Restricted\Frontend\AccessToken::DEFAULT_DAYS . ' Tage.');

$field = $form->addInputField('text', 'share_brand_title', null, ['class' => 'form-control']);
$field->setLabel('Downloadseite Branding: Titel');
$field->setNotice('Optionaler Titel oberhalb der öffentlichen Share- und Pastebin-Seiten.');

$field = $form->addInputField('text', 'share_brand_subtitle', null, ['class' => 'form-control']);
$field->setLabel('Downloadseite Branding: Untertitel');
$field->setNotice('Optionaler kurzer Hinweistext unter dem Titel.');

$field = $form->addInputField('text', 'share_brand_logo', null, ['class' => 'form-control']);
$field->setLabel('Downloadseite Branding: Logo');
$field->setNotice('Optional. Entweder Medienpool-Dateiname oder absolute URL (https://...).');

$field = $form->addInputField('text', 'share_brand_logo_mail', null, ['class' => 'form-control']);
$field->setLabel('E-Mail Branding: Logo (PNG/JPG)');
$field->setNotice('Optional. Entweder Medienpool-Dateiname oder absolute URL (https://...). Erlaubt sind nur PNG/JPG/JPEG für bessere Mailclient-Kompatibilität.');

$field = $form->addInputField('text', 'share_brand_accent', null, ['class' => 'form-control', 'placeholder' => '#0f6eb8']);
$field->setLabel('Downloadseite Branding: Akzentfarbe');
$field->setNotice('Optional, Hex-Farbe z. B. #0f6eb8. Leerlassen nutzt Standardfarben (ohne Lila).');

$field = $form->addInputField('number', 'share_request_valid_days', null, ['min' => '1', 'max' => '60', 'class' => 'form-control']);
$field->setLabel('Standard-Gültigkeit Anfrage-Freigabelink (Tage)');
$field->setNotice('Wird beim Anlegen einer Datei-Freigabe als Default für den E-Mail-Link verwendet.');
if ((string) $field->getValue() === '') {
    $field->setValue('3');
}

$field = $form->addSelectField('share_limit_reached_display');
$field->setLabel('Datei-Kontingent erreicht: Darstellung im Frontend');
$field->setNotice('Legt fest, ob Dateien mit erreichtem Kontingent ausgeblendet oder deaktiviert angezeigt werden.');
$select = $field->getSelect();
$select->addOption('Ausgeblendet', 'hide');
$select->addOption('Deaktiviert anzeigen', 'disabled');
if ((string) $field->getValue() === '') {
    $field->setValue('disabled');
}

$field = $form->addInputField('number', 'share_sticky_offset', null, ['min' => '0', 'max' => '640', 'class' => 'form-control']);
$field->setLabel('Funktionsleiste der Sharing-Seite: Abstand zum oberen Rand (px)');
$field->setNotice('Steuert den Sticky-Top-Abstand der Werkzeugleiste auf der öffentlichen Sharing-Seite. Wenn oben ein festes Header-Element sitzt, hier den gewünschten Abstand eintragen.');
if ((string) $field->getValue() === '') {
    $field->setValue('96');
}

$field = $form->addTextAreaField('share_request_mail_footer', null, ['class' => 'form-control', 'rows' => '4']);
$field->setLabel('E-Mail-Abbinder für Datei-Freigaben');
$field->setNotice('Dieser Text wird an Anfrage-E-Mails angehängt (z. B. Signatur, Firma, Kontakt).');

$fragment = new rex_fragment();
$fragment->setVar('class', 'edit', false);
$fragment->setVar('title', 'Einstellungen', false);
$fragment->setVar('body', $form->get(), false);

echo $fragment->parse('core/page/section.php');

// Datenschutz: letzter Lauf der Anonymisierung
$lastRun = (int) rex_addon::get('klxm_restricted')->getConfig('privacy_last_run', 0);
$lastResult = (array) rex_addon::get('klxm_restricted')->getConfig('privacy_last_result', []);
echo \rex_view::info($lastRun > 0
    ? 'Anonymisierung zuletzt am ' . date('d.m.Y, H:i', $lastRun) . ' Uhr: ' . (int) ($lastResult['requests'] ?? 0) . ' Anfrage(n), ' . (int) ($lastResult['survey'] ?? 0) . ' Statistik-Angabe(n), ' . (int) ($lastResult['access'] ?? 0) . ' Zugriffsanfrage(n)/Zugang(e) anonymisiert.'
    : 'Die Anonymisierung ist noch nicht gelaufen (täglich per Cronjob bzw. beim nächsten Aufruf des Backends).');

// Nach dem Speichern: media/.htaccess an die Einstellung anpassen
Media\DirectAccessGuard::sync();
if (Media\DirectAccessGuard::isEnabled()) {
    $protectedCount = count(Media\DirectAccessGuard::protectedFilenames());
    echo \rex_view::info('Direktzugriff geschützt: ' . $protectedCount . ' Datei(en) aus geschützten Medienkategorien laufen über die Zugriffsprüfung.');
}
