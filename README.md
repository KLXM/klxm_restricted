# KLXM Restricted

Dateien sicher teilen, Bereiche schützen, Zugriffe auswerten – für REDAXO 5.

Der Schwerpunkt ist die **Dateifreigabe**: Ihr stellt Dateien aus dem Medienpool auf einer Seite der Website bereit, gebt
sie per geheimem Link frei oder lasst Besucher eine Freigabe anfordern – mit Passwort, Ablaufdatum, Download-Limits,
ZIP-Download, Impressum und AGB je Freigabe und einer Statistik, wer was geladen hat. Dazu kommen eine Rechte-Matrix für
Struktur und Medienpool, ein eigener Login (mit Passkeys) und ein Einmal-Pastebin.

KLXM Restricted ist eine leichte Alternative zu YCom für typische Freigabe- und Schutzszenarien. Mit YCom zusammen
übernimmt es nur das Teilen von Dateien; Anmeldung und Mitglieder bleiben bei YCom.

![Freigabe auf der Website: Dateien nach Rubriken, Vorschau, Einzel- und ZIP-Download, Impressum und AGB im Fuß](https://raw.githubusercontent.com/KLXM/klxm_restricted/assets/frontend-freigabe.png)

## Inhalt

- [Dateien teilen in drei Schritten](#dateien-teilen-in-drei-schritten)
- [Aus mediaplace teilen](#aus-mediaplace-teilen)
- [Einstellungen je Freigabe](#einstellungen-je-freigabe)
- [Impressum, Datenschutz und AGB](#impressum-datenschutz-und-agb)
- [Freigabe anfordern (Formular)](#freigabe-anfordern-formular)
- [Statistik](#statistik)
- [Geschützte Dateien und Kategorien](#geschützte-dateien-und-kategorien)
- [Weitere Funktionen](#weitere-funktionen)
- [Installation und Voraussetzungen](#installation-und-voraussetzungen)
- [Für Entwickler](#für-entwickler)

## Dateien teilen in drei Schritten

1. **Seite anlegen:** In der Struktur eine Seite für die Dateien anlegen (z. B. „Downloads für Partner“) und das Modul
   **KLXM Restricted – Dateiablage** einsetzen. Text, Hinweise oder Bilder drumherum pflegt ihr wie gewohnt. Das Modul
   legt *KLXM Restricted → Setup → Module synchronisieren* an.
2. **Freigabe anlegen:** *Medienpool → Dateiablage teilen → Neue Freigabe*. Das Formular führt in sechs Schritten durch
   Quelle, Dateien, Ausgabeseite, Zugriff, Rechtliches und Anfrageformular. Oder direkt aus mediaplace – siehe unten.
3. **Link weitergeben:** Nach dem Speichern erscheint der Freigabelink. In der Liste der Freigaben kopiert ihr ihn mit
   **Link kopieren** jederzeit wieder.

![Neue Freigabe: nummerierte Schritte, Dateien aus mediaplace schon eingetragen](https://raw.githubusercontent.com/KLXM/klxm_restricted/assets/backend-formular.png)

Nach dem Speichern erscheint der Link mit **Link kopieren** und **Öffnen**, darunter die Liste aller Freigaben:

![Liste der Freigaben mit Gültigkeit, Downloads, Statistik und Link](https://raw.githubusercontent.com/KLXM/klxm_restricted/assets/backend-freigaben.png)

Wer den Link öffnet, sieht die Dateien nach Rubriken, mit Vorschau, Filter, Sortierung, Listen- oder Kachelansicht und
lädt einzeln, ausgewählt oder alles als ZIP. Angemeldete Redakteure sehen die Freigabe auf der Seite immer – zum Prüfen.

> **Frontend:** Die Ausgabe nutzt UIkit 3 (Karten, Modals, Symbole). Auf Websites ohne UIkit muss UIkit eingebunden
> sein, sonst fehlt die Gestaltung.

## Aus mediaplace teilen

Mit [mediaplace](https://github.com/FriendsOfREDAXO/mediaplace) ab 3.7 geht es ohne Umweg über die Freigabe-Seite:

- **Mehrere Dateien:** Auswahl einschalten (Kästchen über dem Raster), Dateien anklicken, unten **Freigabe erstellen**.
  Die Freigabe-Seite öffnet sich in einem neuen Tab mit genau diesen Dateien – auch aus verschiedenen Kategorien.
- **Eine Datei:** Im Detailfenster zeigt **Zugriff**, ob die Datei geschützt ist und für wen, und **Freigaben**, in
  welchen Freigaben sie steckt, ob diese aktiv sind und wie oft die Datei dort geladen wurde. Darunter
  **Freigabe erstellen** für diese eine Datei.
- **Auf einen Blick:** Ein Schloss markiert geschützte Kategorien im Kategoriebaum und geschützte Dateien im Raster,
  ein Teilen-Symbol Dateien in aktiven Freigaben. Der Tooltip nennt Rollen bzw. Freigaben.

| Mehrfachauswahl | Detailfenster |
|---|---|
| ![mediaplace: drei Dateien gewählt, unten „Freigabe erstellen“](https://raw.githubusercontent.com/KLXM/klxm_restricted/assets/mediaplace-auswahl.png) | ![mediaplace: Bereich „Freigaben“ mit Downloads der Datei](https://raw.githubusercontent.com/KLXM/klxm_restricted/assets/mediaplace-detail.png) |

Beides erscheint nur für Benutzer mit dem Recht `klxm_restricted[share]`.

## Einstellungen je Freigabe

| Einstellung | Wirkung |
|---|---|
| **Ausgabeseite** | Seite mit dem Modul, auf der die Dateien erscheinen (Pflicht) |
| **Titel, Beschreibung** | Kopf der Freigabe auf der Website |
| **Quelle** | *Komplette Kategorie* (neue Dateien dort sind automatisch dabei), *Manuelle Gruppierung* (Dateien einer Kategorie mit Rubriken) oder *Kategorisierter Share* (mehrere Rubriken, je Rubrik Dateien beliebiger Kategorien oder eine Kategorie) |
| **Ablauf** | Datum und Uhrzeit, danach ist der Link ungültig |
| **Passwort** | wird vor dem Zugriff abgefragt |
| **Maximale Downloads** | für die ganze Freigabe (Einzel- und ZIP-Downloads zusammen) |
| **Kontingent je Datei** | z. B. eine Datei höchstens 50-mal; danach wird sie nicht mehr angeboten |
| **ZIP-Downloads** | alle, ausgewählte oder einzelne Dateien als ZIP – mit Ordnern je Rubrik |
| **Rechtliches** | Impressum, Datenschutz, AGB und AGB-Bestätigung – siehe unten |
| **Anfrageformular** | ob Besucher ohne Link eine Freigabe anfordern können – siehe unten |

## Impressum, Datenschutz und AGB

Für Freigaben an Kunden, Partner oder Presse lassen sich je Freigabe **Impressum**, **Datenschutzerklärung** und
**AGB / Nutzungsbedingungen** hinterlegen – als Seite der Website oder als Adresse (die Adresse hat Vorrang). Die Links
erscheinen im Fuß der Freigabe, des Anfrageformulars und der Passwort-Abfrage. Alles ist optional.

![Abschnitt „Rechtliches“ einer Freigabe](https://raw.githubusercontent.com/KLXM/klxm_restricted/assets/backend-rechtliches.png)

Mit **AGB vor dem Zugriff bestätigen lassen** sehen Besucher die Dateien erst, nachdem sie die AGB akzeptiert haben –
einmal je Sitzung. Die Bestätigung gilt auch für Downloads: Ein direkter Download-Aufruf ohne Bestätigung wird abgelehnt.

![Abfrage der AGB vor den Dateien](https://raw.githubusercontent.com/KLXM/klxm_restricted/assets/frontend-agb.png)

## Freigabe anfordern (Formular)

Ruft jemand die Seite **ohne** Freigabelink auf, erscheint – wenn aktiviert – ein Anfrageformular. Nach dem Absenden
bekommt die Person einen **persönlichen Link per E-Mail**, der eine einstellbare Zahl von Tagen gilt (Standard 3).

- E-Mail ist immer Pflicht; weitere Felder legt ihr je Freigabe an: Text, Freitext, Checkbox, Auswahl, Optionen,
  Bewertung (Sterne) – jeweils Pflicht oder optional.
- Eigener Hinweistext über dem Formular.
- Schutz vor Spam und Missbrauch: Prüftoken, Zeitfenster, versteckte Felder (Honeypot), Wartezeit je E-Mail und IP.
- Absender, Logo und Fußtext der E-Mail stellt ihr unter *KLXM Restricted → Einstellungen* ein.

![Anfrageformular mit E-Mail und eigenem Feld „Firma“](https://raw.githubusercontent.com/KLXM/klxm_restricted/assets/frontend-anfrage.png)

Ist das Formular aus, sehen Besucher ohne Link nur den Hinweis, dass die Dateien nur mit Freigabelink verfügbar sind.

## Statistik

Jeder Download wird mit Freigabe, Datei, Art (einzeln oder ZIP) und Zeit gezählt. IP-Adressen werden nicht gespeichert –
bei Anfragen nur eine Prüfsumme mit eigenem Salz für die Wartezeit.

- **In der Liste der Freigaben:** Downloads je Freigabe, **Stats** zeigt die meistgeladene Datei und Kategorie.
- **KLXM Restricted → Medienstatistik:** je Freigabe und Zeitraum Anfragen, eindeutige E-Mails, Downloads je Datei mit
  Vorschau und letztem Download, Trend, Export als **CSV** (Downloads, Anfragen) und **PDF-Bericht** (mit pdfout).
- **In mediaplace:** Downloads der Datei je Freigabe im Detailfenster.

![Medienstatistik einer Freigabe](https://raw.githubusercontent.com/KLXM/klxm_restricted/assets/backend-medienstatistik.png)

## Geschützte Dateien und Kategorien

In der **Rechte-Matrix** schützt ihr Medienkategorien für Rollen (z. B. „Alle Angemeldeten“ oder eine eigene Rolle
„Presse“). Der Schutz gilt für Unterkategorien mit, bis eine eigene Regel greift. Dateien darin liefert REDAXO nur
noch an berechtigte Besucher aus – über den Media Manager und `rex_media::isPermitted()`.

**Direktzugriff auf `/media/datei.pdf`:** Diese Adresse liefert der Webserver normalerweise selbst aus, ohne PHP –
die Matrix griffe dort nicht. Zwei Wege:

- Die `.htaccess` von YRewrite leitet mit der Regel `RewriteRule ^media/(.*) …` *alle* Aufrufe von `/media/` über den
  Media Manager. Ist sie aktiv, sind geschützte Dateien auch direkt geschützt.
- Ist sie auskommentiert (häufig, weil sie jede Datei über PHP schickt), schaltet ihr unter *Einstellungen*
  **Direktzugriff auf /media/ schützen** ein. Dann schreibt das AddOn eine Regel nur für die geschützten Dateien in
  `media/.htaccess` und hält die Liste aktuell (Rechte-Matrix, Upload, Verschieben, Umbenennen, Löschen). Alle anderen
  Dateien liefert der Webserver weiter direkt aus. Eigene Regeln in der Datei bleiben erhalten.

**nginx** liest keine `.htaccess`. Dort leitet ihr `/media/` über PHP, z. B.:

```nginx
# alle Dateien unter /media/ über die Zugriffsprüfung (Media Manager) ausliefern
location ~ ^/media/[^/]+$ {
    rewrite ^/media/([^/]+)$ /index.php?rex_media_type=klxm_restricted_file&rex_media_file=$1 last;
}
```

Wichtig: Wer eine Datei in eine **ungeschützte** Kategorie verschiebt, gibt sie frei – das ist gewollt. In mediaplace
zeigt das Schloss jederzeit, was geschützt ist. Freigaben liefern Dateien unabhängig vom Schutz aus (über den
Freigabelink); eine abgelaufene oder gelöschte Freigabe macht nichts dauerhaft frei.

## Weitere Funktionen

- **Rechte-Matrix:** Artikel, Kategorien und Medienkategorien für Rollen freigeben; geschützte Medien liefert der
  Medienpool nur noch an berechtigte Besucher aus.
- **Benutzer, Rollen, Sessions, Zugriffsanfragen:** eigener Login mit Registrierung, Profil und **Passkeys** (WebAuthn);
  Fragmente für UIkit 3, Bootstrap und Tailwind. Admins können sich zum Prüfen als Benutzer anmelden.
- **Pastebin:** Einmal-Notizen mit Passwort, Ablauf, Anhängen und Selbstzerstörung nach dem Abruf.
- **Mit YCom:** Das AddOn erkennt YCom und beschränkt sich auf Freigaben und Schutzregeln; Anmeldung und Mitglieder
  bleiben bei YCom.

## Installation und Voraussetzungen

1. Im Installer laden, installieren, aktivieren.
2. *KLXM Restricted → Setup*: Module synchronisieren (Dateiablage, Login, Profil, Registrierung, Benutzer-Widget).
3. *Einstellungen* prüfen (E-Mail-Absender, Logo, Standard-Gültigkeit der Anfrage-Links).
4. Redakteuren das Recht `klxm_restricted[share]` geben.

| | |
|---|---|
| REDAXO | ab 5.18 |
| PHP | ab 8.4 |
| AddOns | YForm ab 5.0, Medienpool; optional mediaplace (ab 3.7), cronjob (ZIP-Aufräumen), pdfout (PDF-Bericht), YCom |
| Frontend | UIkit 3 |

**Rechte:** `klxm_restricted[share]` für Dateiablage, Medienstatistik und die Funktionen in mediaplace;
`klxm_restricted[pastebin]` für den Pastebin. Matrix, Benutzer, Rollen, Setup und Einstellungen nur für Admins.

**Deinstallation** entfernt alle Tabellen des AddOns (Freigaben, Statistik, Sessions, Passkeys, Anfragen) und die
zugehörigen YForm-Tabellen.

## Für Entwickler

### Freigabe im eigenen Code

```php
use KLXM\Restricted\Media\BoardShareService;

// Ausgabe der Freigabe auf der aktuellen Seite (wie das Modul)
echo BoardShareService::renderForCurrentArticle();          // neueste aktive Freigabe der Seite
echo BoardShareService::renderForCurrentArticle($shareId);  // feste Freigabe

// Freigaben einer Datei mit Downloads
foreach (BoardShareService::sharesForFile('preisliste.pdf') as $share) {
    // ['id', 'title', 'active', 'expired', 'downloads_file', 'downloads_total']
}

// Impressum, Datenschutz und AGB einer Freigabe setzen: Artikel-ID oder Adresse
BoardShareService::saveLegal($shareId, ['imprint' => '11', 'terms' => 'https://example.org/agb', 'terms_required' => true]);
```

Neue Freigaben mit vorausgewählten Dateien öffnet
`index.php?page=mediapool/klxm_restricted_file_share&func=new_share&files=a.pdf,b.jpg`.

### Anbindung an mediaplace

Über die Extension Points von mediaplace (`lib/Restricted/Integration/Mediaplace.php`):
`MEDIAPLACE_BATCH_ACTIONS` (Knopf bei Mehrfachauswahl), `MEDIAPLACE_DETAIL_TOOLS` (Zugriff und Freigaben im
Detailfenster), `MEDIAPLACE_FILE_BADGES` und `MEDIAPLACE_CATEGORY_BADGES` (Schloss und Teilen-Symbol).

```php
// Schutz einer Medienkategorie: null = frei, sonst Rollen und Herkunft der Regel
(new KLXM\Restricted\PermissionManager())->describeMediaCategoryProtection($categoryId);
// Aktive Freigaben je Datei
KLXM\Restricted\Media\BoardShareService::activeSharesByFile();
// media/.htaccess an den Stand anpassen (Einstellung „Direktzugriff schützen“)
KLXM\Restricted\Media\DirectAccessGuard::sync();
```

### Endpunkte

Die Freigabe arbeitet über URL-Parameter und Formular-POSTs auf der Ausgabeseite:

- `klxm_board_share=<token>` – Freigabelink
- `klxm_board_share_download=` `file` (POST, CSRF) · `preview` · `zip_async_create` (POST) · `zip_async_status` ·
  `zip_async_fetch` · `zip_all` · `zip_selected` (POST)
- Anfrage: `klxm_board_share_request=1`, `request_email`, eigene Felder, Prüftoken und Honeypot
- AGB-Bestätigung: `klxm_board_share_terms_submit=1`, `klxm_board_share_terms_accept=1`

Downloads nur per POST mit CSRF-Schutz – Link-Prüfer lösen so keine Downloads aus. ZIPs entstehen asynchron; abgelaufene
ZIP-Aufträge räumt ein Cronjob auf.

rex-api: `klxm_restricted_matrix_update` (Backend, POST `item_type`, `item_id`, `role_id`, `state`) sowie
`klxm_restricted_passkey_login_options`, `…_login_verify`, `…_register_options`, `…_register_verify` (WebAuthn).

## Lizenz und Changelog

[MIT](LICENSE), KLXM Crossmedia GmbH. Änderungen in [CHANGELOG.md](CHANGELOG.md).
