# Handbuch für Redakteure

Dieses Benutzerhandbuch richtet sich an Redakteure mit den passenden Rechten im Addon KLXM Restricted.

## Zweck

Mit diesem Handbuch arbeiten Sie sicher und strukturiert mit:

- Dateiablagen und Freigabelinks
- Kategoriefreigaben im Medienpool
- Anfrageformularen
- Auswertungen und Exporten
- Pastebin-Einträgen

## Funktionsübersicht des Addons

KLXM Restricted umfasst mehr als reine Medienfreigaben. Je nach Betriebsmodus sind unterschiedliche Bereiche sichtbar.

### Standalone-Modus (ohne YCom)

Mögliche Funktionsbereiche:

- Rechte-Matrix (Struktur und Medienpool)
- Benutzer, Rollen, Sessions
- Zugriffsanfragen (Inhaltszugriff)
- Login-/Auth-Flow inkl. Passkey-Bausteine
- Dateiablagen/Freigaben
- Pastebin

### YCom-Modus (mit YCom)

Schwerpunkt und typische Sichtbarkeit:

- Matrix für Medienkategorien (Schutzregeln)
- Dateiablagen/Freigaben
- Freigabe-Anfragen und Auswertungen
- Pastebin
- Handbuch/Hilfe

Dabei gilt in der Regel: Nutzer-/Rollenverwaltung und Auth-Primärlogik liegen bei YCom, KLXM Restricted ergänzt die Freigabe- und Schutzlogik.

## Erforderliche Rechte

**Teilen dürfen nur Personen mit dem Recht „klxm_restricted[share]“.** Ohne dieses Recht gibt es keine Knöpfe zum
Teilen in mediaplace, und der Bereich *Dateien teilen* (Freigaben, Schnell teilen, Statistik und Anfragen) ist gesperrt.

**Geteilt wird nur aus geschützten Ordnern.** Dateien in ungeschützten Ordnern sind für alle über ihre Adresse
erreichbar – ein Link würde dort nichts schützen. Diese Regel gilt immer.

Außerdem kann jede Person nur teilen, was sie im Medienpool selbst sehen darf. Hat eine Rolle nur Zugriff auf
bestimmte Medienkategorien, lassen sich auch nur Dateien aus diesen Kategorien teilen.

**Ordner schützen dürfen Personen mit dem Recht „klxm_restricted[protect]“** – nur Ordner, die sie im Medienpool sehen.

| Recht | wofür |
|---|---|
| `klxm_restricted[share]` | Dateien teilen (Freigaben, Schnell-Links), Statistik und Anfragen sehen |
| `klxm_restricted[protect]` | Medienordner in mediaplace schützen, Schutz aufheben, Zugriff einstellen |
| `klxm_restricted[pastebin]` | Einmal-Notizen (Pastebin) |
| YForm-Tabelle „Freigabe-Anfragen“ | Anfragen als Tabelle mit Filter und Export |
| Admin | Rechte-Matrix, Benutzer, Rollen, Einstellungen, Setup |

### Datenschutz bei Anfragen

Anfragen enthalten personenbezogene Daten (E-Mail, Angaben). Sie werden nach der Frist in den Einstellungen
(Standard 90 Tage nach Ablauf des Links) automatisch anonymisiert. Exportiert ihr Anfragen als CSV, löscht die Datei,
sobald ihr sie nicht mehr braucht.

## 1. Dateien teilen

Pfad im Backend:

- `KLXM Restricted > Dateien teilen > Freigaben`

Typischer Ablauf:

1. Neue Freigabe anlegen.
2. Zielartikel für die Freigabe festlegen.
3. Quelle wählen:
    - ganze Medienpool-Kategorie
    - manuelle Dateiauswahl
    - kategorisierte Gruppen
4. Schutzoptionen konfigurieren:
    - Passwort
    - Ablaufdatum
    - Download-Limit
    - ZIP erlauben
5. Optional **Rechtliches** hinterlegen: Impressum, Datenschutzerklärung, AGB (Seite wählen oder Adresse eintragen).
6. Optional Anfrageformular aktivieren.
7. Speichern und Link testen.

### Direkt aus mediaplace

Ist mediaplace installiert, geht es schneller:

- **Mehrere Dateien teilen:** In mediaplace die Auswahl einschalten (Kästchen über den Dateien), Dateien anklicken und
  unten **Freigabe erstellen** wählen. Die Freigabe öffnet sich in einem neuen Tab, die Dateien sind schon eingetragen –
  auch aus verschiedenen Kategorien. Noch Seite und Optionen wählen, speichern.
- **Eine Datei:** Im Detailfenster einer Datei steht unter **Freigaben**, in welchen Freigaben sie steckt, ob diese aktiv
  oder abgelaufen sind und wie oft die Datei dort geladen wurde. Ein Klick auf den Namen öffnet die Freigabe.
  **Freigabe erstellen** legt eine neue Freigabe nur für diese Datei an.

### Impressum, Datenschutz und AGB

Teilt ihr Dateien mit Kunden, Partnern oder der Presse, gehören oft Impressum und Nutzungsbedingungen dazu. Je Freigabe
lassen sich hinterlegen:

- **Impressum**, **Datenschutzerklärung**, **AGB / Nutzungsbedingungen** – jeweils eine Seite der Website oder eine
  Adresse. Die Links stehen unter der Freigabe und unter dem Anfrageformular.
- **AGB vor dem Zugriff bestätigen lassen:** Besucher sehen die Dateien erst, wenn sie die AGB akzeptiert haben. Das gilt
  einmal je Sitzung und auch für Downloads.

Bleibt alles leer, erscheint nichts davon.

### Statistik-Angaben

Wollt ihr wissen, wer euer Material nutzt, wählt in Schritt 7, wo gefragt wird, und tragt die Fragen ein – eine je
Zeile, Antwortmöglichkeiten mit `|` getrennt, z. B. `Organisation | Presse | Behörde | Verein | Sonstige`:

- **Im Anfrageformular – Pflicht:** Die Fragen stehen unter der E-Mail-Adresse und müssen beantwortet werden, erst
  dann geht der Link raus. Wer den Link direkt von euch bekommt (ohne Anfrage), wird freiwillig vor den Dateien gefragt.
- **Vor den Dateien – freiwillig:** einmal je Sitzung, mit „Überspringen“.

Die Angaben werden ohne E-Mail-Adresse gespeichert und bleiben nach der Anonymisierung erhalten. Die Auswertung steht
unter **Dateien teilen → Statistik und Anfragen**, als CSV und als PDF-Bericht (mit pdfout).

### Online und offline

Neue Freigaben starten **offline**: Besucher sehen auf der Seite nichts, Links funktionieren noch nicht. Angemeldet seht
ihr auf der Seite eine Vorschau mit Hinweis. Passt alles, in **Dateien teilen → Freigaben** auf **Online schalten**
klicken (oder im Formular, Schritt 3). Mit **Offline nehmen** pausiert ihr eine Freigabe, ohne sie zu löschen.

### Download-Kontingent je Datei

Soll eine Datei insgesamt nur begrenzt oft geladen werden, legt ihr das **an der Datei** fest: in mediaplace Datei
öffnen → **Download-Kontingent**, Zahl eintragen, **Speichern**. Es gilt für alle Freigaben zusammen, auch Dateien in
ZIPs zählen mit. Ist es ausgeschöpft, wird die Datei nicht mehr angeboten. Alle Kontingente mit Stand stehen unter
**Dateien teilen → Download-Kontingente** (ändern, Zähler zurücksetzen, entfernen). Mit der Quelle *Komplette
Kategorie* braucht ihr danach nur noch Dateien in den Ordner zu legen – Freigabe und Kontingente gelten automatisch.

### Ordner schützen

In mediaplace im Kategoriebaum auf **⋮** neben dem Ordner klicken:

- **Ordner schützen** – der Ordner und seine Unterordner sind auf der Website für niemanden mehr direkt erreichbar,
  nur noch über Freigabe-Links. Danach kann daraus geteilt werden.
- **Schutz aufheben** – die Dateien sind wieder für alle erreichbar; aus dem Ordner kann nicht mehr geteilt werden.
  Ist ein übergeordneter Ordner geschützt, bleibt der Schutz bestehen (die Meldung nennt den Ordner).
- **Zugriff einstellen …** – besondere Fälle: nur für alle Angemeldeten oder bestimmte Rollen, oder eine öffentliche
  Ausnahme unter einem geschützten Ordner.

Achtung: Bilder aus einem geschützten Ordner erscheinen auf der Website nicht mehr. Für Freigaben eigene Ordner anlegen.

### Geschützt oder frei? In mediaplace sichtbar

- Ein **Schloss** statt des Ordnersymbols (bei Ordnern mit Unterordnern hinter dem Namen) und an Dateien heißt: nur für bestimmte Rollen (Tooltip zeigt welche).
- Ein **Teilen-Symbol** heißt: Die Datei steckt in einer aktiven Freigabe.
- Im Detailfenster steht unter **Zugriff**, für wen die Datei freigegeben ist und von welcher Kategorie der Schutz kommt.

Achtung beim Verschieben: Landet eine geschützte Datei in einer Kategorie ohne Schloss, ist sie frei zugänglich.

## 2. Kategoriefreigaben und Matrix

Pfad im Backend:

- `KLXM Restricted > Zugriff > Rechte-Matrix`

Im YCom-Modus ist die Struktur-Matrix reduziert, die **Medienpool-Kategorien** bleiben aber für Schutzregeln verfügbar.

### Was wird dort gesteuert?

- Sichtbarkeit/Zugriff auf Medienpool-Kategorien
- Vererbung auf Unterkategorien
- Rollenabhängige Freigabe

### Bedeutung der Rollen in der Matrix

- `Öffentlich (Jeder)`
   - Zugriff für alle
- `Alle Angemeldeten`
   - Zugriff nur für eingeloggte Nutzer
- `Nur Gäste`
   - Zugriff nur ohne Login (gilt nicht als Schutz – daraus kann nicht geteilt werden)
- `Nur per Freigabe` (nur Medienkategorien)
   - auf der Website für niemanden direkt erreichbar, nur über Freigabe-Links; das setzt „Ordner schützen“
- konkrete Rollen (z. B. Team-Rollen)
   - Zugriff nur für diese Rolle

### Vererbungslogik

- Eine Regel auf einer Oberkategorie wirkt auf Unterkategorien.
- Geerbte Haken erscheinen abgeschwächt und sind nicht direkt änderbar.
- Eigene Regel auf der Zielkategorie überschreibt die reine Vererbung.

### Empfehlung für Redakteure

1. Erst auf höherer Ebene entscheiden, was grundsätzlich geschützt ist.
2. Nur dort Ausnahmen setzen, wo es fachlich nötig ist.
3. Nach jeder Änderung mit einem Testkonto prüfen.

## 2a. Weitere Matrix-Funktionen

Zusätzlich zu Medienkategorien kann die Matrix je nach Betriebsmodus auch Strukturregeln enthalten.

- Strukturregeln betreffen Kategorien/Artikel im Seitenbaum.
- Medienregeln betreffen Kategorien im Medienpool.
- Geerbte Regeln sind visuell abgeschwächt.

Wenn Sie im YCom-Modus arbeiten, sehen Sie bewusst primär den für Freigaben wichtigen Teil.

## 3. Anfrageformular sauber einsetzen

Wenn externe Nutzer Zugriff anfragen sollen:

1. Anfrageformular aktivieren.
2. Gültigkeit der Zugriffslinks setzen (z. B. 3 Tage).
3. Pflichtfelder minimieren.
4. Zusätzliche Felder nur bei echtem Bedarf ergänzen (z. B. Firma, Projekt).

Hinterlegte Schutzmechanismen:

- CSRF-Schutz
- Formular-Guard (Nonce + Zeitfenster)
- Honeypot-Felder gegen Bots
- Kurzzeit-Sperren bei wiederholten Anfragen

## 3a. Zugriffsanfragen für Inhalte (separat vom Datei-Share)

Neben Share-Anfragen kann es (abhängig von Konfiguration und Modus) auch klassische Zugriffsanfragen auf geschützte Inhalte geben.

Pfad im Backend: `KLXM Restricted > Zugriff > Zugriffsanfragen`

- **Freigeben** erstellt einen **Zugangslink** für genau die angefragte Seite und schickt ihn per E-Mail an die
  anfragende Person – auch an Gäste ohne Konto. Der Link wird einmal angezeigt (zum Kopieren, falls die E-Mail nicht
  ankommt) und gilt einige Tage (Einstellungen → *Zugangslink gültig*, Standard 7 Tage).
- Wer den Link öffnet, sieht die Seite in diesem Browser, bis der Link abläuft. Andere geschützte Seiten bleiben gesperrt.
- In der Spalte **Zugang** steht, ob der Link aktiv, abgelaufen oder widerrufen ist und wie oft er geöffnet wurde.
- **Widerrufen** sperrt den Link sofort, **Neuen Link senden** ersetzt ihn (der alte gilt dann nicht mehr).
- **Ablehnen** schließt die Anfrage ohne Zugang.
- E-Mail-Adresse und Nachricht werden nach der Frist für Anfragen (Einstellungen → Datenschutz) gelöscht, sobald kein
  Zugang mehr läuft.

Ob eine Seite angefragt werden kann, legt ihr in der **Rechte-Matrix** fest („Anfrage erlaubt“ je Kategorie oder
Artikel, gilt auch für Unterseiten). Was Besucher ohne Zugriff sehen, steht unter Einstellungen → *Geschützte Seite ohne
Zugriff*: Weiterleitung zur Login-Seite (Standard, mit Anfrageformular, wenn Anfragen erlaubt sind) oder „Seite nicht
gefunden“ (404) für Seiten ohne Anfrage-Möglichkeit – dann bleibt verborgen, dass es sie gibt.

Mit YCom gibt es diesen Bereich nicht; dort regelt YCom die Anmeldung.

## 4. Freigabe-Anfragen und Statistiken

Pfad im Backend:

- `KLXM Restricted > Dateien teilen > Statistik und Anfragen`

Wichtige Kennzahlen:

- Gesamtanzahl der Anfragen
- eindeutige E-Mail-Adressen
- Top-Freigaben
- Top-Dateien
- Downloadarten und Zeitverlauf

Exportoptionen:

- CSV für Downloads
- CSV für Anfragen
- CSV der Statistik-Angaben (eine Zeile je Besucher, eine Spalte je Frage)
- PDF-Bericht (wenn pdfout installiert ist): Kennzahlen, Statistik-Angaben mit Anteilen, Downloads nach Angaben,
  Dateien mit Kontingent, Verlauf nach Monaten – ohne E-Mail-Adressen, zum Weitergeben

Praxis-Tipp:

- Mit Filtern (`Freigabe`, `Von`, `Bis`) immer nur den relevanten Zeitraum auswerten.

## 5. Pastebin für sensible Inhalte

Pfad im Backend:

- `KLXM Restricted > Pastebin`

Einsatzszenario:

- Einmalabruf für vertrauliche Inhalte
- optional mit Passwort
- optional mit Ablaufdatum
- optional mit Medienanhängen

Wichtig:

- Einträge sind für kurzfristigen, kontrollierten Austausch gedacht.
- Nach Abruf kann ein Eintrag vernichtet werden.

## 5a. Login, Benutzer, Rollen, Sessions

Diese Bereiche sind funktional Teil des Addons, aber häufig admingeführt.

- Benutzer: Verwaltung interner Konten (im Standalone-Betrieb)
- Rollen: Definition von Zugriffsebenen
- Sessions: Nachvollziehen aktiver Sitzungen
- Login/Passkey: Authentifizierungsbausteine für den Standalone-Flow

Für Redakteure wichtig:

- Wenn ein Bereich nicht sichtbar ist, ist das meist eine gewollte Rechtebegrenzung.
- Fachliche Änderungswünsche an Rollen/Benutzer sollten an Admins gehen.

## 5b. Einstellungen und Setup

Weitere Addon-Funktionen liegen in:

- Einstellungen
- Setup

Dort werden technische und organisatorische Defaults gepflegt, z. B. Mailtexte, Branding, Sicherheits-Defaults oder Systemparameter. Diese Bereiche sind meist für Administratoren reserviert.

## 6. Qualitätssicherung vor Veröffentlichung

Checkliste vor Versand eines Freigabelinks:

1. Ist der richtige Zielartikel hinterlegt?
2. Sind nur die richtigen Dateien enthalten?
3. Ist ein Ablaufdatum gesetzt (wenn gewünscht)?
4. Passt das Download-Limit?
5. Funktioniert der Link im ausgeloggten Test?
6. Falls Passwort gesetzt: Test mit korrekt/falsch durchführen.

## 7. Häufige Probleme

### Nutzer sieht keine Dateien

Prüfen:

- Freigabe abgelaufen
- Download-Limit erreicht
- falscher/alter Link
- Passwort erforderlich
- Kategorie durch Matrix-Regel nicht freigegeben

### Anfrage kommt nicht per E-Mail an

Prüfen:

- Mail-Konfiguration (`rex_mailer`)
- Spamfilter beim Empfänger
- Schreibfehler in der E-Mail-Adresse
- Eintrag in `Freigabe-Anfragen` vorhanden

### Matrix-Änderung speichert nicht

Prüfen:

- Seite nach Änderung neu laden
- Browser-Cache leeren
- bei Systemupdates ggf. Backend-Cache/Container neu starten

### Eine Addon-Funktion fehlt im Menü

Mögliche Ursachen:

- fehlendes Recht (`klxm_restricted[share]` oder `klxm_restricted[pastebin]`)
- bewusst reduzierte Ansicht im YCom-Modus
- Seite ist auf Admin eingeschränkt

Prüfen:

1. Benutzerrolle und Berechtigungen.
2. Ob YCom aktiv ist.
3. Ob ein Admin die Seite grundsätzlich sehen kann.

## 8. Empfohlener Redaktionsprozess

1. Kategorie-/Rollenfreigaben in der Matrix prüfen.
2. Dateiablage erstellen und absichern.
3. Anfrageformular nur mit nötigen Feldern aktivieren.
4. Link versenden.
5. Statistiken prüfen und alte Freigaben bereinigen.

## 9. Übergabe an Administratoren

Diese Punkte sollten Redakteure an Admins eskalieren:

- neue Rollenmodelle oder Rechtekonzepte
- Freigabe globaler Systemoptionen
- Login-/Passkey-Grundeinstellungen
- Infrastrukturthemen (Mailzustellung, Cache, Container)

---

Stand: Juli 2026
