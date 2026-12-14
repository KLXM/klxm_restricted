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

- [Aufbau im Backend](#aufbau-im-backend)
- [Grundregel: Teilen nur aus geschützten Ordnern](#grundregel-teilen-nur-aus-geschützten-ordnern)
- [Schnell teilen – nur Link](#schnell-teilen--nur-link)
- [Dateien teilen in drei Schritten](#dateien-teilen-in-drei-schritten)
- [Aus mediaplace teilen](#aus-mediaplace-teilen)
- [Einstellungen je Freigabe](#einstellungen-je-freigabe)
- [Impressum, Datenschutz und AGB](#impressum-datenschutz-und-agb)
- [Freigabe anfordern (Formular)](#freigabe-anfordern-formular)
- [Statistik](#statistik)
- [Download-Kontingente je Datei](#download-kontingente-je-datei)
- [Ordner schützen (aus mediaplace)](#ordner-schützen-aus-mediaplace)
- [Geschützte Dateien und Kategorien](#geschützte-dateien-und-kategorien)
- [Wer darf teilen?](#wer-darf-teilen)
- [Datenschutz: Anfragen speichern und anonymisieren](#datenschutz-anfragen-speichern-und-anonymisieren)
- [Weitere Funktionen](#weitere-funktionen)
- [Installation und Voraussetzungen](#installation-und-voraussetzungen)
- [Für Entwickler](#für-entwickler)

## Aufbau im Backend

| Bereich | Inhalt | Recht |
|---|---|---|
| **Übersicht** | aktive Freigaben, Downloads, Anfragen, geschützte Ordner, Hinweise (z. B. fehlendes Impressum), zuletzt angelegte Freigaben | `share` |
| **Dateien teilen** | *Freigaben* (Liste, neue Freigabe, bearbeiten) · *Statistik und Anfragen* · Schnell teilen (aus mediaplace) | `share` |
| **Geschützte Ordner** | Ordner mit eigener Regel, Ordner schützen, Regel entfernen, Zugriff einstellen | `protect` |
| **Zugriff** | Rechte-Matrix, Rollen, Benutzer, Sessions, Zugriffsanfragen (mit YCom nur die Matrix) | Admin |
| **Pastebin** | Einmal-Notizen | `pastebin` |
| **Einstellungen** | Allgemein (Rechtliches, Anfragen, Datenschutz, Direktzugriff) · Setup | Admin |
| **Hilfe** | Handbuch für Redakteure · Technik (diese Seite) | `share` |

Wer nur Ordner schützen darf, sieht nur *Geschützte Ordner*. Alte Adressen aus dem Medienpool
(`mediapool/klxm_restricted_file_share` usw.) leiten auf die neuen Seiten um.

![Übersicht: Kacheln für Freigaben, Downloads, Anfragen und geschützte Ordner, darunter „So geht’s“](https://raw.githubusercontent.com/KLXM/klxm_restricted/assets/backend-uebersicht.png)

## Grundregel: Teilen nur aus geschützten Ordnern

**Geteilt werden kann nur aus geschützten Medienordnern.** Dateien in einem ungeschützten Ordner liefert der Webserver
an jeden aus, der die Adresse kennt (`/media/datei.pdf`) – ein Freigabe-Link mit Passwort und Ablaufdatum würde dort
nichts schützen und eine Sicherheit vortäuschen, die es nicht gibt. Deshalb:

1. Ordner schützen – in mediaplace über ⋮ → **Ordner schützen** ([siehe unten](#ordner-schützen-aus-mediaplace)).
2. Dateien hineinlegen. Sie sind ab jetzt auf der Website nicht mehr frei erreichbar.
3. Teilen – per Schnell-Link oder Freigabe. Nur wer den Link hat, kommt an die Dateien.

Die Regel gilt immer und lässt sich nicht abschalten. Dateien aus ungeschützten Ordnern werden beim Schnell-Teilen mit
Hinweis nicht übernommen, eine Freigabe mit solchen Dateien oder Ordnern lässt sich nicht speichern, und im
Detailfenster von mediaplace erscheint statt der Knöpfe zum Teilen ein Hinweis. Geschützt heißt: Der Ordner (oder ein
übergeordneter) hat Regeln, die Besucher ohne Anmeldung ausschließen – „Öffentlich“ und „Nur nicht Angemeldete“ zählen
nicht.

## Schnell teilen – nur Link

Für „kurz ein paar Dateien schicken“ reicht ein Link, optional mit Passwort – ohne Ausgabeseite und ohne Modul:

1. In mediaplace Dateien auswählen (oder eine Datei öffnen) und **Schnell teilen** wählen.
2. Titel, optional Passwort, Gültigkeit (7, 30, 90 Tage oder unbegrenzt) und einen kurzen Hinweis für die Empfänger
   eintragen, **Link erstellen**.
3. Link kopieren und verschicken – das Passwort am besten auf anderem Weg (z. B. telefonisch).

| Erstellen | Was die Empfänger sehen |
|---|---|
| ![Schnell teilen: Titel, Passwort, Gültigkeit, Hinweis](https://raw.githubusercontent.com/KLXM/klxm_restricted/assets/backend-schnell-formular.png) | ![Seite für die Empfänger: Hinweis, Alle herunterladen, Dateien mit Vorschau](https://raw.githubusercontent.com/KLXM/klxm_restricted/assets/frontend-schnell.png) |

Die Empfänger sehen eine eigene, schlichte Seite (`/index.php?klxm_board_share=…`) – unabhängig vom Layout der Website,
auf Handy und im dunklen Modus gut lesbar: Absender, Titel, Hinweis, „Alle herunterladen“ als ZIP und die Dateien mit
Vorschaubild oder Dateityp. Darunter **Impressum** und **Datenschutz** aus den Einstellungen
(*Rechtliches für Freigaben*). Ist ein Passwort gesetzt, kommt vorher eine kurze Abfrage.

![Passwort-Abfrage auf dem Handy](https://raw.githubusercontent.com/KLXM/klxm_restricted/assets/frontend-schnell-passwort.png)

Schnell-Links stehen mit allen anderen Freigaben in der Liste (Markierung „Schnell-Link“); dort lassen sie sich
bearbeiten (Titel, Hinweis, Passwort, Gültigkeit, aktiv/aus). Downloads zählen in der Statistik wie bei jeder
Freigabe. Für Anfrageformular, Statistik-Angaben, AGB-Bestätigung oder eigene Rubriken eine vollständige Freigabe anlegen.

## Dateien teilen in drei Schritten

1. **Seite anlegen:** In der Struktur eine Seite für die Dateien anlegen (z. B. „Downloads für Partner“) und das Modul
   **KLXM Restricted – Dateiablage** einsetzen. Text, Hinweise oder Bilder drumherum pflegt ihr wie gewohnt. Das Modul
   legt *KLXM Restricted → Einstellungen → Setup → Module synchronisieren* an.
2. **Freigabe anlegen:** *KLXM Restricted → Dateien teilen → Freigaben → Neue Freigabe* (oder in der Übersicht **Freigabe erstellen**). Das Formular führt in sieben Schritten durch
   Quelle, Dateien, Ausgabeseite, Zugriff, Rechtliches, Anfrageformular und Statistik-Angaben. Oder direkt aus mediaplace – siehe unten.
3. **Online schalten:** Neue Freigaben starten offline – angemeldet seht ihr auf der Seite eine Vorschau. Passt alles, in der Liste **Online schalten**.
4. **Link weitergeben:** Nach dem Speichern erscheint der Freigabelink. In der Liste der Freigaben kopiert ihr ihn mit
   **Link kopieren** jederzeit wieder.

![Neue Freigabe: nummerierte Schritte, Dateien aus mediaplace schon eingetragen](https://raw.githubusercontent.com/KLXM/klxm_restricted/assets/backend-formular.png)

Nach dem Speichern erscheint der Link mit **Link kopieren** und **Öffnen**, darunter die Liste aller Freigaben:

![Liste der Freigaben mit Gültigkeit, Downloads, Statistik und Link](https://raw.githubusercontent.com/KLXM/klxm_restricted/assets/backend-freigaben.png)

Wer den Link öffnet, sieht die Dateien nach Rubriken, mit Vorschau, Filter, Sortierung, Listen- oder Kachelansicht und
lädt einzeln, ausgewählt oder alles als ZIP. Angemeldete Redakteure sehen die Freigabe auf der Seite immer – zum Prüfen.

Bei einer kompletten Medienkategorie wählt ihr in Schritt 2 die **Reihenfolge auf der Seite**: nach Titel (Standard,
natürlich sortiert, „2 …“ vor „10 …“, ohne Titel nach Dateiname), nach Dateiname oder **selbst festlegen** per Ziehen
oder Pfeiltasten (neue Dateien kommen ans Ende, beim Umbenennen in mediaplace bleibt der Platz erhalten). Gespeichert in
`file_sort` und `file_order` der Freigabe. Auf das ZIP wirkt sich die Reihenfolge nicht aus – dort sortiert das
Programm der Empfänger.

> **Frontend:** Die Ausgabe nutzt UIkit 3 (Karten, Modals, Symbole). Auf Websites ohne UIkit muss UIkit eingebunden
> sein, sonst fehlt die Gestaltung.

## Aus mediaplace teilen

Mit [mediaplace](https://github.com/FriendsOfREDAXO/mediaplace) ab 3.7 geht es ohne Umweg über die Freigabe-Seite:

- **Mehrere Dateien:** Auswahl einschalten (Kästchen über dem Raster), Dateien anklicken, unten **Freigabe erstellen**.
  Die Freigabe-Seite öffnet sich in einem neuen Tab mit genau diesen Dateien – auch aus verschiedenen Kategorien.
- **Eine Datei:** Im Detailfenster zeigt **Zugriff**, ob die Datei geschützt ist und für wen, und **Freigaben**, in
  welchen Freigaben sie steckt, ob diese aktiv sind und wie oft die Datei dort geladen wurde. Darunter
  **Freigabe erstellen** für diese eine Datei.
- **Download-Kontingent:** im Detailfenster unter den Freigaben – [siehe unten](#download-kontingente-je-datei).
- **Auf einen Blick:** Ein Schloss markiert geschützte Kategorien im Kategoriebaum (statt des Ordnersymbols) und geschützte Dateien im Raster,
  ein Teilen-Symbol Dateien in aktiven Freigaben. Der Tooltip nennt Rollen bzw. Freigaben.

| Mehrfachauswahl | Detailfenster |
|---|---|
| ![mediaplace: drei Dateien gewählt, unten „Freigabe erstellen“](https://raw.githubusercontent.com/KLXM/klxm_restricted/assets/mediaplace-auswahl.png) | ![mediaplace: Bereich „Freigaben“ mit Downloads der Datei](https://raw.githubusercontent.com/KLXM/klxm_restricted/assets/mediaplace-detail.png) |

Beides erscheint nur für Benutzer mit dem Recht `klxm_restricted[share]`.

## Einstellungen je Freigabe

| Einstellung | Wirkung |
|---|---|
| **Online / offline** | Offline sehen Besucher auf der Seite nichts (kein Formular, keine Dateien), Links und Downloads sind gesperrt; angemeldete Redakteure sehen eine Vorschau mit Hinweis. **Neue Freigaben starten offline.** Umschalten im Formular (Schritt 3) oder in der Liste mit *Online schalten* / *Offline nehmen* |
| **Ausgabeseite** | Seite mit dem Modul, auf der die Dateien erscheinen (Pflicht) |
| **Titel, Beschreibung** | Kopf der Freigabe auf der Website |
| **Quelle** | *Komplette Kategorie* (neue Dateien dort sind automatisch dabei), *Manuelle Gruppierung* (Dateien einer Kategorie mit Rubriken) oder *Kategorisierter Share* (mehrere Rubriken, je Rubrik Dateien beliebiger Kategorien oder eine Kategorie) |
| **Ablauf** | Datum und Uhrzeit, danach ist der Link ungültig |
| **Passwort** | wird vor dem Zugriff abgefragt |
| **Maximale Downloads** | für die ganze Freigabe (Einzel- und ZIP-Downloads zusammen) |
| **Kontingent je Datei** | nur in dieser Freigabe, z. B. eine Datei höchstens 50-mal; danach wird sie nicht mehr angeboten. Für ein Kontingent über alle Freigaben siehe [Download-Kontingente](#download-kontingente-je-datei) |
| **ZIP-Downloads** | alle, ausgewählte oder einzelne Dateien als ZIP – mit Ordnern je Rubrik |
| **Rechtliches** | Impressum, Datenschutz, AGB und AGB-Bestätigung – siehe unten |
| **Anfrageformular** | ob Besucher ohne Link eine Freigabe anfordern können – siehe unten |
| **Statistik-Angaben** | Pflichtfragen im Anfrageformular oder freiwilliger Fragebogen vor den Dateien – siehe [Statistik](#statistik) |

## Impressum, Datenschutz und AGB

**Zentral** unter *Einstellungen → Rechtliches für Freigaben*: gilt für Schnell-Links und als Standard für alle
Freigaben. **Je Freigabe** lassen sich **Impressum**, **Datenschutzerklärung** und
**AGB / Nutzungsbedingungen** abweichend hinterlegen – als Seite der Website oder als Adresse (die Adresse hat Vorrang). Die Links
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
- Absender, Logo und Fußtext der E-Mail stellt ihr unter *KLXM Restricted → Einstellungen → Allgemein* ein.
- **Benachrichtigung:** Unter *Einstellungen → Anfragen* eine oder mehrere Adressen eintragen – bei jeder Anfrage kommt
  eine kurze Mail mit Freigabe, E-Mail und Angaben. Gespeichert sind alle Anfragen ohnehin unter *Dateien teilen → Statistik und Anfragen*
  (Tabelle und CSV).
- **Spamschutz mit upkeep:** Ist [upkeep](https://github.com/KLXM/upkeep) ab 3.4 installiert und der Formularschutz an,
  prüft upkeep jede Anfrage unsichtbar mit (Zeitsiegel, Proof-of-Work, Interaktion, Bot- und KI-Erkennung, Inhalt,
  Rate-Limit). Abgewiesene Anfragen stehen in upkeep unter *Formulare*, Formularname `klxm_share_request_{ID}`.

![Anfrageformular mit E-Mail und eigenem Feld „Firma“](https://raw.githubusercontent.com/KLXM/klxm_restricted/assets/frontend-anfrage.png)

Ist das Formular aus, sehen Besucher ohne Link nur den Hinweis, dass die Dateien nur mit Freigabelink verfügbar sind.

## Statistik

### Was automatisch erfasst wird

Jeder Download wird mit Freigabe, Datei, Art (einzeln oder ZIP) und Zeit gezählt. Ein ZIP mit zehn Dateien zählt als
**ein** Download, die Dateien darin werden trotzdem einzeln ausgewiesen. Das **Land** wird erfasst, wenn der Server es
mitliefert (z. B. Cloudflare `CF-IPCountry`, CloudFront, GeoIP-Modul des Webservers) – es wird kein Dienst abgefragt.
IP-Adressen werden nicht gespeichert, bei Anfragen nur eine Prüfsumme mit eigenem Salz für die Wartezeit.

### Statistik-Angaben (optional je Freigabe)

Schritt 7 im Formular, zwei Wege:

- **Im Anfrageformular – Pflicht:** Die Fragen stehen im Anfrageformular unter der E-Mail-Adresse und müssen
  beantwortet werden; erst dann geht der persönliche Link raus. Die Angaben werden als eigener Datensatz **ohne
  E-Mail-Adresse** gespeichert und mit allen Downloads über diesen Link verknüpft – auch in einer neuen Sitzung (anderer
  Browser, Mail-App). Wer den allgemeinen Freigabelink direkt bekommt (ohne Anfrage), sieht die Fragen freiwillig vor
  den Dateien. Nur mit Anfrageformular; ist es aus, wird freiwillig vor den Dateien gefragt.
- **Vor den Dateien – freiwillig:** ein kurzer Fragebogen – „Zu statistischen Zwecken fragen wir …“. **Überspringen**
  ist immer möglich, gefragt wird einmal je Sitzung.

Downloads werden mit den Angaben verknüpft, so seht ihr auch, *wer* *was* lädt.

Fragen legt ihr im Baukasten an: je Frage ein Kasten mit dem Fragetext und der Art – **Antworten zur Auswahl**
(Antworten eine je Zeile, nur eine wählbar; vor den Dateien bis fünf als Optionen, im Anfrageformular bis acht
untereinander, mehr als Liste) oder **Freie Antwort**. Fragen lassen sich hinzufügen, verschieben und löschen.
„Sonstige“ einfach als letzte Antwort eintragen. Gespeichert wird wie bisher als `Frage | Antwort | Antwort`
je Zeile (Spalte `survey_questions`), bestehende Freigaben bleiben unverändert.
Eine Frage „Region“ ist die genaueste Herkunftsangabe – ohne Ortung.

| Fragebogen auf der Website | Schritt 7 im Formular |
|---|---|
| ![Freiwillige Statistik-Angaben mit Überspringen](https://raw.githubusercontent.com/KLXM/klxm_restricted/assets/frontend-statistik.png) | ![Statistik-Angaben im Formular](https://raw.githubusercontent.com/KLXM/klxm_restricted/assets/backend-statistik-angaben.png) |

### Auswertung je Freigabe

*KLXM Restricted → Dateien teilen → Statistik und Anfragen*, Freigabe und Zeitraum wählen:

- **Kennzahlen:** Downloads (Vorgänge), davon einzeln und ZIP, geladene und verschiedene Dateien, Statistik-Angaben
- **Dateien:** je Datei einzeln, im ZIP, gesamt, zuletzt geladen
- **Länder**, **Verlauf nach Tagen**, **Wochentag**, **Uhrzeit**
- **Statistik-Angaben:** Verteilung je Frage, Freitexte als Liste
- **Downloads nach Angaben:** z. B. wie viele Downloads von Presse, Behörden, Vereinen
- **Export:** CSV der Downloads, der Anfragen und der Statistik-Angaben (eine Zeile je Besucher, eine Spalte je Frage,
  mit Zahl der Downloads); **PDF-Bericht** mit pdfout: Kennzahlen, Statistik-Angaben mit Anteilen, Downloads nach
  Angaben, Dateien mit Kontingent, Verlauf nach Monaten – **ohne E-Mail-Adressen**, zum Weitergeben

In der Liste der Freigaben zeigt **Stats** die Kurzfassung, in mediaplace das Detailfenster die Downloads je Datei.

![Auswertung einer Freigabe](https://raw.githubusercontent.com/KLXM/klxm_restricted/assets/backend-auswertung.png)

## Download-Kontingente je Datei

Ein Kontingent an der **Datei** legt fest, wie oft sie insgesamt geladen werden darf – über **alle Freigaben** zusammen,
Einzel- und ZIP-Downloads (jede Datei im ZIP zählt einmal). Ist es ausgeschöpft, wird die Datei in keiner Freigabe mehr
angeboten und fehlt im ZIP; die übrigen Dateien bleiben verfügbar. Gilt zusätzlich ein Kontingent der Freigabe, zählt
das, was zuerst erschöpft ist.

- **In mediaplace:** Datei öffnen → *Freigaben* → **Download-Kontingent**: Zahl eintragen, *Speichern* (leer =
  unbegrenzt), Stand „12 von 50 geladen, noch 38“, **Zähler zurücksetzen** (bisherige Downloads zählen nicht mehr, die
  Statistik bleibt).
- **Übersicht:** *Dateien teilen → Download-Kontingente* – alle Dateien mit Kontingent, Stand, aktive Freigaben;
  festlegen, ändern, zurücksetzen, entfernen.
- Gezählt wird aus der Download-Statistik. Beim Umbenennen in mediaplace wandert das Kontingent mit, beim Löschen der
  Datei wird es entfernt.

Zusammen mit der Quelle *Komplette Kategorie* reicht danach: Dateien in den geschützten Ordner legen – sie erscheinen in
der Freigabe, mit ihrem Kontingent.

## Ordner schützen (aus mediaplace)

Ab mediaplace 3.8 steht im **Dreipunkt-Menü (⋮)** jedes Ordners im Kategoriebaum:

| Eintrag | was passiert |
|---|---|
| **Ordner schützen** | Ein Klick (mit Rückfrage): Der Ordner und seine Unterordner sind auf der Website für niemanden mehr direkt erreichbar – nur noch über Freigabe-Links („Nur per Freigabe“). Das Schloss erscheint sofort. |
| **Schutz aufheben** | Entfernt die eigene Regel des Ordners (mit Rückfrage; nennt aktive Freigaben, die betroffen sind). Ist ein übergeordneter Ordner geschützt, bleibt der Schutz – die Meldung sagt, woher er kommt. |
| **Zugriff einstellen …** | Besondere Einstellungen in einem neuen Tab: wie der übergeordnete Ordner, geschützt für bestimmte Gruppen (Nur per Freigabe, Alle Angemeldeten, eigene Rollen) oder – unter einem geschützten Ordner – eine öffentliche Ausnahme. |

Schützen dürfen Admins und Benutzer mit dem Recht **`klxm_restricted[protect]`** – und zwar nur Ordner, auf die sie im
Medienpool Zugriff haben. Das Recht ist unabhängig vom Recht zum Teilen: Eine Person kann Ordner für das Team schützen,
ohne selbst zu teilen, und umgekehrt.

Freigabe-Links liefern Dateien aus geschützten Ordnern immer aus, egal welche Gruppen eingestellt sind. Angemeldete
Backend-Benutzer sehen ebenfalls alles.

> **Achtung:** Bilder aus einem Ordner, der geschützt wird, erscheinen auf der Website nicht mehr für Besucher. Ordner
> für Freigaben deshalb getrennt von Ordnern für Website-Bilder anlegen (z. B. „Presse intern“, „Partner“).

| Dreipunkt-Menü | Zugriff einstellen |
|---|---|
| ![mediaplace: Menü eines Ordners mit „Ordner schützen“](https://raw.githubusercontent.com/KLXM/klxm_restricted/assets/mediaplace-ordner-schuetzen.png) | ![Zugriff einstellen: Gruppen und Ausnahme](https://raw.githubusercontent.com/KLXM/klxm_restricted/assets/ordner-zugriff.png) |

## Geschützte Dateien und Kategorien

Medienkategorien schützt ihr in mediaplace (siehe oben) oder als Admin in der **Rechte-Matrix** für Rollen (z. B.
„Nur per Freigabe“, „Alle Angemeldeten“ oder eine eigene Rolle „Presse“). Der Schutz gilt für Unterkategorien mit, bis eine eigene Regel greift. Dateien darin liefert REDAXO nur
noch an berechtigte Besucher aus – über den Media Manager und `rex_media::isPermitted()`.

**Direktzugriff auf `/media/datei.pdf`:** Diese Adresse liefert der Webserver normalerweise selbst aus, ohne PHP –
die Matrix griffe dort nicht. Zwei Wege:

- Die `.htaccess` von YRewrite leitet mit der Regel `RewriteRule ^media/(.*) …` *alle* Aufrufe von `/media/` über den
  Media Manager. Ist sie aktiv, sind geschützte Dateien auch direkt geschützt.
- Ist sie auskommentiert (häufig, weil sie jede Datei über PHP schickt), schaltet ihr unter *Einstellungen*
  **Direktzugriff auf /media/ schützen** ein. Dann schreibt das AddOn eine Regel nur für die geschützten Dateien in
  `media/.htaccess` und hält die Liste aktuell (Rechte-Matrix, Upload, Verschieben, Umbenennen, Löschen). Alle anderen
  Dateien liefert der Webserver weiter direkt aus. Eigene Regeln in der Datei bleiben erhalten.
  Weil Apache in einem Ordner mit eigener `RewriteEngine On` die Regeln der Haupt-`.htaccess` nicht mehr anwendet,
  leitet der Block auch die Media-Manager-Adressen `/media/<typ>/<datei>` selbst an den Media Manager weiter.

**nginx** liest keine `.htaccess`. Dort leitet ihr `/media/` über PHP, z. B.:

```nginx
# alle Dateien unter /media/ über die Zugriffsprüfung (Media Manager) ausliefern
location ~ ^/media/[^/]+$ {
    rewrite ^/media/([^/]+)$ /index.php?rex_media_type=klxm_restricted_file&rex_media_file=$1 last;
}
```

Wichtig: Wer eine Datei in eine **ungeschützte** Kategorie verschiebt oder den Schutz eines Ordners aufhebt, gibt sie
frei – das ist gewollt. In mediaplace zeigt das Schloss jederzeit, was geschützt ist. Neue Freigaben daraus sind dann
nicht mehr möglich; bestehende Freigaben liefern weiter aus (die Dateien sind ohnehin frei). Eine abgelaufene oder
gelöschte Freigabe macht nichts dauerhaft frei.

## Wer darf teilen?

Teilen dürfen nur Benutzer mit dem Recht **`klxm_restricted[share]`** (in der Rolle unter *Rechte*; Admins immer).
Ohne das Recht gibt es in mediaplace keine Knöpfe zum Teilen, der Bereich *Dateien teilen* (Freigaben,
Schnell teilen, Statistik und Anfragen) ist gesperrt.

Zusätzlich gilt: **Geteilt werden kann nur aus geschützten Ordnern** ([Grundregel](#grundregel-teilen-nur-aus-geschützten-ordnern))
**und nur, was man im Medienpool selbst sehen darf.** Wer nur auf bestimmte
Medienkategorien Zugriff hat (Rolle → *Medienpool*), kann nur Dateien aus diesen Kategorien (und ihren
Unterkategorien) teilen. Andere Dateien werden beim Schnell-Teilen mit Hinweis nicht übernommen; eine Freigabe mit
fremden Dateien oder Kategorien lässt sich nicht speichern.

| Recht | wofür |
|---|---|
| `klxm_restricted[share]` | teilen (Freigaben, Schnell-Links), Statistik und Anfragen, Übersicht |
| `klxm_restricted[protect]` | Medienordner schützen, Schutz aufheben, Zugriff einstellen (in mediaplace und unter *Geschützte Ordner*) |
| Admin | alles, dazu Rechte-Matrix, Benutzer, Rollen, Einstellungen |

Empfehlung: beide Rechte nur Personen geben, die Material nach außen geben dürfen (z. B. Presse, Geschäftsstelle).
Wer Ordner schützt, entscheidet mit, welche Bilder auf der Website erscheinen.

## Datenschutz: Anfragen speichern und anonymisieren

**Was gespeichert wird:** Bei einer Anfrage über das Formular E-Mail-Adresse, die Formularangaben, Zeitpunkt,
Gültigkeit des persönlichen Links und die Browserkennung; die IP-Adresse nur als Prüfsumme mit eigenem Salz (für die
Wartezeit gegen Missbrauch). Downloads werden ohne IP und ohne Namen gezählt. Freiwillige Statistik-Angaben enthalten
keine E-Mail und keine IP.

**YForm-Tabelle „Freigabe-Anfragen“:** Jede Anfrage erscheint zusätzlich unter *Tabellen → Freigabe-Anfragen* – mit
Suche, Filter, Sortierung und Export (YForm). Freigabe, E-Mail, Angaben (lesbar, z. B. „Firma: Lokalzeitung“), Link
gültig bis, Mail versendet, anonymisiert. Der Zugangsschlüssel steht dort nicht. Redakteure brauchen für die Tabelle
zusätzlich das YForm-Tabellenrecht in ihrer Rolle.

![YForm-Tabelle Freigabe-Anfragen](https://raw.githubusercontent.com/KLXM/klxm_restricted/assets/backend-yform-anfragen.png)

**Anonymisierung (DSGVO):** Nach einer Frist – *Einstellungen → Anfragen anonymisieren nach* (Standard **90 Tage nach
Ablauf des persönlichen Links**) – werden E-Mail, Formularangaben, Browserkennung, IP-Prüfsumme und Zugangsschlüssel
entfernt, in der YForm-Tabelle ebenso. Freitext-Antworten der Statistik-Angaben werden nach derselben Frist geleert,
Auswahl-Antworten (z. B. „Presse“) bleiben. Datum, Freigabe und Zahlen bleiben für die Statistik. Es läuft täglich per
Cronjob „[klxm_restricted] Anfragen anonymisieren“ (3 Uhr, wird angelegt), ohne Cronjob einmal am Tag beim Aufruf des
Backends. Die Einstellungen zeigen den letzten Lauf.

**Textbaustein für die Datenschutzerklärung** (anpassen):

> **Anforderung von Dateien.** Auf einigen Seiten können Sie Dateien anfordern. Dafür verarbeiten wir Ihre E-Mail-Adresse
> und die von Ihnen angegebenen Daten, um Ihnen einen persönlichen Link zu senden (Art. 6 Abs. 1 lit. b DSGVO) und
> Missbrauch zu verhindern (Art. 6 Abs. 1 lit. f DSGVO). Ihre IP-Adresse speichern wir nicht, nur eine nicht
> rückrechenbare Prüfsumme. [Spätestens] 90 Tage nach Ablauf des Links werden Ihre Angaben anonymisiert; übrig bleibt nur,
> dass zu einem Zeitpunkt eine Anfrage gestellt wurde. Freiwillige statistische Angaben (z. B. Art der Organisation)
> werten wir nur zusammengefasst aus. Beim Herunterladen zählen wir, welche Datei wann geladen wurde – ohne Bezug zu
> Ihrer Person.

## Weitere Funktionen

- **Rechte-Matrix:** Artikel, Kategorien und Medienkategorien für Rollen freigeben; geschützte Medien liefert der
  Medienpool nur noch an berechtigte Besucher aus.
- **Benutzer, Rollen, Sessions, Zugriffsanfragen:** eigener Login mit Registrierung, Profil und **Passkeys** (WebAuthn);
  Fragmente für UIkit 3, Bootstrap und Tailwind. Admins können sich zum Prüfen als Benutzer anmelden.
- **Zugriffsanfragen mit Zugangslink:** Beim Freigeben einer Anfrage auf eine geschützte Seite bekommt die Person – auch
  ein Gast ohne Konto – einen Link per E-Mail, der genau diese Seite öffnet (Token nur als SHA-256-Hash gespeichert,
  Ablauf einstellbar, Standard 7 Tage, Widerruf und neuer Link im Backend, Zähler für Aufrufe). Der Token wird beim
  Öffnen in der Sitzung gemerkt und aus der Adresse entfernt; Ablauf und Widerruf gelten sofort. Tabelle
  `klxm_restricted_access_token`, Klasse `Frontend\AccessToken`. Ob eine Seite angefragt werden kann, steht in der
  Rechte-Matrix („Anfrage erlaubt“); ohne Zugriff leitet das AddOn zur Login-Seite oder gibt – einstellbar – für Seiten
  ohne Anfrage-Möglichkeit „Seite nicht gefunden“ (404) aus.
- **Pastebin:** Einmal-Notizen mit Passwort, Ablauf, Anhängen und Selbstzerstörung nach dem Abruf.
- **Mit YCom:** Das AddOn erkennt YCom und beschränkt sich auf Freigaben und Schutzregeln; Anmeldung und Mitglieder
  bleiben bei YCom.

## Installation und Voraussetzungen

1. **Manuell installieren** (noch nicht im REDAXO-Installer): Unter
   [Releases](https://github.com/KLXM/klxm_restricted/releases) das ZIP `klxm_restricted-<Version>.zip` laden – es
   enthält die nötigen Composer-Pakete –, nach `redaxo/src/addons/` entpacken (Ordner `klxm_restricted`) und unter
   *AddOns* installieren und aktivieren. Für ein Update den Ordner ersetzen und das AddOn erneut installieren
   (Daten bleiben erhalten, neue Spalten legt `update.php` an).
2. *KLXM Restricted → Einstellungen → Setup*: Module synchronisieren (Dateiablage, Login, Profil, Registrierung, Benutzer-Widget).
3. *Einstellungen* prüfen (E-Mail-Absender, Logo, Standard-Gültigkeit der Anfrage-Links).
4. Redakteuren das Recht `klxm_restricted[share]` geben.

| | |
|---|---|
| REDAXO | ab 5.18 |
| PHP | ab 8.4 |
| AddOns | YForm ab 5.0, Medienpool; optional mediaplace (ab 3.7), cronjob (ZIP-Aufräumen), pdfout (PDF-Bericht), YCom |
| Frontend | UIkit 3 |

**Rechte:** `klxm_restricted[share]` für *Dateien teilen* (Freigaben, Statistik) und die Funktionen in mediaplace;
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
`index.php?page=klxm_restricted/shares/list&func=new_share&files=a.pdf,b.jpg`.

### Anbindung an mediaplace

Über die Extension Points von mediaplace (`lib/Restricted/Integration/Mediaplace.php`):
`MEDIAPLACE_BATCH_ACTIONS` (Knopf bei Mehrfachauswahl), `MEDIAPLACE_DETAIL_TOOLS` (Zugriff und Freigaben im
Detailfenster), `MEDIAPLACE_FILE_BADGES` und `MEDIAPLACE_CATEGORY_BADGES` (Schloss und Teilen-Symbol),
`MEDIAPLACE_CATEGORY_ACTIONS` (ab 3.8: Ordner schützen im Dreipunkt-Menü).

```php
// Schutz einer Medienkategorie: null = frei, sonst Rollen und Herkunft der Regel
(new KLXM\Restricted\PermissionManager())->describeMediaCategoryProtection($categoryId);
// Geschützt? (wirksame Regel, Besucher ohne Anmeldung ausgeschlossen)
KLXM\Restricted\Media\CategoryProtection::isProtected($categoryId);
// Ordner schützen bzw. Regeln setzen ([] = eigene Regel entfernen); schreibt auch media/.htaccess neu
KLXM\Restricted\Media\CategoryProtection::setRoles($categoryId, [KLXM\Restricted\PermissionManager::ROLE_SHARE_ONLY]);
// Darf der aktuelle Benutzer diese Datei teilen? null = ja, 'access' oder 'unprotected'
KLXM\Restricted\Media\SharePermission::reason($filename);
// Aktive Freigaben je Datei
KLXM\Restricted\Media\BoardShareService::activeSharesByFile();
// Download-Kontingent einer Datei (alle Freigaben): setzen (0 = entfernen), Stand, Zähler zurücksetzen
KLXM\Restricted\Media\FileQuota::set('preisliste.pdf', 100);
KLXM\Restricted\Media\FileQuota::state('preisliste.pdf'); // ['max' => 100, 'count' => 12, 'remaining' => 88] oder null
KLXM\Restricted\Media\FileQuota::reset('preisliste.pdf');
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

rex-api: `klxm_restricted_matrix_update` (Backend, nur Admins, CSRF; POST `item_type`, `item_id`, `role_id`, `state`),
`klxm_restricted_media_protect` (Backend, Recht `klxm_restricted[protect]`, CSRF; POST `action=protect|unprotect`,
`category_id`, Antwort `{ok, message}`), `klxm_restricted_file_quota` (Backend, Recht `klxm_restricted[share]` und
Zugriff auf die Datei, CSRF; POST `file`, `action=set|reset`, `max`, Antwort `{ok, message, text, exhausted}`) sowie
`klxm_restricted_passkey_login_options`, `…_login_verify`, `…_register_options`, `…_register_verify` (WebAuthn).

## Lizenz und Changelog

[MIT](LICENSE), KLXM Crossmedia GmbH. Änderungen in [CHANGELOG.md](CHANGELOG.md).
