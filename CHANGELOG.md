# Changelog

Alle nennenswerten Änderungen an diesem Addon werden in dieser Datei dokumentiert.

## [Unreleased]

## [2.9.2] - 2026-12-15

### Behoben
- **Eingeloggte Frontend-Nutzer bekamen bei jedem Seitenaufruf einen Fehler.** `SessionStore::touchCurrentSession()` mischte benannte und positionelle SQL-Parameter, PDO bricht dabei mit `HY093` ab.

### Geändert
- **Session nur bei Bedarf:**
  - Bisher startete jede Frontend-Seite eine PHP-Session. Jeder Besucher bekam dadurch ein Cookie, Seiten ließen sich nicht zwischenspeichern, und parallele Aufrufe warteten auf die Session-Sperre.
  - Jetzt wird eine Session nur fortgesetzt, wenn der Browser schon ein Session-Cookie mitbringt (z. B. nach Login, Formular mit CSRF-Token oder Freigabelink).
  - Login, Passkey-Login und Impersonation starten die Session selbst.
- **Aufräumen höchstens alle fünf Minuten:**
  - Abgelaufene Sitzungen und Pastebin-Einträge wurden bei jedem Seitenaufruf mit vier schreibenden Abfragen bereinigt. Das geschieht jetzt höchstens alle fünf Minuten (Zeitstempel im AddOn-Cache).
  - Für eingeloggte Nutzer werden abgelaufene Sitzungen weiterhin sofort entfernt, bevor die eigene geprüft wird.

## [2.9.1] - 2026-12-14

### Behoben
- **Direktzugriff auf /media/ schützen: Media-Manager-Bilder lieferten 404.** Sobald das AddOn `media/.htaccess` mit `RewriteEngine On` schreibt, gelten die Regeln der Haupt-`.htaccess` für `/media/` nicht mehr – Adressen wie `/media/<typ>/<datei>` (YRewrite-Schema) fanden keine Datei. Der Block leitet diese Adressen jetzt selbst an den Media Manager weiter. Nach dem Update wird der Block beim nächsten Aufruf einmal neu geschrieben.

## [2.9.0] - 2026-12-13

### Neu
- **Zugriffsanfragen: Freigeben erzeugt einen echten Zugang** (Issue #1). Beim Freigeben einer Anfrage auf eine geschützte Seite entsteht ein Zugangslink für genau diesen Artikel, auch für Gäste ohne Konto. Er wird per E-Mail verschickt und einmal im Backend angezeigt. Token nur als SHA-256-Hash gespeichert, Vergleich mit `hash_equals`, Ablauf einstellbar (Einstellungen → *Zugangslink gültig*, Standard 7 Tage). Beim Öffnen wird der Zugang in der Sitzung gemerkt und der Token aus der Adresse entfernt; Ablauf und Widerruf gelten sofort.
- Spalte **Zugang** in der Liste (aktiv/abgelaufen/widerrufen, Aufrufe), Aktionen **Widerrufen** und **Neuen Link senden**. Ablehnen widerruft einen laufenden Zugang. Neu laden der Seite erzeugt keinen weiteren Link.
- Neue Tabelle `klxm_restricted_access_token`, Klasse `Frontend\AccessToken`.
- **Einstellung „Geschützte Seite ohne Zugriff“:** wie bisher zur Login-Seite leiten (Standard) oder „Seite nicht gefunden“ (404) ausgeben, wenn für die Seite keine Anfragen erlaubt sind. Seiten mit „Anfrage erlaubt“ leiten weiter zur Login-Seite mit Anfrageformular; gültige Zugangslinks funktionieren in beiden Fällen. Die 404-Seite ist die Fehlerseite der Domain (YRewrite) bzw. der Struktur.

### Geändert
- **Datenschutz:** E-Mail-Adresse und Nachricht erledigter Zugriffsanfragen werden nach der Frist für Anfragen gelöscht, sobald kein Zugang mehr läuft (bisher blieben sie dauerhaft gespeichert).

## [2.8.0] - 2026-12-13

### Neu
- **Reihenfolge der Dateien je Freigabe** (Ganze Kategorie, Schritt 2): *Nach Titel* (Standard, natürlich sortiert), *Nach Dateiname* oder *Selbst festlegen* – Dateien per Drag & Drop oder mit Pfeiltasten ordnen (auch per Tastatur, mit Ansage für Screenreader). Neue Dateien im Ordner erscheinen am Ende, beim Umbenennen in mediaplace bleibt der Platz erhalten. Neue Spalten `file_sort` und `file_order`. Hinweis im Formular: Auf das ZIP wirkt sich die Reihenfolge nicht aus, dort sortiert das Programm der Empfänger.

## [2.7.2] - 2026-12-13

### Neu
- **Fragen-Baukasten für die Statistik-Angaben:** Statt einer Textliste mit `|` gibt es je Frage einen Kasten mit Fragetext, Art (Auswahl oder freie Antwort) und den Antworten, eine je Zeile. Fragen hinzufügen, verschieben, löschen. Gespeichert wird im bisherigen Format, bestehende Freigaben bleiben unverändert.

### Behoben
- **Leerer Ordner:** Bei einer Freigabe „Ganze Kategorie“ mit noch leerem Ordner fehlten beim Anlegen und Bearbeiten die Schritte 2 bis 7. Jetzt erscheint das ganze Formular mit dem Hinweis „der Ordner ist noch leer“.
- **Papierkorb bei Zeilen:** In „Kontingent je Datei“ und „Zusätzliche Felder“ ließ sich die letzte Zeile nicht entfernen (sie wurde nur geleert). Außerdem gingen nach dem Entfernen einer Kontingent-Zeile die folgenden beim Speichern verloren.

### Geändert
- **Zusätzliche Felder im Anfrageformular:** starten leer statt mit drei leeren Zeilen und sind erklärt (Angaben zur Person, werden mit der E-Mail-Adresse gelöscht, nicht für die Statistik). Der technische Schlüssel entfällt im Formular und wird aus der Beschriftung gebildet; verständliche Arten (Textzeile, Textfeld, Auswahlliste, Ankreuzen, Häkchen, Sterne 1–5), das Feld für Antworten erscheint nur bei Auswahl.

## [2.7.1] - 2026-12-13

### Geändert
- **Reihenfolge bei Freigaben aus einer Medienkategorie:** nach Titel (natürliche Sortierung, „2 …“ vor „10 …“), ohne Titel nach Dateiname. Die Reihenfolge lässt sich so über nummerierte Titel im Medienpool steuern. Auch die Sortierung durch Besucher ist jetzt natürlich.

### Behoben
- **Vorschau offline:** Angemeldete REDAXO-Benutzer sahen auf einer offline geschalteten Freigabe keine Vorschaubilder und konnten keine Dateien laden („Freigabe nicht gefunden.“). Gäste erhalten weiterhin 404.

## [2.7.0] - 2026-12-13

### Neu
- **Statistik-Angaben im Anfrageformular (Pflicht):** Schritt 7 bietet jetzt *Nicht fragen*, *Im Anfrageformular – Pflicht* und *Vor den Dateien – freiwillig*. Im Anfrageformular stehen die Fragen unter der E-Mail-Adresse (bis 8 Antworten untereinander, mehr als Liste, nur eine Antwort); erst wenn alle beantwortet sind, geht der Link raus. Die Angaben werden ohne E-Mail-Adresse gespeichert, bleiben nach der Anonymisierung erhalten und sind mit allen Downloads über den persönlichen Link verknüpft – auch in einer neuen Sitzung. Wer den allgemeinen Freigabelink ohne Anfrage öffnet, wird freiwillig vor den Dateien gefragt.
- **Download-Kontingent je Datei:** gilt über alle Freigaben, Einzel- und ZIP-Downloads (jede Datei im ZIP zählt einmal). Festlegen im Detailfenster von mediaplace oder unter *Dateien teilen → Download-Kontingente* (Stand, ändern, Zähler zurücksetzen, entfernen). Ausgeschöpfte Dateien werden nicht mehr angeboten und fehlen im ZIP. Kontingente der Freigabe gelten weiter, es zählt das zuerst erschöpfte. Beim Umbenennen (mediaplace) wandert das Kontingent mit, beim Löschen wird es entfernt. Neue Tabelle `klxm_restricted_file_quota`, Klasse `FileQuota`, rex-api `klxm_restricted_file_quota`.
- **PDF-Bericht neu** (mit pdfout): Kennzahlen, Statistik-Angaben mit Anteilen, Downloads nach Angaben, Dateien mit Kontingent, Verlauf nach Monaten – ohne E-Mail-Adressen. Knopf auch neben „CSV Statistik-Angaben“.
- **Online / offline je Freigabe:** Schalter im Formular (Schritt 3) und *Online schalten* / *Offline nehmen* in der Liste (mit Status-Spalte). Offline sehen Besucher auf der Seite nichts, Links und Downloads sind gesperrt; angemeldete Redakteure sehen eine Vorschau mit Hinweis. Das Modul bietet auch Offline-Freigaben zur Auswahl an (Modul unter *Setup → Module synchronisieren* aktualisieren).
- **mediaplace:** Geschützte Ordner zeigen ein Schloss statt des Ordnersymbols.

### Geändert
- **Neue Freigaben starten offline** (bisher sofort aktiv). Bestehende Freigaben bleiben, wie sie sind.
- Auswahlfragen mit vielen Antworten (z. B. 23 Institutionen) werden in der Auswertung als Auswahl gezeigt, nicht als Freitext – maßgeblich ist jetzt die Fragenliste der Freigabe.
- Anfrageformular: Nach einem Fehler bleiben E-Mail-Adresse und Statistik-Angaben ausgefüllt.

### Behoben
- Dateiliste der Freigabe in schmalen Inhaltsbereichen (z. B. neben einer Seitenleiste): Die Spalte „Titel / Datei“ fiel auf 0 Pixel zusammen. Spalten werden jetzt nach der Breite des Inhaltsbereichs ausgeblendet (Container Queries), nicht nach der Fensterbreite.

## [2.6.0] - 2026-12-03

### Neu
- **Rechte-Matrix als Baum:** Kategorien und Medienordner lassen sich auf- und zuklappen (anfangs nur die oberste Ebene und der Weg zu eigenen Regeln). **Live-Suche** nach Name oder ID zeigt Treffer samt übergeordneten Kategorien und hebt sie hervor; dazu „Alle aufklappen“, „Alle zuklappen“ und „Nur eigene Regeln“. Der Tabellenkopf bleibt beim Scrollen stehen, eigene Regeln sind markiert.
- **Geschützte Ordner:** Die Ordnerauswahl zeigt die Ordnerstruktur wie im Medienpool (nur Ordner mit Zugriff) und hat eine Suche; geschützte Ordner sind sichtbar, aber gesperrt.

### Barrierefreiheit
- Alle Kästchen der Rechte-Matrix haben eine Beschriftung (Rolle und Kategorie), Auf/Zu-Knöpfe melden ihren Zustand.

## [2.5.0] - 2026-12-03

### Neu
- **Ordner schützen aus mediaplace (ab 3.8):** im Dreipunkt-Menü eines Ordners „Ordner schützen“ (ein Klick, mit Rückfrage), „Schutz aufheben“ (nennt betroffene Freigaben und geerbten Schutz) und „Zugriff einstellen …“ (Gruppen, öffentliche Ausnahme unter geschütztem Ordner).
- Neues Recht **`klxm_restricted[protect]`**: Redakteure schützen Ordner, auf die sie im Medienpool Zugriff haben – unabhängig vom Recht zum Teilen.
- Neue Gruppe **„Nur per Freigabe“** für Medienkategorien: auf der Website für niemanden direkt erreichbar, nur über Freigabe-Links (auch in der Rechte-Matrix).
- `CategoryProtection` (isProtected, setRoles, …) und `SharePermission::reason()`.

### Geändert
- **Teilen nur aus geschützten Ordnern** – immer, ohne Ausnahme. Dateien aus ungeschützten Ordnern werden beim Schnell-Teilen nicht übernommen, Freigaben mit ihnen lassen sich nicht speichern, im Detailfenster von mediaplace steht ein Hinweis statt der Knöpfe. Die Ordnerauswahl der Freigabe warnt bei ungeschützten Ordnern.
- „Nur nicht Angemeldete“ gilt nicht mehr als Schutz (Besucher ohne Anmeldung kommen an die Dateien).

- **Backend neu gegliedert (nach Vorbild von upkeep):** *Übersicht* mit Kacheln und Hinweisen; *Dateien teilen* (Freigaben, Statistik und Anfragen, Schnell teilen); *Geschützte Ordner*; *Zugriff* (Rechte-Matrix, Rollen, Benutzer, Sessions, Zugriffsanfragen); *Pastebin*; *Einstellungen* (Allgemein, Setup); *Hilfe* (Handbuch, Technik). Die Freigaben liegen nicht mehr im Medienpool; alte Adressen leiten um. Unterseiten ohne Recht werden ausgeblendet – wer nur Ordner schützen darf, sieht nur *Geschützte Ordner*.

### Sicherheit
- Die Rechte-Matrix-API prüft jetzt CSRF-Token und Admin-Recht. Bisher konnte jeder angemeldete Backend-Benutzer Regeln ändern.

## [2.4.0] - 2026-12-03

### Neu
- **Anonymisierung von Anfragen (DSGVO):** nach einer Frist (Standard 90 Tage nach Ablauf des persönlichen Links) werden E-Mail, Formularangaben, Browserkennung, IP-Prüfsumme und Zugangsschlüssel entfernt; Freitext-Antworten der Statistik-Angaben ebenso, Auswahl-Antworten bleiben. Täglicher Cronjob (wird angelegt), Rückfall einmal am Tag beim Aufruf des Backends, letzter Lauf in den Einstellungen.
- **YForm-Tabelle „Freigabe-Anfragen“:** jede Anfrage zusätzlich als YForm-Datensatz (Suche, Filter, Export), Angaben lesbar, ohne Zugangsschlüssel; wird mit anonymisiert.
- Benachrichtigungsmail nennt die Feldbeschriftungen statt interner Schlüssel.

### Sicherheit
- **Teilen nur, was man im Medienpool sehen darf:** Dateien und Kategorien ohne Medienpool-Zugriff des Benutzers lassen sich nicht mehr teilen (vorher reichte der Dateiname in der Adresse). Schnell-Teilen übernimmt sie nicht, Freigaben mit solchen Dateien werden nicht gespeichert, mediaplace zeigt den Knopf nicht.

### Doku
- README: „Wer darf teilen?“, „Datenschutz: Anfragen speichern und anonymisieren“ mit Textbaustein für die Datenschutzerklärung; Redakteurs-Handbuch: Rechte und Datenschutz.

### Auslieferung
- Kein Installer-Upload mehr: Zu jedem Release hängt ein Workflow ein installierbares ZIP mit Composer-Paketen an (manuelle Installation).

## [2.3.0] - 2026-12-03

### Neu
- **Schnell teilen** aus mediaplace (Mehrfachauswahl und Detailfenster): Link ohne Ausgabeseite, optional Passwort, Gültigkeit (7/30/90 Tage, unbegrenzt) und kurzer Hinweis. Eigene, moderne Seite für die Empfänger (ohne Template und UIkit, mobil, dunkler Modus, Vorschaubilder, „Alle herunterladen“ als ZIP); in der Liste als „Schnell-Link“ bearbeitbar.
- **Rechtliches zentral** (Einstellungen): Impressum, Datenschutz, AGB als Seite oder Adresse – für Schnell-Links und als Standard aller Freigaben; je Freigabe überschreibbar.
- **Benachrichtigung bei neuer Anfrage** an eine oder mehrere Adressen (Einstellungen → Anfragen).
- **Spamschutz durch upkeep** (ab 3.4) für das Anfrageformular, wenn installiert.

### Behoben
- Downloads passwortgeschützter Freigaben wurden abgelehnt: der Download-Weg berücksichtigte das in der Sitzung eingegebene Passwort nicht.
- Links mit `&amp;` statt `&` (Trenner aus der PHP-Konfiguration) – betraf Download- und Pastebin-Adressen.

## [2.2.0] - 2026-12-03

### Neu
- **Statistik-Angaben je Freigabe** (optional): freiwilliger Fragebogen vor den Dateien („Zu statistischen Zwecken …“), Fragen als Liste (Freitext oder Auswahl), „Überspringen“ immer möglich, einmal je Sitzung. Downloads werden mit den Angaben verknüpft.
- **Auswertung je Freigabe** in der Medienstatistik: Downloads als Vorgänge (ein ZIP zählt einmal), einzeln/ZIP, Dateien, Länder, Verlauf nach Tagen, Wochentag, Uhrzeit, Verteilung der Angaben und Downloads nach Angaben; CSV-Export der Statistik-Angaben.
- **Land** je Download und Angabe, wenn der Server es mitliefert (Cloudflare, CloudFront, GeoIP) – ohne IP und ohne externen Dienst.

### Behoben
- „Rubriken frei zusammenstellen“: Beim Speichern gingen alle Dateien verloren, die nicht in der oben gewählten Medienkategorie lagen – damit auch Dateien aus mediaplace aus anderen Kategorien. Jetzt zählt jede vorhandene Datei.

## [2.1.0] - 2026-12-03

### Neu
- **mediaplace** (ab 3.7): Bei Mehrfachauswahl „Freigabe erstellen“ – die Freigabe-Seite öffnet sich mit den gewählten Dateien (auch aus verschiedenen Kategorien). Im Detailfenster einer Datei: in welchen Freigaben sie steckt, Status und Downloads, dazu „Freigabe erstellen“ für die Datei.
- **Rechtliches je Freigabe:** Impressum, Datenschutzerklärung und AGB als Seite oder Adresse; Links im Fuß von Freigabe, Anfrageformular und Passwort-Abfrage.
- **AGB-Bestätigung** (optional je Freigabe): Dateien erst nach Akzeptieren der AGB, einmal je Sitzung; gilt auch für direkte Download-Aufrufe.
- Neue Freigabe mit vorausgewählten Dateien per `func=new_share&files=a.pdf,b.jpg`.
- `BoardShareService::sharesForFile()`, `filesOfShare()`, `saveLegal()`, `legalLinks()`.
- `update.php` ergänzt neue Spalten bei bestehenden Installationen.
- **Schutz in mediaplace sichtbar:** Schloss an geschützten Medienkategorien und Dateien, Teilen-Symbol an Dateien in aktiven Freigaben; im Detailfenster „Zugriff“ mit Rollen und Herkunft der Regel.
- **Direktzugriff auf `/media/` schützen** (Einstellung, Apache): Regel nur für geschützte Dateien in `media/.htaccess`, automatisch aktuell bei Matrix- und Medienänderungen; Media-Manager-Typ `klxm_restricted_file`. nginx-Beispiel im README.

### Geändert
- **Formular „Dateiablage teilen“ neu aufgebaut:** nummerierte Schritte (Quelle, Dateien, Ausgabe, Zugriff, Rechtliches, Anfrageformular), Quelle als Auswahlkarten, Speichern-Leiste bleibt sichtbar, verständlichere Texte. Nach dem Anlegen: Link mit „Kopieren“ und „Öffnen“ statt erneut des Formulars (keine doppelten Freigaben). Rubrik ohne Namen heißt „Dateien“ statt verworfen zu werden.
- README und Redakteurs-Handbuch neu, mit Screenshots (Branch `assets`).
- Überflüssige `use`-Anweisungen in `rex_api_klxm_restricted_matrix_update` entfernt (PHP-Warnungen).
- Installer-Workflow bündelt die Composer-Pakete (WebAuthn für Passkeys) im Release.

## [2.0.0] - 2026-07-27

### Neu
- Neues Filesharing im Mediapool mit artikelgebundenem Freigabe-Workflow.
- Neue Seite Dateiablage teilen unter Mediapool.
- Neues Frontend-Modul für Dateifreigaben mit optionaler fester Freigabe-Zuordnung pro Modul.
- Neuer Bereich Freigabe-Anfragen im Backend mit Auswertungen und Export.
- Neue kategorisierte Dateigruppen für Freigaben.
- ZIP-Downloads mit Ordnerstruktur nach Kategorie/Gruppe.
- Unterstützung für mehrfache Gruppenzuordnung im ZIP (Datei kann in mehreren Ordnern erscheinen).
- Neues Redakteurs-Handbuch als eigene Seite im Addon.
- Neues E-Mail-Branding-Feld für Mail-Logo (PNG/JPG/JPEG, clientfreundlich).
- Neue Anfragefeld-Typen `Radio` und `Rating (Sterne)` für das externe Anfrageformular.
- Neues Datei-Kontingent pro Datei (optional) inklusive Mediapool-Picker im Backend.
- Neue Darstellungsoption bei erreichtem Datei-Kontingent: Datei ausblenden oder deaktiviert anzeigen.

### Geändert
- Version auf 2.0.0 erhöht.
- Navigation und Berechtigungen für Share-Workflows überarbeitet.
- Freigaben laufen ausschließlich artikelgebunden; die klassische Freigabeseite wurde entfernt.
- Share-URLs robuster aufgebaut, inklusive sauberer Normalisierung von relativen Pfaden.
- Mailvorlage für Freigabe-Anfragen vollständig auf clienttaugliches HTML mit Plaintext-Fallback umgestellt.
- Deutsche Texte in Share- und Mail-Flow auf korrekte Umlaute und ß vereinheitlicht.
- Backend-Maske Dateiablage teilen kompakter aufgebaut (erste Felder mehrspaltig).
- Feld Maximale Downloads (optional) um einen klaren Hinweistext zur Gültigkeit des Limits ergänzt.
- Datei-Kontingent-Editor im Backend als optionaler Repeater umgesetzt (Startzustand leer, Zeilen dynamisch hinzufügen/entfernen).
- Verhalten bei erreichtem Kontingent visuell verbessert (deaktivierte Zeile ausgegraut inkl. Hinweis Kontingent erreicht).

### Korrigiert
- Fehler bei Dateiname fehlt im Download-Flow behoben.
- Doppelt encodierte Query-Parameter in Share-Links korrigiert.
- ZIP-Statusfehler im Async-Flow behoben.
- Fehlerhafte Ermittlung der Ziel-Freigabe bei mehreren Freigaben pro Artikel abgesichert.
- Mehrere kleinere Stabilitäts- und UX-Korrekturen in Share-, Matrix- und Pastebin-Kontexten.
- Doppelte Checkbox-Labels im Anfrageformular behoben.
- Mediapool-Picker für Datei-Kontingente stabilisiert (korrekte Widget-Signatur/IDs, kein fehlerhaftes Popup-Verhalten).
- Intermittierendes Problem beim Hinzufügen von Kontingent-Zeilen behoben (robustere Event-Bindings).
- JavaScript-Initialisierung für REDAXO-Backend-Lifecycle ergänzt (`rex:ready`) und mehrfaches Binden abgesichert.
- Einzeldownload-bezogenes UX-Feinverhalten korrigiert (Button-Deaktivierung erst nach Klick-Start, ZIP-Verhalten bleibt erhalten).

### Sicherheit
- Formularschutz für Freigabe-Anfragen gehärtet (Honeypot, Nonce/Zeitfenster, Ratelimits).
- Kurzzeit-Sende-Sperre für wiederholte E-Mail-Anfragen ergänzt.

## [1.0.0]

### Added
- Initiale Version mit zentraler Rechte-Matrix.
- Artikel-/Kategorie-/Medien-Schutz inkl. Vererbungslogik.
- Login/Profil-Flow fuer Restricted-User.
- Admin-Imitation.
- Zugriffsanfragen im Backend.
