# Projektplan – Rokoso

> **Lebendes Dokument.** Wird nach jedem Arbeitsschritt aktualisiert.
> Anforderungen: [`App.md`](../App.md) · Entscheidungen: [`ENTSCHEIDUNGEN.md`](ENTSCHEIDUNGEN.md) · Offene Fragen: [`OFFENE-FRAGEN.md`](OFFENE-FRAGEN.md)

## Wo stehen wir? (zum Wiedereinstieg)

| | |
|---|---|
| **Aktuelle Phase** | Datenschutztexte auf aktuellem Stand (Phase 46) |
| **Nächster Schritt** | Zweite Runde der Gesamtprüfung samt Vorschlägen (Phase 44, 0.54.0) auf Staging testen; NVDA-Stichprobe durch den Projektinhaber |
| **Letzte Sitzung** | 2026-12-23: Nie bestätigte Konten werden nach 30 Tagen gelöscht (46.4, 0.55.3, Entscheidung 142). Davor 2026-12-22 (4): Datenschutztexte mit dem Code abgeglichen (Phase 46, 0.55.2, Entscheidung 141). Davor 2026-12-22 (3): Teaser der E-Mail-Liste ohne Markdown (44.7, 0.55.1). Davor 2026-12-22 (2): Versandfehler erkennen (Phase 45, 0.55.0, Entscheidung 140) – Ergebnis nach dem Senden, Versandstatus an gesendeten E-Mails, Unzustellbar-Meldungen werden zugeordnet. Davor 2026-12-22: Gesamtprüfung, zweite Runde (Phase 44, 0.54.0, Entscheidungen 134–139) – ganze Abläufe statt einzelner Seiten geprüft; behoben u. a. fehlende Bestätigung auf der öffentlichen Seite und beendete Umfragen als „läuft“; neu u. a. Tagesordnung übernehmen, Sitzung absagen, Änderung mitteilen, Kommentare an Aufgaben, vertagte Punkte, formatierter Editor in E-Mails, Termin per Klick, Suche mit Fundstelle. Davor 2026-12-21 (3): Interne Themen nach dem Übernehmen des Forums leichter zu finden (Phase 43, 0.53.1, Entscheidung 132) – „Verfassen → Forenthema“ ins Forum, Kategorien nach intern/öffentlich gruppiert, Schild in internen Themen, Kategorie „Intern“ für Foren ohne Bereiche; Gruppenthemen nur noch aus der Gruppe (Entscheidung 133). Davor 2026-12-21 (2): Hell-Modus mit Ebenen (Phase 42, 0.53.0, Entscheidung 131) – graue Arbeitsfläche, weißes Blatt für Liste/Detail, getönte Listenspalte, Karten mit Kopfzeile, farbige Initialen, Neutraltöne für Kontrast nachgeschärft; axe hell/dunkel ohne neue Befunde. Davor 2026-12-21: Gesamtprüfung der Anwendung (Phase 41, 0.52.0, Entscheidung 129) – alle Seiten automatisch für drei Rollen, Handy und Dunkelmodus durchlaufen, Vergleich mit Loomio und Discourse; umgesetzt u. a. Abstimmungen bearbeiten, Rückgängig bei Aufgaben, Verwaltung mit „…“-Menü und Mitgliederzahlen, Formular-Sternchen, Mobil-Überläufe; danach auch alle Vorschläge aus 41.8 (Entscheidung 130). Davor 2026-12-20 (2): Ausgeblendete Forenbeiträge deutlicher und Abstand vor den Knöpfen im angedockten Editor (40.6, 0.51.1). Davor 2026-12-20: offene Punkte aus dem Bericht (40.5) – damit alle erledigt: Passkeys (40.5.15, 0.51.0, Entscheidung 128), Suche in PDFs (40.5.14, 0.50.0, Entscheidung 127), Sprache je Forumprofil (40.5.13, 0.49.0, Entscheidung 126), Zwei-Faktor-Pflicht (40.5.12, 0.48.0, Entscheidung 125), „Wer macht mit?“ und Punkte verteilen (40.5.11, 0.47.0, Entscheidung 124), Archiv der Organisation (40.5.10, 0.46.0, Entscheidung 123), Anfragen ohne Antwort und Abwesenheit (40.5.9, 0.45.0, Entscheidung 122), Kenntnisnahme bestätigen (40.5.8, 0.44.0, Entscheidung 121), Wahl-Extras (40.5.7, 0.43.0, Entscheidung 120), Menü nach Nutzung und Rundgang (40.5.6, 0.42.0, Entscheidung 119), „…“-Menü statt Symbolreihen (40.5.5, 0.41.0, Entscheidung 118), Verwaltung in Reitern und öffentliche Seite als Bausteine (40.5.4, 0.40.0, Entscheidung 117), weitere Sprachen der Elternseiten inkl. Rechts-nach-links (40.5.3, 0.39.0, Entscheidung 116), Antworten per E-Mail (40.5.2, 0.38.0, Entscheidung 115), zuerst übernommenes Forum mit Abstimmungen/Aufgaben/Projekten (0.37.0, Entscheidung 114); davor 2026-12-19 (2): Verbesserungen nach der Recherche, Paket 4: Wahlen/Rangfolge, Stellungnahmen, internes Forum übernehmen, Elternseiten auf Englisch (40.4, Entscheidung 113, 0.36.0); davor Paket 1 (Phase 40.1, Entscheidung 110, Version 0.33.0) und Paket 2 Sitzungen/Abstimmungen (40.2, Entscheidung 111, 0.34.0), Paket 3 Amtswechsel (40.3, Entscheidung 112, 0.35.0). Davor 2026-12-19: Formatierter Editor (WYSIWYG, TipTap) für Forum, öffentliches Forum und private Nachrichten, Markdown bleibt Speicherformat (Phase 39.13, Entscheidung 109, Version 0.32.0). Davor 2026-12-18 (7): Private Nachrichten im Forum (Phase 39.12, Entscheidung 108, Version 0.31.0) – Gespräche zwischen Forumprofilen, nur Beteiligte lesen, gemeldete Nachrichten sieht die Moderation einzeln. Davor 2026-12-18 (6): Gesperrte Absender in der Organisation aufklappbar mit Anzahl, Adressen als Chips, nach Sperren/Entsperren offen (`?blocked=1`), Version 0.30.1. Davor 2026-12-18 (5): Profilbild im Forum mit Gravatar-Übernahme auf Knopfdruck (Phase 39.11, Entscheidung 107, Version 0.30.0); davor Fehlerübersicht am Speichern-Knopf der öffentlichen Seite (0.29.1). Davor 2026-12-18 (4): Forenkonto vs. Organisation (Phase 39.9, Entscheidung 106, Version 0.29.0) – „Nur Forum“ bleibt abgeleitet (keine Mitgliedschaft), dazu Weg zur eigenen Organisation, Startseite nach der Anmeldung im Profil, Hinweis auf der Anmeldeseite. Davor 2026-12-18 (3): Rückmeldungen vom Staging-Test (Phase 39.8, Entscheidung 105, Version 0.28.1) – Bestätigung nach Registrierung/Anmeldelink im Forum (Weiterleitung statt 200, Turbo), Forum oben auf der Startseite der öffentlichen Seite, Passwort festlegen im Forum; ein Konto für App und alle Foren. Layoutauswahl lokal ohne Befund, Rückfrage offen. Davor 2026-12-18 (2): Forum für Eltern (Phase 39, Entscheidung 104, Version 0.28.0) – Konten ohne Organisation direkt im Forum bzw. auf „Meine Foren“, Übersicht und Filter auf Heute bei mehreren Organisationen/Foren, Push und Badge fürs Forum, Installationshinweis, geschlossene Gruppen mit Einladungslinks (`CommunityGroup*`, `CommunityGroupController`); `feature/community` mit `main` zusammengeführt. Davor 2026-12-18: `composer check` ohne Composer-Zeitlimit (`Composer\Config::disableProcessTimeout` wie bei `test:browser`; vorher Abbruch nach 300 s). Davor 2026-12-12 (2): offene Discourse-Punkte erledigt – Live-Hinweis auf neue Antworten, Antworten unter Beiträgen aufklappen, Likende, Bearbeiten im Editor, Beteiligte in der Themenliste, Glocke als Menü, Suche mit Markierung und Filtern, Tastenkürzel-Übersicht `?`; Farbschema-Umschalter in der Seitenleiste und auf öffentlichen Seiten (Entscheidung 103, Phase 38.6–38.8) – auf `feature/community`, wartet auf Test durch den Projektinhaber. Davor 2026-12-12: Forum-Bedienung wie Discourse (Phase 38, Branch `feature/community`): Vergleich in `docs/FORUM-DISCOURSE.md`, Endlos-Strom mit Zeitleiste und mitlaufender URL, angedockter Editor mit Vorschau und Entwurf, Sprung zur eigenen Antwort, Aktionen ohne Neuladen, Tastenkürzel (Entscheidung 102) – noch nicht in `main`. Davor 2026-12-11: öffentliches Forum nach Vorbild Discourse auf Branch `feature/community` (Phase 37, `src/Community`, Controller `Community*`, Entscheidung 101, Version 0.27.0) – noch nicht in `main`. Davor 2026-11-22: tägliche Übersicht neuer E-Mails (Häkchen unter Benachrichtigungen, `User::$mailDigest`, `MessageRepository::findForDigest()`, gemeinsam mit der täglichen Zusammenfassung in `NotifyCommand`), Entscheidung 100, Version 0.26.0. Davor 2026-11-21: Sitzungseinladungen auch an Mitglieder aus dem Postfach der Organisation (`OrganizationMailer`, Rundschreiben mit Link zur Sitzung; ohne Postfach keine E-Mail, nie als Systemmail), Entscheidung 99, Version 0.25.0. Davor 2026-11-19: Mailjet (AUP 1c) verlangt Zustimmung für Einladungsmails – Rokoso schickt keine Systemmails mehr an Adressen ohne Konto: Einladungen in Organisationen werden nur angelegt, danach Seite „Einladung verschicken“ (vorbereitete E-Mail aus dem Postfach der Organisation oder Text/Link kopieren); Gäste von Sitzungen und Terminen werden über `GuestMailer` aus dem Postfach der Organisation eingeladen (mit .ics, unter „Gesendet“), Kalenderdatei auch zum Herunterladen (Entscheidung 98), Version 0.24.0. Offen: Screenshot und Antwort an Mailjet. Davor Anmeldeseite als Einstiegsseite – Erklärung und Anmeldeformular nebeneinander, darunter Funktionen, Amtswechsel, Einstieg, Datenschutz mit Link aufs GitHub-Repository; optionaler Begrüßungstext je Installation unter `/admin/legal` (`LegalDocument::Welcome`); README mit aktueller Funktionsliste (Entscheidung 97), Version 0.23.0. Offen: Begrüßungstext je Instanz eintragen. Davor 2026-11-18: Mailjet hat das Konto angehalten und prüft es (Compliance) – verlangt u. a. eine öffentliche Datenschutzerklärung, die in den Mails verlinkt ist. Datenschutzerklärung und Impressum der Installation unter `/admin/legal` (Markdown, öffentlich `/privacy`, `/imprint`, verlinkt auf Anmeldeseiten, im Profil und in jeder Systemmail; Muster in `docs/BETRIEB.md`; Entscheidung 96), Version 0.22.0. Offen: Texte je Instanz eintragen, Antwort an Mailjet. Davor 2026-11-15: Systemmails auf stev-halle kamen nicht an – Rokoso und `MAILER_DSN` in Ordnung (Mailjet nimmt per SMTP an), aber Mailjet verarbeitet seit 21.10. keine Mails mehr (Konto vermutlich in Prüfung/angehalten; Support anfragen); DKIM-Eintrag von rokoso.de vom DNS-Panel am `;` abgeschnitten (Anleitung in `docs/BETRIEB.md`); Systemmails ohne Mailjet-Tracking (Entscheidung 95), Version 0.21.1. DKIM-Eintrag korrigiert (vollständig im DNS). Offen: Mailjet-Konto klären (Support angefragt). Davor 2026-10-25: Spaltenbreite pro Seite – Cookie `panel_<name>_<seite>`, Seite = Menüpunkt bzw. Unterpunkt mit längstem `match`-Präfix (`Sidebar::section()`), Entscheidung 94, Version 0.21.0. Davor 2026-10-16: E-Mail-Liste behält beim Öffnen einer Nachricht die Seite (`MessageFilter::params()` mit `page`, damit stimmt auch der `keep-scroll`-Schlüssel), Version 0.20.2. Davor E-Mail-Suche wirklich repariert – eigentliche Ursache: leere Filterwerte (`?project=` der Option „Alle Projekte“) gaben mit `getInt()` 400, Turbo lud daraufhin die alte Seite neu; betraf alle GET-Filter mit „Alle …“ (Aufgaben, Beschlüsse, Kalender, Kontakte). `EmptyQueryListener` entfernt leere Query-Parameter. Dazu Suche beim Tippen (`live-search`-Controller, Formular mit `data-turbo-action="replace"` → Morphing, Feld behält Text und Fokus); Tests fielen nicht auf, weil es dort keine Projekte gab. Version 0.20.1. Davor KI-Agenten (Phase 36) – MCP-Schnittstelle `/mcp` mit persönlichen Tokens und OAuth für claude.ai, Werkzeuge für E-Mails (nur Entwürfe), Kontakte, Einrichtungen, Kalender, Forum, Handbuch, Dateien; Bereich pro Organisation, standardmäßig aus; Version 0.20.0. Davor: E-Mail-Suche repariert – jedes Wort einzeln im ganzen Text, in Empfängern und Anhang-Namen, Wortgruppen in Anführungszeichen, aus dem Eingang auch erledigte Nachrichten (`MessageFilter::terms()`, `searchesAllFolders()`), Version 0.19.1; davor 2026-10-15: Einrichtungen mit Vertretung und Stellvertretung unter Kontakte (`Facility`, Personen als Kontakte über `FacilitySeats`, „Gemeldet am“ mit Prüfhinweis nach einem Jahr, Filter, Rundschreiben über `mail_compose?facilities=`, Bereich `Feature::Facilities`; Excel-Import der Stadt folgt, sobald das Format bekannt ist; Entscheidung 92), Version 0.19.0; davor Termine im Dunkelmodus lesbar (`.event-tint`), Android-Leiste unten nach Farbschema (Manifest pro Person), Profil am Handy direkt mit Bereichsliste, Ende folgt dem Beginn (`event-end`), Aufgaben nur mit Frist (Entscheidung 91), Version 0.18.1; davor Automatisch speichern beim Bearbeiten (`autosave-form` + `AutosaveListener`, Kalender benachrichtigt erst beim Speichern, Handbuch eine Version pro Bearbeitung), Browser-Sicherung für Neues/Kommentare/Antworten (`form_backup.js`), mitwachsende Textfelder, CSRF-Fehler beim Entwurfs-Speichern behoben (Entscheidung 90), Version 0.18.0; davor Mehrere Projekte pro E-Mail (`message_project`, Mehrfachauswahl, Sammelaktion Zuordnen/Entfernen) und Liste behält beim Anklicken die Scrollposition (`keep_scroll`, Entscheidung 89); davor Push-Fehlerursachen in der Testnachricht, Push über den HTTP-Client der App (Hoster ohne `curl_multi_exec`); davor 2026-10-12: Push-Benachrichtigungen konfigurierbar – Kategorien pro Person (`PushCategory`, `User::wantsPush()`), neue Benachrichtigungen für Direktnachrichten, Sitzungseinladungen und Kontaktanfragen ohne Zuständige, Push bei neuen E-Mails (opt-in, Zusammenfassung je Abruf, nicht beim ersten Abruf), Testnachricht, Zahl am App-Symbol (Badging API), `PushGateway` mit Fake für Tests (Entscheidung 88), Version 0.17.0; davor Öffentliche Seite – Design (Klassisch/Banner/Schlicht), Farbschema (Standard hell statt Gerät der Besucher) und Akzentfarbe pro Organisation, Kontaktformular und Verteiler-Anmeldung direkt auf der Startseite mit Anker-Navigation (`PublicPage`), axe-Prüfung aller Designs hell/dunkel (Entscheidung 87), Version 0.16.0; davor 2026-10-11: Sprung zu Abschnitten (z. B. Verwaltung → Mitglieder) verschob den ganzen App-Rahmen – `overflow-clip` statt `overflow-hidden` (scrollIntoView scrollt auch versteckte Überläufe), Browser-Test dazu, MailTest an „Für mich erledigt“ angepasst; davor 2026-10-10: Systemmails kamen bei Microsoft 365 nicht an (Quarantäne, geteilte Hoster-IP; mail-tester 10/10) – Testmail unter `/admin/mail`, Mailfehler als error im Log (auch `app:notify`), `List-Unsubscribe` mit One-Click in Benachrichtigungsmails, Anleitung Mailjet in `docs/BETRIEB.md` (Entscheidung 86), Version 0.15.1; offen: Mailjet-Konto bestätigen, DNS (DKIM, SPF-include) und `MAILER_DSN` je Instanz; davor 2026-10-09: Mehrere Instanzen – Staging stage.rokoso.de automatisch bei jedem Push, Live rokoso.de und rokoso.stev-halle.de von Hand (Workflow mit Ziel, `bin/deploy <ziel …>`), Passwortschutz per `BASIC_AUTH` (Entscheidung 85); offen: Instanz stage.rokoso.de anlegen, GitHub-Environments `stage`/`rokoso`/`stev-halle`; davor 2026-10-08: „Erledigt“ und Wiedervorlage persönlich (`MessageUserState`), zusätzlich „Für alle erledigt“ (Entscheidung 84), Version 0.15.0; davor 2026-10-06: Cron per URL `/_cron/<CRON_TOKEN>` für den Webhoster (geplante Aufgaben dort nur mit PHP 8.2; Entscheidung 83; still bei Erfolg, 500 mit Ausgabe bei Fehlern, damit der Cron-Dienst nur dann mailt), offen: Token in `shared/.env.local` und Aufgabe in KeyHelp; davor Anhänge einer E-Mail kompakt im Kopf (Chips mit Größe und „Merken“) statt unter dem Text, Version 0.14.5; davor PWA ließ sich nicht installieren – Apache-Alias `/icons/` des Webhosters verdeckte unsere Icons (404), Ordner nach `public/app-icons` verschoben (Entscheidung 82), Version 0.14.4; davor Umlaute in der HTML-Ansicht – `<meta charset>` im Mail-HTML (Outlook: windows-1252) ließ den HTML5-Parser des Sanitizers den UTF-8-Text erneut dekodieren; wird jetzt vor dem Bereinigen entfernt (`MessageHtmlRenderer`), gespeicherte Daten waren korrekt, Version 0.14.3; davor Umlaute in E-Mails ohne Zeichensatz-Angabe (bzw. „US-ASCII“) – gültiges UTF-8 wird als UTF-8 gelesen statt als ISO-8859-1 (`MessageParser::body()`), Version 0.14.2; davor Menü „Verfassen“ wieder einzeilig, Erklärungen stattdessen ausführlicher als Einleitung auf den Seiten zum Anlegen (Makro `ui.intro`, beim Kalender je nach gewähltem Typ per CSS), Version 0.14.1; davor Verständlichkeit – Hilfe-Center aus Markdown-Artikeln in `help/` (Bereiche + Anleitungen, „?“-Link je Bereich, Suche und Palette, Entscheidung 81), Menü „Verfassen“ mit Erklärungen und Sitzung/Abstimmung/Umfrage, Einleitungen auf den Übersichtsseiten, einheitliche Begriffe (Organisation, E-Mail-Konto, Mitglied, Handbuch), „Erste Schritte“ auch für Mitglieder (Profilbild, Kalender-Abo, Zwei-Faktor), Version 0.14.0; davor 2026-10-05: Neue Umfrage mit Hinweis auf den zweiten Schritt (Fragen) und Knopf „Weiter zu den Fragen“, Version 0.13.3; davor Dunkelmodus: fehlende Farbtöne (amber 100/300/700/900/950, emerald 100/600/700, green-700, sky) in der Dunkel-Palette ergänzt – Ersatzcode-Hinweis war unlesbar, Version 0.13.2; davor Deployment von lokal per `bin/deploy` (gleiche Schritte wie der Workflow, Upload per tar über SSH, Einstellungen in `.env.deploy.local`, Entscheidung 80), README: Docker nur optional; davor Einladungen überstehen einen gescheiterten Mailversand, „Link kopieren“ bei offenen Einladungen (Entscheidung 79), Version 0.13.1; davor Einladungen: bestehende Konten bekommen zusätzlich eine Benachrichtigung zum Annehmen, Link nur mit dem Konto der eingeladenen Adresse annehmbar, Mail-Text je nach Konto (Entscheidung 78), Version 0.13.0; davor Intervall der Wiederholung als „Wiederholen alle [n] Wochen“ (nur bei Wiederholung sichtbar), Anzeige „Alle 2 Wochen am Donnerstag“ auch in Einladungen, Version 0.12.1; davor Fehler von Staging behoben – Doctrine-Deprecations (`SortDirection`, `ON` statt `WITH`), Seite ließ sich über das Ende hinaus scrollen (absolut positionierte Elemente in langen Listen), Hinweis „Neue Nachrichten“ im Dunkelmodus unlesbar (Entscheidung 76); davor Wiederholung „monatlich am 2. Donnerstag“ bzw. „am letzten Donnerstag“ (Entscheidung 75), Version 0.12.0; Link „Verteiler abonnieren“ nur noch mit öffentlich abonnierbarem Verteiler; davor Vertraulicher Kontakt – anonyme Nachrichten mit Verlauf über die öffentliche Seite, Zugangscode statt Konto, Inhalte pro Gespräch verschlüsselt, nur Vertrauenspersonen lesen, Löschfrist in Monaten (Entscheidung 74), Version 0.11.0; davor Liste und Kommentarspalte per Ziehen/Pfeiltasten verschiebbar, Breite in % mit Grenzen, Cookie pro Gerät (Entscheidung 73), Version 0.10.0; davor Staging-Fehler behoben (Icons nur lokal, HttpClient ohne `curl_multi_exec`); davor Spam-Ordner: Spam wird abgerufen, aber nur im Ordner „Spam“ gezeigt (Header `X-Spam-Flag`, „Absender sperren“, „Kein Spam“, Entscheidung 72), dazu Rechteprüfung beim Bearbeiten/Löschen von Postfach-Regeln repariert (500er); davor Versionen und „Neuigkeiten“ aus `CHANGELOG.md` (Profil + Hinweis auf „Heute“, Entscheidung 71), Version 0.9.0; davor 2026-10-04: Deployment per GitHub Actions auf Staging (GN2) mit Deploy-Hook `/_deploy` (Entscheidung 70), Repository github.com/xong/Rokoso, erster Stand läuft unter https://rokoso.robert-rupf.host-011.gn2.hosting (CI baut Assets vor den Tests, Zeitzone Europe/Berlin, `assets/vendor` bleibt im AssetMapper für `asset-map:compile`); offen: Mail-Zugang in `shared/.env.local`, Cronjobs auf dem Server; davor Umbenennung in Rokoso inkl. Datenbank `rokoso` (neu angelegt, Entscheidung 69), Stimulus-Loader des Bundles aus AssetMapper ausgeschlossen (CSS lud nach Neubau nicht); davor öffentliche Seite in der Organisationsfarbe (Entscheidung 68), Verteiler als Unterpunkt „Kontakte → Verteiler“, in der Befehlspalette und per Knopf am Verteiler-Filter; davor Bereiche pro Organisation ein-/ausschaltbar (Organisation bearbeiten → „Bereiche“), Inhalte abgeschalteter Bereiche ausgeblendet statt gelöscht (Entscheidung 67); davor JavaScript als ein Bündel per esbuild (`app:js:build`), Hash-URLs für JS/CSS mit Turbo-Reload, `?v=` für Icons, Service-Worker-Cache versioniert (Entscheidung 66); Markenfarbe auf gedecktes Moosgrün #417230 mit weißer Schrift umgestellt (Entscheidung 65 ergänzt); davor Logo (Strahlenkranz) als SVG mit Favicon, PWA-Icons und Mail-Logo aus `docs/logo/generate.py`, Flächen neutral grau (Entscheidung 65); davor „Passwort anzeigen“ in allen Passwortfeldern, eingeklappte Navigation scrollbar (Entscheidung 64); davor Umbenennung in Koopio (inkl. Datenbank `koopio`, neu angelegt) und Zeiger-Cursor für Buttons; Entscheidung 63; davor Phase 34 (Abrufstatus mit Hinweis für Admins auf „Heute“ und in der Organisation, Abruf beim Öffnen gedrosselt über `MAIL_SYNC_INTERVAL`, Browser-Tests mit Panther (`composer test:browser`), axe-Prüfung hell/dunkel mit behobenen Kontrast- und Tastaturfundstellen, Docker-Image mit FrankenPHP und `compose.prod.yaml`; Entscheidung 62); davor Phase 33 (Zwei-Faktor-Anmeldung per TOTP mit Ersatzcodes, „Überall abmelden“ über Sitzungsstempel, Datenexport als JSON und Konto löschen = anonymisieren, Löschfristen pro Organisation in `app:notify`, Sicherheitsprotokoll, Plattform-Admin unter `/admin` mit `app:user:promote`, Muster Verarbeitungsverzeichnis in `docs/BETRIEB.md`; Entscheidung 61); davor Phase 32 (Direktnachrichten nur an Personen, Umwandlung alter Gruppen-Nachrichten in Forenthemen per `app:messages:convert-group`, Menü „Verfassen“, gruppierte Seitenleiste mit Bereich „Verwaltung“, mobile Leiste unten und Wischgesten im Postfach, Turbo-Morphing, Leer-Zustände mit Knopf, „Erste Schritte“ auf der Startseite; Entscheidung 60); davor Phase 31 (Startseite „Heute“ als Einstieg nach dem Login, globale Suche über alle Bereiche, Befehlspalette Strg+K mit Tastenkürzeln und Übersicht `?`, Live-Zähler mit Hinweis auf neue Nachrichten; Entscheidung 59; Sichtprüfung im Browser steht aus, Erweiterung nicht verbunden); davor Phase 30 (Vorschau für PDF/Bilder/Text, Versionen beim erneuten Hochladen mit Wiederherstellen, Freigabelinks mit Ablauf und Download-Zähler, „Merken“ für Dateien, Anhänge, Nachrichten und Forenthemen, beim Schreiben aus allen Dateien anhängen, PWA-Teilen-Ziel; Entscheidung 58); davor Phase 29 (Einzeltermine einer Serie verschieben/absagen, iCal-Abo per geheimem Link im Profil, Erinnerung pro Eintrag, Gäste-Einladung mit .ics; Entscheidung 57); davor Phase 28 (öffentliche Seite pro Organisation unter `/p/{kurzname}`, einbettbar; Kontaktformular in den Eingang mit Themen und Anhängen; Umfragen mit Auswertung und CSV; Veranstaltungs-Anmeldung mit Platzgrenze; Verteiler-Abo mit Double-Opt-in und Austragen; Infoseite mit öffentlichen Beschlüssen und Terminen; konfigurierbarer Spamschutz; Entscheidung 56); davor Phase 27 (Kontakte mit Institution/Funktion, Verteiler pro Organisation mit Filter und Empfängervorschlag, Rundschreiben einzeln adressiert mit Fehlerprotokoll, Kontakt-Verlauf aus Nachrichten und Sitzungen, Notizen mit @-Erwähnungen, vCard-Import/-Export; Entscheidung 55); davor Phase 26 (Entwürfe mit automatischem Speichern, Kollisionshinweis, Adressvorschläge, Signaturen pro Konto, Textbausteine pro Organisation, Markdown-Werkzeugleiste mit Versand HTML + Text, Senden rückgängig über Warteschlange, Kopie in den IMAP-Gesendet-Ordner; Cron `app:mail:outbox`; Entscheidung 54); davor Phase 25 (Mitgliedschaft mit Funktion und Amtszeit, ehemalige Mitglieder ohne Zugriff, Gastzugang pro Projekt, Übergabe beim Amtswechsel, Projektleitung, Projekte archivieren, Handbuch mit Seitenbaum und Versionen; Entscheidung 53); davor Phase 24 (Abstimmungen offen/geheim, Entscheidung/Auswahl/Terminfindung, Umlaufbeschluss → Beschlussliste, gewählter Termin → Sitzung bzw. Kalender, Abstimmungen in Forenthemen und Sitzungen; Entscheidung 52); davor Phase 23 (Sitzungen mit Tagesordnung, TOP-Vorschlägen, Einladung per E-Mail mit .ics, Anwesenheit/Beschlussfähigkeit, Protokoll mit Freigabe und Druckansicht, Beschlussliste, Aufgaben aus TOPs, Stimmrecht pro Mitgliedschaft; Entscheidung 51); davor Phase 22 (Aufgaben ohne Pflichtfrist, Status offen/in Arbeit/erledigt, Liste Meine/Alle/Projekt, Board, Aufgabe aus Nachricht/Forenthema, Projektseite mit Terminen und Aufgaben; Entscheidung 50); davor Phase 21 (Benachrichtigungen mit Glocke, @-Erwähnungen, Beobachten, E-Mail sofort/täglich/aus, Web-Push; Cron `app:notify`; Entscheidung 49); davor Phase 20 (Status-Modell, Rückgängig, Wiedervorlage, Verlauf, Mehrfachauswahl, Threads, Regeln; Entscheidung 48); davor 2026-10-03: Dunkelmodus (Hell/Dunkel/System im Profil, Entscheidung 38); davor 2026-10-02: App.md 38–48 umgesetzt (Phasen 13–18: Drag&Drop, Hover-Leiste, Kalender-Layout, Projekt-Kommentare, Dateien, persönliche Ablage, Forum), je Phase ein Commit; 62 Tests grün; Sichtprüfung im Browser steht noch aus (Browser-Erweiterung war nicht verbunden) |

**Starten:** `docker compose up -d` · `php bin/console doctrine:migrations:migrate -n` · `php bin/console app:demo --mails` · `php bin/console tailwind:build --watch` · `php bin/console app:js:build --watch` · `php -S 127.0.0.1:8000 -t public public/index.php` → http://127.0.0.1:8000 (Login `demo@rokoso.test` / `demo-passwort`)

Legende: `[ ]` offen · `[~]` in Arbeit · `[x]` erledigt · Nummern in Klammern = Punkte aus `App.md`

---

## Phase 0 – Fundament
Ziel: lauffähige, leere Anwendung mit Layout-Gerüst.

- [x] 0.1 PHP 8.5 lokal (Mindestversion 8.4), Symfony 8.0, Git, MIT-Lizenz, README
- [x] 0.2 Pakete: Doctrine, Twig, Security, Mailer, Messenger, Forms, Validator, AssetMapper, Turbo, Stimulus, Twig Components, UX Icons (Lucide), Tailwind 4.3 (Standalone-Binary)
- [x] 0.3 Datenbank: `compose.yaml` (Projekt `rokoso`) mit MariaDB 11.8 (Port 3307, DB/Benutzer `rokoso`) + Mailpit; Verbindung getestet
- [~] 0.4 Basis-Layout: 3 Spalten, einklappbare Navigation (Cookie `nav_collapsed`), Flyouts im eingeklappten Zustand, mobil Off-Canvas-Navigation + Liste/Detail einzeln – **Sichtprüfung im Browser steht aus**
- [x] 0.5 Qualität: PHPUnit (Smoke-Tests Navigation), PHP-CS-Fixer, PHPStan Level 8, `composer check`; UI-Texte in `translations/messages.de.yaml`

## Phase 1 – Benutzer & Anmeldung (1, 2)
- [x] 1.1 `User`-Entity (E-Mail, Name, Passwort-Hash, Profilbild, verifiziert) + Migration
- [x] 1.2 Registrierung mit E-Mail-Bestätigung (symfonycasts/verify-email-bundle); Login erst nach Bestätigung
- [x] 1.3 Login / Logout / „Angemeldet bleiben“; alle App-Seiten nur angemeldet; Login-Drosselung
- [x] 1.4 Passwort vergessen (symfonycasts/reset-password-bundle)
- [x] 1.5 Profil: Bild, Name, Passwort ändern; E-Mail ändern mit erneuter Bestätigung
- [x] 1.6 Benutzermenü in der Navigation (Avatar/Initialen, Profil, Abmelden)
- [x] 1.7 Systemmails gestaltet (Twig-Inline-CSS), lokal über Mailpit

## Phase 2 – Organisationen & Mitglieder (6, 7, 8, 21, 22, 24)
- [x] 2.1 `Organization` (Name, Logo, Farbe, Beschreibung)
- [x] 2.2 `Membership` mit Rolle Administrator / Nutzer
- [x] 2.3 Organisation anlegen, bearbeiten; Mitglieder entfernen, Rollen ändern (Voter)
- [x] 2.4 Einladungen per E-Mail (Token-Link → Registrierung bzw. Beitritt)

## Phase 3 – Projekte (19, 23)
- [x] 3.1 `Project` (Name, Bild optional, Farbe, Beschreibung, Organisation optional)
- [x] 3.2 Verwaltung durch Org-Administratoren

## Phase 4 – E-Mail-Konten (9)
- [x] 4.1 `MailAccount` je Organisation: IMAP + SMTP (Host, Port, Verschlüsselung, Benutzer, Passwort verschlüsselt gespeichert)
- [x] 4.2 Verbindungstest im Formular

## Phase 5 – E-Mail lesen (10, 11, 12, 16, 17, 25)
- [x] 5.1 Datenmodell `Message` (E-Mail **und** interne Nachricht), `Attachment`
- [x] 5.2 IMAP-Sync als Console-Befehl (Cron-fähig), Bibliothek webklex/php-imap
- [x] 5.3 Liste: gruppiert nach Heute / Gestern / 7 Tage / 30 Tage / Älter; Absender, Datum, Betreff, Ausschnitt, Icons; Org-Farbe
- [x] 5.4 Detailansicht: Kopfdaten, Anhänge, Text/HTML-Umschalter (HTML bereinigt, in Sandbox-iframe)
- [x] 5.5 Ordner: Eingang (Standard), Ausgang, Papierkorb

## Phase 6 – Zusammenarbeit an E-Mails (13, 14, 15, 18, 20)
- [x] 6.1 Kommentarspalte (Autor, Datum, Text; Eingabe unten)
- [x] 6.2 Verantwortliche: Multiselect mit Suche + „Mir zuordnen“
- [x] 6.3 Projektzuordnung mit Suchliste
- [x] 6.4 Hover-Funktionsleiste: Projekt, verantwortlich, Antworten, Weiterleiten, Papierkorb
- [x] 6.5 Filter über der Liste: ohne Verantwortliche, meine, nach Projekt, …

## Phase 7 – E-Mail schreiben (18, 25)
- [x] 7.1 Neue E-Mail, Antworten, Weiterleiten (Konto wählen, Anhänge)
- [x] 7.2 Versand per SMTP, Ablage im Ausgang

## Phase 8 – Interne Nachrichten (34, 35)
- [x] 8.1 Nachrichten an Benutzer, Projekte oder Organisationen
- [x] 8.2 Anzeige/Behandlung wie E-Mails in derselben Liste

## Phase 9 – Kontakte (36, 37)
- [x] 9.1 `Contact` mit umfangreichen, aber gruppierten Feldern
- [x] 9.2 Avatar bzw. Initialen in E-Mail-Liste und -Detail

## Phase 10 – Kalender (26–33)
- [x] 10.1 `CalendarItem` (Termin/Aufgabe): Titel, Projekt, Ort, Von-Bis/ganztägig, Beschreibung, Verantwortliche, Teilnehmer, URL, erledigt
- [x] 10.2 Monatsansicht mit Navigation und Monats-/Jahrauswahl
- [x] 10.3 Tages- und Wochenansicht (Zeitleiste, ganztägige oben)
- [x] 10.4 Anlegen, zuweisen, erledigen, löschen
- [x] 10.5 Wiederholungen (RRULE, rlanvin/php-rrule)

## Phase 11 – PWA & Mobile
- [x] 11.1 Web-App-Manifest, Icons, Service Worker
- [~] 11.2 Mobile Feinschliff (Ungelesen-Zähler, Safe Areas); Web-Push-Benachrichtigungen noch offen

## Phase 12 – Betrieb
- [x] 12.1 Deployment-Anleitung (`docs/BETRIEB.md`: Cron für Sync, kein Worker nötig)
- [x] 12.2 Backup, Updates, Admin-Doku; Demodaten-Befehl `app:demo`

## Phase 13 – E-Mail-Feinschliff (38, 39, 40, 46, 47)
- [x] 13.1 Anhänge per Drag&Drop (E-Mail schreiben, interne Nachricht)
- [x] 13.2 Hover-Funktionsleiste unten links
- [x] 13.3 Auswahllisten (Projekt, Verantwortliche) schließen bei Klick außerhalb und mit Esc
- [x] 13.4 Nachrichten mit Projekt nicht mehr im Eingang; neuer Unterpunkt „Alle E-Mails“; Nachrichten beim Projekt sichtbar

## Phase 14 – Kalender-Layout (48)
- [x] 14.1 Mittlere Spalte: Mini-Monat mit KW und Punkten, darunter „Demnächst“
- [x] 14.2 Detail: Woche (Standard) / Tag mit gleich hohen Stunden-Slots, Einträge positioniert, ganztägige oben

## Phase 15 – Projekt-Kommentare (43)
- [x] 15.1 `Comment` verallgemeinert (Nachricht, Projekt, Datei); Kommentarspalte beim Projekt

## Phase 16 – Dateien (41, 42)
- [x] 16.1 `Folder` (Hierarchie, Organisation/Projekt) und `File` (Speicher wie Anhänge)
- [x] 16.2 Menüpunkt „Dateien“: Ordner anlegen/umbenennen/löschen, hochladen (auch Drag&Drop), herunterladen
- [x] 16.3 Datei-Detail mit Projektzuordnung und Kommentarspalte

## Phase 17 – Persönliche Ablage (44)
- [x] 17.1 Dateien und E-Mail-Anhänge in die eigene Ablage legen (Verweis, keine Kopie)
- [x] 17.2 Beim Schreiben einer E-Mail Dateien aus der Ablage anhängen

## Phase 18 – Forum (45)
- [x] 18.1 Bereiche (Hierarchie, Organisation/Projekt), Themen, Beiträge
- [x] 18.2 Markdown mit Bildern (Drag&Drop) und Dateianhängen
- [x] 18.3 Bearbeiten/Löschen, ungelesene Themen, Projektzuordnung

## Phase 19 – Dunkelmodus
- [x] 19.1 Farbschema im Profil wählbar (Hell, Dunkel, System)
- [x] 19.2 Dunkle Farbpalette über CSS-Variablen, Flächen `bg-surface`

---

## Ausbau 2 – Ergebnis des Systemvergleichs (2026-10-03)
Grundlage: Vergleich mit Front/Help Scout/Zammad (gemeinsames Postfach), Nextcloud (Groupware), Discourse (Forum), OpenSlides/Loomio (Gremienarbeit), SchoolFox/Sdui (Elternkommunikation). Entscheidungen des Projektinhabers: #39–#47 in `ENTSCHEIDUNGEN.md`. Reihenfolge: Gremienarbeit früh, weil sie den Großteil der Arbeitszeit ausmacht.

## Phase 20 – Postfach: Status-Modell
- [x] 20.1 Status **offen/erledigt** pro Nachricht (wer, wann); Eingang = offen, unabhängig vom Projekt (ersetzt Entscheidung 34; Projektzuordnung bleibt); Ordner „Erledigt“; neue Antwort in der Unterhaltung öffnet wieder
- [x] 20.2 **Rückgängig-Meldung** (Toast) für erledigt, Papierkorb, Projekt
- [x] 20.3 **Wiedervorlage** („Snooze“ bis Datum) mit Ordner „Wiedervorlage“; fällige tauchen wieder im Eingang auf
- [x] 20.4 **Verlauf** pro Nachricht (zugewiesen, Projekt, erledigt, beantwortet, weitergeleitet)
- [x] 20.5 **Mehrfachauswahl** in der Liste mit Sammelaktionen (erledigt, Papierkorb, Projekt, zuweisen, gelesen)
- [x] 20.6 **Unterhaltungen (Threads)** über `In-Reply-To`/`References`, im Detail als Verlauf
- [x] 20.7 **Regeln** pro Konto (Absender/Betreff enthält … → Projekt, Verantwortliche, erledigt)

## Phase 21 – Benachrichtigungen
- [x] 21.1 `Notification` + **Glocke** in der Navigation (zugewiesen, erwähnt, Kommentar, neues Thema/Beitrag in beobachtetem Bereich, Termin/Aufgabe fällig, Abstimmung offen, Kontaktanfrage)
- [x] 21.2 **@-Erwähnungen** in Kommentaren und Forum (Autovervollständigung)
- [x] 21.3 **Beobachten** von Forenbereichen/Themen und Projekten
- [x] 21.4 **E-Mail-Benachrichtigung** sofort/täglich/aus pro Person (Cron `app:notify`)
- [x] 21.5 **Web-Push** für die PWA (VAPID, minishlink/web-push)

## Phase 22 – Aufgaben
- [x] 22.1 Aufgaben ohne Pflichtdatum (Frist optional), **Aufgabenliste** „Meine“/„Alle“/pro Projekt
- [x] 22.2 **Board** (offen / in Arbeit / erledigt)
- [x] 22.3 **Aufgabe aus Nachricht oder Forenthema** erstellen (mit Verweis)
- [x] 22.4 Projektseite zeigt Termine und Aufgaben

## Phase 23 – Gremienarbeit: Sitzungen und Beschlüsse
- [x] 23.1 **Sitzung** (Gremium = Organisation, Termin, Ort/Videolink, Status geplant/eingeladen/durchgeführt/Protokoll freigegeben)
- [x] 23.2 **Tagesordnung**: TOPs sortierbar, Verantwortliche, Dauer, Anlagen; TOP-Vorschläge der Mitglieder
- [x] 23.3 **Einladung** per E-Mail (Mitglieder + externe Gäste) mit Tagesordnung und .ics; Warnung bei unterschrittener Einladungsfrist (pro Organisation einstellbar)
- [x] 23.4 **Anwesenheit** und Beschlussfähigkeit (Quorum pro Organisation, zählt Stimmberechtigte)
- [x] 23.5 **Protokoll** je TOP, Freigabe, Druckansicht (Browser „Als PDF speichern“)
- [x] 23.6 **Beschlüsse** mit Abstimmungsergebnis; **Beschlussliste** (durchsuchbar, filterbar nach Jahr/Projekt)
- [x] 23.7 Aufgaben aus dem Protokoll (Verantwortliche, Frist) → Aufgabenliste

## Phase 24 – Abstimmungen und Terminfindung
- [x] 24.1 **Stimmrecht** als Kennzeichen pro Mitgliedschaft (Standard: ja)
- [x] 24.2 **Abstimmung** (Ja/Nein/Enthaltung oder Auswahl, Einfach-/Mehrfachwahl), Frist, Ergebnis; **offen (namentlich) oder geheim** (gespeichert wird nur, dass jemand abgestimmt hat)
- [x] 24.3 **Umlaufbeschluss** (Abstimmung mit Frist außerhalb einer Sitzung → Beschlussliste)
- [x] 24.4 **Terminfindung** (Vorschläge ja/vielleicht/nein; gewählter Termin → Kalender bzw. Sitzung)
- [x] 24.5 Abstimmungen in Forenthemen und Sitzungen

## Phase 25 – Mitgliedschaften: Amtszeiten, Gäste, Übergabe, Wissen
- [x] 25.1 Mitgliedschaft mit **Funktion** (Vorsitz, Kasse, Schriftführung …) und **Amtszeit** bis; abgelaufene werden „ehemalig“ (kein Zugriff mehr)
- [x] 25.2 **Gastzugang pro Projekt**: Rolle „Gast“ sieht nur freigegebene Projekte (Forum, Dateien, Termine, Aufgaben), keine E-Mails, Kontakte oder Mitgliederdaten
- [x] 25.3 **Übergabe**: Zuweisungen, Aufgaben, Projekte einer Person an eine andere übertragen
- [x] 25.4 **Wissen/Handbuch** pro Organisation: Seiten (Markdown, Hierarchie, Versionen)
- [x] 25.5 **Projekte archivieren** (abgeschlossen, aus Auswahllisten ausgeblendet)

## Phase 26 – Postfach: Schreiben
- [x] 26.1 **Entwürfe** (automatisch gespeichert, Ordner „Entwürfe“)
- [x] 26.2 **Kollisionshinweis** „X schreibt gerade eine Antwort“ (offener Entwurf zur selben Nachricht)
- [x] 26.3 **Empfänger-Autovervollständigung** aus Kontakten und Kontaktgruppen
- [x] 26.4 **Signaturen** (pro Person und Konto) und **Textbausteine** (pro Organisation)
- [x] 26.5 **Senden rückgängig** (kurze Verzögerung mit Abbrechen)
- [x] 26.6 **Rich-Text** per Markdown-Editor mit Werkzeugleiste; Versand als HTML + Text
- [x] 26.7 Gesendete Mails zusätzlich per IMAP in den **Gesendet-Ordner** des Servers kopieren (pro Konto abschaltbar)

## Phase 27 – Verteiler und Kontakte
- [x] 27.1 Kontakt: **Institution** (z. B. Schule) und **Funktion** (Schulleitung, Elternbeirat, Schulamt …)
- [x] 27.2 **Kontaktgruppen** (Verteiler)
- [x] 27.3 **Rundschreiben** an Gruppen über ein Org-Konto (einzeln adressiert, keine offenen Empfängerlisten), im Ausgang nachvollziehbar
- [x] 27.4 **Kontakt-Verlauf**: Nachrichten, Termine, Notizen zum Kontakt
- [x] 27.5 **vCard** importieren/exportieren

## Phase 28 – Öffentliche Mitwirkung (ohne Konto, je Funktion in der Organisationsverwaltung an-/abschaltbar)
- [x] 28.1 Öffentliche Seite pro Organisation (eigene URL, einbettbar), Spamschutz **konfigurierbar** durch Org-Admins: unsichtbar (Lockfeld, Mindestzeit, Drosselung) und optional E-Mail-Bestätigung
- [x] 28.2 **Kontaktformular** → landet im Eingang (Konto wählbar): Schule/Einrichtung, Dateianhänge (begrenzt), **Themenauswahl nur wenn Themen aktiviert** (Thema → Projekt/Verantwortliche), **Eingangsbestätigung nur wenn vom Absender gewünscht**, Datenschutzhinweis
- [x] 28.3 **Öffentliche Umfragen** (Elternbefragung per Link; Fragetypen Auswahl/Mehrfach/Skala/Freitext; anonym oder mit Kontakt; Auswertung + CSV)
- [x] 28.4 **Veranstaltungs-Anmeldung** (Termin öffentlich, Anmeldung mit Platzbegrenzung, Teilnehmerliste)
- [x] 28.5 **Verteiler-Selbstanmeldung** (Bestätigungslink, jederzeit abmeldbar → Kontaktgruppe)
- [x] 28.6 **Öffentliche Infoseite** (Neuigkeiten, ausgewählte Beschlüsse, öffentliche Termine)

## Phase 29 – Kalender-Ausbau
- [x] 29.1 **Einzeltermine einer Serie** ändern oder absagen
- [x] 29.2 **iCal-Abo** (persönlicher geheimer Link) für Handy-Kalender
- [x] 29.3 **Erinnerungen** vor Terminen/Fristen (über Benachrichtigungen)
- [x] 29.4 **Einladungen an Externe** als .ics per E-Mail
- [x] 29.5 **Monatlich am n-ten Wochentag** („am 2. Donnerstag“) und **am letzten Wochentag** des Monats, Beschriftung passend zum Beginn

## Phase 30 – Dateien-Ausbau und Ablage
- [x] 30.1 **Vorschau** (PDF/Bilder) im Datei-Detail
- [x] 30.2 **Versionen** beim erneuten Hochladen
- [x] 30.3 **Freigabelinks** für Externe mit Ablaufdatum
- [x] 30.4 **Ablage als „Merken“**: Stern an Dateien, Anhängen, Nachrichten, Forenthemen; beim Schreiben aus allen Dateien anhängen
- [x] 30.5 **PWA-Teilen-Ziel** (Dateien aus anderen Apps an Rokoso teilen)

## Phase 31 – Start, Suche, Tastatur
- [x] 31.1 **Startseite „Heute“**: meine offenen Nachrichten, fällige Aufgaben, nächste Termine/Sitzungen, offene Abstimmungen, neue Forenthemen, Erwähnungen
- [x] 31.2 **Globale Suche** über Nachrichten, Dateien, Forum, Kontakte, Termine, Beschlüsse, Wissen
- [x] 31.3 **Befehlspalette** (Strg+K) und **Tastenkürzel** mit Übersicht (`?`)
- [x] 31.4 **Ungelesen-Zähler** an Eingang/Ordnern; Hinweis auf neue Nachrichten ohne Neuladen

## Phase 32 – Navigation und Usability
- [x] 32.1 **Interne Nachrichten nur noch an Personen**; Gruppen-Nachrichten werden zu Forenthemen (Migration bestehender Daten)
- [x] 32.2 **„Verfassen“-Knopf** (E-Mail, Direktnachricht, Forenthema, Termin, Aufgabe) statt Menüpunkten
- [x] 32.3 Bereich **„Verwaltung“** (Organisationen, Mitglieder, E-Mail-Konten, Regeln, Textbausteine, öffentliche Mitwirkung); Navigation neu gruppiert
- [x] 32.4 **Mobile Navigationsleiste** unten; Wischgesten in der Nachrichtenliste
- [x] 32.5 **Turbo Frames/Streams** für Aktionen ohne Neuladen der Seite
- [x] 32.6 **Leere Zustände** mit Handlungsaufforderung, **Einrichtungsassistent**, Hilfetexte

## Phase 33 – Sicherheit und Datenschutz
- [x] 33.1 **Zwei-Faktor-Anmeldung** (TOTP, scheb/2fa-bundle)
- [x] 33.2 **Überall abmelden** (Sitzungen ungültig machen)
- [x] 33.3 **Konto löschen** und **Datenexport** (DSGVO)
- [x] 33.4 **Löschfristen**: Papierkorb nach X Tagen, Nachrichten und öffentliche Einsendungen nach X Jahren (pro Organisation)
- [x] 33.5 **Sicherheitsprotokoll** (Anmeldungen, Rollenänderungen, Löschungen)
- [x] 33.6 **Plattform-Admin** (Benutzer sperren/löschen, Organisationen einsehen)
- [x] 33.7 Muster für das Verzeichnis der Verarbeitungstätigkeiten in `docs/BETRIEB.md`

## Phase 34 – Betrieb und Qualität
- [x] 34.1 **Abrufstatus** pro Konto (letzter Abruf, Fehler) für Admins sichtbar, Hinweis bei Fehlern
- [x] 34.2 Abruf beim Öffnen der App (gedrosselt) zusätzlich zum Cron
- [x] 34.3 **Browser-Tests** mit symfony/panther für Kernabläufe
- [x] 34.4 **Docker-Image** für den Betrieb
- [x] 34.5 Barrierefreiheit: automatische Prüfung (axe) + Screenreader-Stichprobe (NVDA, manuell durch den Projektinhaber – steht aus)

## Phase 35 – Vertraulicher Kontakt
- [x] 35.1 **Vertrauenspersonen** pro Mitgliedschaft (Haken in der Mitgliederverwaltung, Kennzeichnung in der Organisation)
- [x] 35.2 Öffentliche Seite `/p/{kurzname}/confidential`: anonym schreiben, **Zugangscode** einmalig anzeigen, mit Code weiterschreiben und Antworten lesen; optionale E-Mail-Adresse nur für Hinweise ohne Inhalt
- [x] 35.3 Interne Ansicht „Vertraulich“ nur für Vertrauenspersonen (offen/erledigt, antworten, löschen, Zähler im Menü, Benachrichtigung ohne Inhalt)
- [x] 35.4 Verschlüsselung pro Gespräch (libsodium), nur Datum statt Uhrzeit, keine IP-Adressen, keine Zwischenspeicherung
- [x] 35.5 Löschfrist in Monaten nach der letzten Nachricht (Organisationsverwaltung, `RetentionCleaner`)
- [ ] 35.6 Später, falls gewünscht: Ende-zu-Ende-Verschlüsselung mit Schlüsseln der Vertrauenspersonen

## Phase 36 – KI-Agenten (MCP)
- [x] 36.1 MCP-Schnittstelle `/mcp` (eigene Implementierung), Bereich „KI-Agenten“ pro Organisation, standardmäßig aus
- [x] 36.2 Zugang: persönliche Tokens im Profil (Bereiche, Gültigkeit, Widerruf) und OAuth 2.1 für claude.ai/Claude Desktop (Zustimmungsseite)
- [x] 36.3 Werkzeuge: E-Mails (lesen, sortieren, zuordnen, kommentieren, Entwürfe), Kontakte und Einrichtungen, Aufgaben und Termine, Forum, Handbuch, Dateien, Suche
- [x] 36.4 Kennzeichnung „über KI-Agent“, Löschfristen für alte Zugänge, Export/Löschen des Kontos, Hilfeartikel
- [ ] 36.5 Später, falls gewünscht: Dateien hochladen, Benachrichtigungen an Agenten (Webhooks)

## Phase 37 – Öffentliches Forum (Branch `feature/community`, nach Vorbild Discourse)
- [x] 37.1 Forum unter `/p/{kurzname}/forum`, ein- und ausschaltbar in den Einstellungen der öffentlichen Seite (Vorschau für Admins), Kategorie „Allgemein“ beim Einschalten
- [x] 37.2 Registrierung und Anmeldung per E-Mail-Link (Rokoso-Konto ohne Passwort) oder mit Rokoso-Passwort; Forumprofil mit Benutzername
- [x] 37.3 Kategorien mit Sichtbarkeit (öffentlich/nur angemeldet), „nur Moderation eröffnet Themen“, Lösungen; Themenlisten Neueste/Neu/Ungelesen/Top/Kategorien
- [x] 37.4 Themen und Antworten (Markdown, Zitat, Antwort auf Beitrag), Gefällt mir, @-Erwähnungen, Lesezeichen, Lösung, Anheften, Schließen, Verschieben, Suche, Profilseiten
- [x] 37.5 Benachrichtigungen (Glocke, Beobachten/Verfolgen/Normal/Stumm, E-Mail sofort/täglich nur nach Einstellung, One-Click-Abbestellen)
- [x] 37.6 Moderation: Freigabe der ersten Beiträge, Meldungen, Moderatoren, Vertrauen, Sperren; Forum verlassen und Konto löschen anonymisieren, Export
- [ ] 37.7 Test durch den Projektinhaber, danach Merge in `main`

## Phase 38 – Forum: Bedienung wie Discourse (Branch `feature/community`)
- [x] 38.1 Ehrlicher Vergleich mit Discourse in `docs/FORUM-DISCOURSE.md` (Prioritäten A–C)
- [x] 38.2 Themenansicht als Endlos-Strom in beide Richtungen, URL folgt dem Lesen, Einstieg an einer Beitragsnummer mit Hervorhebung, Blätterlinks ohne JavaScript
- [x] 38.3 Zeitleiste rechts (ziehbar, Tastatur), mobil Fortschrittsanzeige mit Schieberegler; Gelesen-Status nur für Beiträge im Blick
- [x] 38.4 Angedockter Editor: „Antwort an …“, verkleinern/vergrößern, Vorschau, Zitat aus Textauswahl, Entwurf im Browser, Strg+Enter; nach dem Senden Sprung zum neuen Beitrag
- [x] 38.5 Beiträge: Aktionsleiste mit „…“-Menü, Link kopieren, „Antwort an“ aufklappbar, Aktionen ohne Neuladen, Tastenkürzel, „Weitere Themen“ am Ende
- [x] 38.6 Prio C: Hinweis auf neue Antworten während des Lesens, „n Antworten“ unter einem Beitrag, wer hat „Gefällt mir“ gegeben, Bearbeiten im Editor, Beteiligte in Themenlisten, Glocke als Aufklappmenü (Entscheidung 103)
- [x] 38.7 Suche mit markierten Treffern und Filtern (Kategorie, Zeitraum, nur Themen); Tastenkürzel `?`, `/`, `g`+Buchstabe, `q`
- [x] 38.8 Farbschema umschalten (Hell/System/Dunkel): in der App unten in der Seitenleiste, auf öffentlichen Seiten und im Forum für Besucher:innen per Cookie
- [x] 38.8a Demodaten: 100 weitere Forenthemen über zehn Monate (Seitenblättern, geschlossene und unbeantwortete Themen); `app:demo` setzt die Debug-Sammler pro Thema zurück, damit es mit 128 MB auskommt
- [ ] 38.9 Test durch den Projektinhaber, danach Merge nach `main`

## Phase 39 – Forum für Eltern: Einstieg, Übersicht, geschlossene Gruppen (Branch `feature/community`, Entscheidung 104)
- [x] 39.1 Konten ohne Organisation: direkt ins Forum bzw. auf „Meine Foren“, Bereiche einer Organisation leiten um, reduzierte Seitenleiste, nur Push unter Benachrichtigungen
- [x] 39.2 Übersicht bei mehreren Foren/Organisationen: Kachel „Öffentliche Foren“ auf Heute, Menüpunkt mit Unterpunkt je Forum, Filter nach Organisation auf Heute, Wechsel zwischen Foren im Kontomenü des Forums
- [x] 39.3 PWA: Shortcuts je Konto, Installationshinweis im Forum, Push für Forenbenachrichtigungen, Badge mit Forenbenachrichtigungen
- [x] 39.4 Geschlossene Gruppen: anlegen (Moderation/vertrauenswürdige Mitglieder, abschaltbar), sichtbar/versteckt, Einladungslinks mit Ablauf, Anfragen, Leitung moderiert, Moderation nur gemeldete Beiträge, Archivieren (Löschung nach 12 Monaten), Löschen
- [x] 39.5 Datenschutz: Push ohne Inhalt aus Gruppen, Verlassen löscht Benachrichtigungen/Lesestand, Export und Kontolöschung mit Gruppen, Bestätigung „mindestens 16“, Hinweise in `docs/BETRIEB.md`
- [x] 39.6 Hilfeartikel „Geschlossene Gruppen im Forum“, Tests (`CommunityGroupTest`), Barrierefreiheitsprüfung der neuen Seiten
- [x] 39.8 Rückmeldungen vom Test auf Staging (0.28.1): Bestätigung nach Registrierung und Link-Anforderung (Weiterleitung auf `community_check_mail`, Turbo folgt nur Weiterleitungen), Forum oben auf der Startseite der öffentlichen Seite (neueste öffentliche Themen, `PublicPage`), Passwort festlegen/ändern im Forum (`community_password`), Entscheidung 105. Layoutauswahl lokal ohne Fehler – Rückfrage an den Projektinhaber
- [x] 39.9 Forenkonto und Organisation (0.29.0): Link „Eigene Organisation anlegen“ für reine Forenkonten (Meine Foren, Kontomenü des Forums), Startseite nach der Anmeldung im Profil (`User::$startPage`, `Community\StartPage`, Route `start` als Ziel nach der Anmeldung und `start_url` der PWA mit festem `id`), Hinweis für Eltern auf der Anmeldeseite, Entscheidung 106
- [x] 39.10 Layoutauswahl „ändert sich nicht“ (0.29.1): Ursache vermutlich ein Validierungsfehler weiter oben im langen Formular, die Ansicht bleibt nach dem Absenden (Turbo-Morphing) am Knopf stehen – Fehlerübersicht `_partials/form_error_summary.html.twig` über dem Speichern-Knopf
- [x] 39.11 Profilbild im Forum (0.30.0): `CommunityMember::$avatar` (je Forumprofil), Hochladen/Entfernen in den Forum-Einstellungen (`community_avatar`), Gravatar nur auf Knopfdruck serverseitig übernommen (`Community\Gravatar`, Tests `FakeGravatarClient`), Entscheidung 107
- [x] 39.12 Private Nachrichten im Forum (0.31.0): `CommunityConversation`/`CommunityConversationMember`/`CommunityMessage`, Regeln in `Community\CommunityMessages` (beginnen nur vertrauenswürdige Profile, an die Moderation oder in gemeinsamen geschlossenen Gruppen; Empfang abschaltbar `CommunityMember::$allowMessages`), Seiten `CommunityMessageController` unter `/p/{slug}/forum/nachrichten`, Symbol mit Zahl im Kopf, Melden → nur die Nachricht in „Prüfen“ (`community_message_review`), Push/Mail ohne Inhalt (Mail nur einmal bis gelesen), Verlassen und Konto löschen, Entscheidung 108
- [x] 39.13 Formatierter Editor (0.32.0): TipTap über dem Markdown-Textfeld (`rich_text_controller.js`, Bündel `build/editor.js` aus `assets/controllers/rich_text/editor.js`), im internen Forum (`forum/_editor.html.twig`), im öffentlichen Forum und in privaten Nachrichten (`community/_body.html.twig`), Werkzeugleiste als `_partials/markdown_toolbar.html.twig`, Umschalter „Markdown“, Entscheidung 109
- [ ] 39.7 Später: QR-Code für Einladungen, Ruhezeiten für Push, @alle in Gruppen, Schuljahreswechsel, Einladen per Nutzername

## Phase 40 – Verbesserungen nach der Recherche vom 19.12.2026 (Branch `claude/project-thread-vebsom`)
Bericht: Claude Doc „Rokoso: Verbesserungen, Usability und neue Funktionen“. Projektinhaberin: alles umsetzen, in vier Paketen.

- [x] 40.1 Paket 1 – Aufräumen (0.33.0, Entscheidung 110): Datum bei künftigen Terminen in Listen (`short_date`), Betreffzeile mobil, beschriftete Knöpfe im Postfach (xl), leere Kacheln auf Heute nach hinten, kleiner Link statt großem Leer-Zustand bei Organisationen, „Nächste Sitzung“, Übersicht oben im Eingang, Aufgabenfilter ohne Knopf, kurze Termine in der Wochenansicht, Navigation „Seiten“ und Reiter-Verlauf im öffentlichen Forum (mobil), doppelte Übersetzung in `ui.post_button` (`label_params`), Direktnachrichten ohne Projekt/Verantwortliche, „Internes Forum“ im Menü, wöchentliche Übersicht (`NotificationEmail::Weekly`, `Notification\WeekAhead`)
- [x] 40.2 Paket 2 – Sitzungen und Abstimmungen (0.34.0, Entscheidung 111): Zu-/Absage/Stellvertretung (`MeetingResponse`, `MeetingAnswer`, `Meeting::getExpectedQuorum()`, Anwesenheit vorbefüllt), Erinnerung an Nicht-Abstimmende (24 h vor Frist in `app:notify` mit `refKey`, Knopf `poll_remind` alle 6 h, `NotificationType::PollReminder`), Begründung zur Stimme (`PollBallot::$reason`, nicht bei geheimen), Sitzungsmappe als ZIP (`meeting_pack`), Sitzungsmodus (`meeting_present`), Umsetzung von Beschlüssen (`ResolutionProgress`, Notiz, Wiedervorlage in der Wochenübersicht, `CalendarItem::$resolution`, Filter, öffentlich)
- [x] 40.2b Später aus dem Bericht: ~~Kenntnisnahme bestätigen~~ (erledigt in 40.5.8), ~~unbeantwortete Anfragen/Abwesenheit im Postfach~~ (erledigt in 40.5.9), ~~Organisation als Archiv exportieren~~ (erledigt in 40.5.10)
- [x] 40.3 Paket 3 – Amtswechsel (0.35.0, Entscheidung 112): Sammel-Einladung `organization_invite_bulk` (Adressen, Einrichtungen, Verteiler → Einladungen + vorbereitete Rundmail), Beitrittslink `Organization::$joinToken` mit Anfrage/Freigabe (`JoinController`, `JoinRequest`), öffentliches Formular „Wahlergebnis melden“ (`PublicSettings::$reportEnabled`, `FacilityReport`, Übernahme unter `facility_reports`, Löschung nach 30 Tagen in `RetentionCleaner`), Filter und Rundschreiben „ohne Wahlmeldung“ (`Facility::termStart()` = 1. August), Checkliste `organization_term_change`, Vorlagen beim Anlegen (`OrganizationKind`: Bereiche + Ordner)
- [x] 40.3b geführte Einführung und Menü nach Nutzung (erledigt in 40.5.6)
- [x] 40.4 Paket 4 (0.36.0, Entscheidung 113): internes Forum ins Forum der öffentlichen Seite überführen (`InternalForumMerger`, `forum_merge`, `app:forum:merge`, `CommunityAccess::Organization`, Weiterleitungen über `legacy*Id`), Wahlen und Rangfolge (`PollKind::Election`/`Ranking`, `Poll::$seats`, Enthaltung als `PollOption::$abstention`, Borda-Punkte, „Wahl durchführen“ am TOP), gemeinsame Stellungnahmen im Handbuch (`WikiPage::$statement`, Kommentare je Absatz mit `Comment::$quote`, `wiki_statement_vote` → Umlaufbeschluss, Text gesperrt), Elternseiten auf Englisch (`translations/*.en.yaml`, `Locales`, `LocaleListener`, Umschalter `locale_switch`)
- [x] 40.4b Später: ~~weitere Sprachen~~ (erledigt in 40.5.3), ~~Sprache je Forumprofil für Benachrichtigungen~~ (erledigt in 40.5.13), ~~Stichwahl-Knopf und Wahlprotokoll~~ (erledigt in 40.5.7), ~~„Wer macht mit?“ und Punkte verteilen~~ (erledigt in 40.5.11), ~~2FA-Pflicht je Organisation~~ (erledigt in 40.5.12)/~~Passkeys~~ (erledigt in 40.5.15), ~~Suche in PDF-Anhängen~~ (erledigt in 40.5.14)
- [~] 40.5 Offene Punkte aus dem Bericht (Thread vom 20.12.2026, Branch `claude/project-thread-vebsom`, neuer PR)
  - [x] 40.5.1 Übernommenes Forum (0.37.0, Entscheidung 114): interne Themen mit Abstimmungen (`Poll::$communityTopic`, `poll_new?community_topic=`), Aufgaben (`CalendarItem::$sourceCommunityTopic`, `calendar_item_new?community_topic=`) und Projekt (`CommunityTopic::$project`, `community_topic_project`, Liste auf der Projektseite), Recht `CommunityTopicVoter::INTERNAL`; `InternalForumMerger::relink()` (auch `app:forum:merge {id} --relink`, Migration für bereits übernommene Organisationen) zieht Abstimmungen, Aufgaben, Projekte, Beobachten → `CommunityWatch::Watching` und „Gemerkt“ → Lesezeichen des ersten Beitrags um
  - [x] 40.5.2 Antworten per E-Mail (0.38.0, Entscheidung 115): Plus-Adressen-Test je Postfach (`mail_account_plus_test`/`_check`/`_confirm`, Testmail über das SMTP des Postfachs an `adresse+t<code>@…`, erkannt in `MailReplies::intercept()` beim Abruf oder per Link), ein Antwort-Postfach je Organisation (`MailAccount::$replyByMail`, `mail_account_reply`); Reply-To `adresse+r<code>@…` (`MailReplyAddress` je Person und Ziel, `MailReplyAddresses`) in Sofort-Benachrichtigungen (`Notification::$replyKind/$replyId`) und einzelnen Forenmails; Antworten werden Kommentar (Nachricht, Projekt, Datei, Kontakt, Stellungnahme), Forenbeitrag (intern bzw. übernommen, öffentliches Forum mit Bezug) oder Antwort auf Direktnachricht; `ReplyText` schneidet Zitat/Signatur ab, Abwesenheitsnotizen (`ParsedMessage::$autoReply`) werden verworfen
  - [x] 40.5.3 Weitere Sprachen der Elternseiten (0.39.0, Entscheidung 116): Ukrainisch, Arabisch, Türkisch, Russisch, Polnisch, Rumänisch, Persisch (`Locales::SUPPORTED`, je `messages`/`validators`/`security`), Arabisch/Persisch mit `dir="rtl"` (`Locales::RTL`, `locale_dir()`), Sprachmenü statt Knopfreihe, Nutzertexte per `<bdi>`/`unicode-bidi: plaintext` isoliert, Honeypot logisch positioniert; `TranslationsTest` prüft Pluralformen je Sprache
  - [x] 40.5.4 Verwaltung in Reitern (0.40.0, Entscheidung 117): `organization_show` mit `{tab}` (overview/members/mailbox/projects), Reiterleiste `organization/_tabs.html.twig` auch auf Einstellungen und öffentlicher Seite, Überblick `_overview.html.twig`, Weiterleitungen und Links auf den passenden Reiter; öffentliche Seite als Bausteine mit Schalter (`.public-block`, Optionen per `:has()` ausgeblendet) und Vorschau (iframe)
  - [x] 40.5.5 „…“-Menü statt Symbolreihen (0.41.0, Entscheidung 118): `_partials/more_menu.html.twig` mit `menu-panel`/`menu-item`/`menu-item-danger`, `shelf_button` mit `menu: true`; umgebaut: E-Mail, Sitzung, Handbuch, Projekt, Kontakt, Verteiler, Datei, Ordner, Forenthema/-bereich
  - [x] 40.5.6 Menü nach Nutzung und Rundgang (0.42.0, Entscheidung 119): `NavUsage` (Bereiche ohne Inhalt unter „Weitere Bereiche“, `#nav-more`), Profil → Menü (`ProfileNavigationController`, `User::$navLayout`), Rundgang `TourController` mit Karte auf „Heute“ (`User::$tourDoneAt`)
  - [x] 40.5.7 Wahl-Extras (0.43.0, Entscheidung 120): Stichwahl (`poll_runoff`), Losentscheid (`poll_lot`), Protokoll (`poll_protocol`), Funktion für Gewählte (`poll_positions`)
  - [x] 40.5.8 Kenntnisnahme bestätigen (0.44.0, Entscheidung 121): `Acknowledgeable` (Forenthema, internes Thema im Forum der öffentlichen Seite), `Acknowledgement`, `Acknowledgement\Acknowledgements`, Routen `forum_topic_acknowledge`/`community_acknowledge`, Kasten `_partials/acknowledge_box.html.twig`, Karte auf „Heute“, Benachrichtigung `NotificationType::Acknowledge`
  - [x] 40.5.9 Anfragen ohne Antwort und Abwesenheit (0.45.0, Entscheidung 122): `Mail\WaitingRequests` (Karte auf „Heute“, einmalige Benachrichtigung `NotificationType::Waiting` in `app:notify`), `User::$awayUntil` + `Membership::$deputy`, `Service\Absences` für alle Zuweisungen von E-Mails, Profil → Abwesenheit (`profile_away`)
  - [x] 40.5.10 Archiv der Organisation (0.46.0, Entscheidung 123): `Organization\OrganizationArchive` (ZIP mit Mitgliedern/Beschlüssen als CSV, Sitzungen und Abstimmungsprotokollen als HTML, Handbuch als Markdown, Dateien, Kontakte als vCard, `index.html`), Route `organization_archive`, Karte im Überblick
  - [x] 40.5.11 Abstimmungsarten „Wer macht mit?“ und „Punkte verteilen“ (0.47.0, Entscheidung 124): `PollKind::Signup` (Höchstzahl `PollOption::$capacity` aus „[n]“, immer offen, Ergebnis für alle sichtbar, Austragen ohne Kreuz), `PollKind::Points` (Budget `Poll::$points`, Punkte je Möglichkeit als Antwortwert)
  - [x] 40.5.12 Zwei-Faktor-Pflicht je Organisation (0.48.0, Entscheidung 125): `Organization::$twoFactorPolicy` (`TwoFactorPolicy` off/admins/all), `TwoFactorListener` leitet Organisationsseiten zur Einrichtung, Ausschalten gesperrt, Hinweis in der Mitgliederliste, Schutz vor Selbstaussperrung
  - [x] 40.5.13 Sprache je Forumprofil (0.49.0, Entscheidung 126): `CommunityMember::$locale` aus der zuletzt im Forum genutzten Sprache (`CommunityContext::viewer()`), Push (`CommunityNotifier`), Mails (`CommunityMailer`, `CommunityMessages`) in dieser Sprache; Fußzeile und Antwort-Hinweis der Mails übersetzt
  - [x] 40.5.15 Passkeys (0.51.0, Entscheidung 128): `web-auth/webauthn-lib` (MIT), `Passkey`-Entity, `Security\Passkeys` (Optionen/Prüfung, Challenge in der Sitzung), `PasskeyAuthenticator` + `PasskeyToken` (kein TOTP), `passkey_controller.js`, Profil → Sicherheit, Knopf auf Anmeldeseite und Forum-Anmeldung
  - [x] 40.5.14 Suche in PDFs (0.50.0, Entscheidung 127): `prinsfrank/pdfparser` (MIT), Text von PDFs und Textdateien in `StoredFile`/`Attachment` (`SearchableTextTrait`), gelesen im Hintergrund von `app:files:index` (alle 5 Min., `FileTextIndexer`, `TextExtractor`), globale Suche mit Textstelle, E-Mail-Suche über Anhang-Text
- [x] 40.6 Rückmeldung Staging (0.51.1): ausgeblendete Beiträge im öffentlichen Forum deutlicher (`_post.html.twig`, `_replies.html.twig`), angedockter Editor mit Abstand vor den Knöpfen (`.community-composer-write` als Flex-Spalte statt `height: 100%` + `margin-bottom`)

**Bewusst nicht geplant:** eigener Chat/Video (Videolink bei Termin/Sitzung genügt), gemeinsames Bearbeiten von Office-Dokumenten, Newsletter mit Öffnungs-Tracking, vollwertiges CRM, automatische Übersetzung von Eltern-Mails (Datenschutz).

---

## Phase 41 – Gesamtprüfung vom 21.12.2026 (Branch `claude/project-thread-ls14f7`)
Ziel: Usability, Nachvollziehbarkeit und Funktion der ganzen Anwendung prüfen (Grundlage: `docs/`, Neuigkeiten aller Versionen, Vergleich mit Loomio und Discourse) und gefundene Mängel beheben. Bericht: https://claude.ai/artifact/C4ueoxc8LbgpzpX8aXNFqG

- [x] 41.1 Prüfung: Crawler über alle erreichbaren Seiten (Admin ~650, Mitglied, Gast, ohne Anmeldung; Desktop, Handy, Dunkelmodus) – keine Server-Fehler; Überlauf- und Quetsch-Suche am Handy
- [x] 41.2 Fehler behoben: Farbnamen der Forumsbereiche (Schlüssel statt Text), Sternchen an jeder Auswahlmöglichkeit (`form/theme.html.twig`), Mitgliederzahl ohne Gäste, doppelte Version 0.30.1, Überlauf `.tabs-scroll` (sr-only-Texte, `position: relative`), Rundgang-Karte und Forum-Kopf am Handy, `.kbd` ohne Umbruch
- [x] 41.3 Abstimmungen: Bearbeiten laufender Abstimmungen (`poll_edit`, `PollEditType`: Titel, Beschreibung, Frist in der Zukunft), „…“-Menü, fehlende Stimmen oben in der Übersicht und als Schild in der Liste, Einleitung mit allen Arten
- [x] 41.4 Aufgaben: Rückgängig nach Statuswechsel (Flash `undo_post` mit POST-Formular), neue Aufgabe aus der Liste kehrt dorthin zurück (`back`), „aus einer E-Mail“/„aus dem Forum“ statt „mit Verweis“
- [x] 41.5 Verwaltung: „…“-Menü statt Stift/Mülleimer (Entscheidung 118), `Organization::getMembershipCounts()` + `_member_count.html.twig`, Übersichtskarten = Reiter, „Zuständigkeiten übertragen“ statt „Übergabe“
- [x] 41.6 Texte: leere Kacheln auf „Heute“ je Bereich, „Voraussichtlich noch nicht beschlussfähig“ + „ohne Stimmrecht“, Filter „Alle Nachrichten“, Einleitung Verwaltung
- [x] 41.7 Neue Konten: Adresse nach der Bestätigung im Anmeldeformular, keine Neuigkeiten von vor der Registrierung (`Changelog::unseenBy()`)
- [x] 41.8 Vorschläge aus dem Bericht (Entscheidung 130): Moderation „Ausblenden“ im „…“-Menü des Beitrags (`community/_post.html.twig`), Rundgang als erster Punkt von „Erste Schritte“ (`#setup-tour`), `nav.forum_short` in der unteren Leiste, Thema als Markdown kopieren (`forum/_topic_markdown.txt.twig` + `copy`-Controller), Pflicht-Begründung bei „Nein“ (`Poll::$reasonForNo`, `PollService::lacksReason()`), Vorlagen (`Poll::$template`, `poll_template`, `?template=` mit `Poll::copyFrom()`), Sammelaktionen mit Rückgängig (`task_bulk`, `organization_members_bulk`, Flash `undo_post`), Tippfehler-Toleranz (`Search\SpellingSuggester`, `?exakt=1`)

## Phase 42 – Hell-Modus mit Ebenen (Branch `claude/project-thread-32a7oy`, 0.53.0, Entscheidung 131)
Ziel: „Weiß auf Weiß“ auflösen – Bereiche sanft durch Grautöne und Markenfarbe absetzen (Vorbilder Gmail, Outlook, Linear, Notion, GitHub).

- [x] 42.1 Ebenen: Arbeitsfläche `canvas` (Navigation, Rand), Liste und Detail als weißes Blatt mit runden Ecken und Schatten (`lg:`), Listenspalte und Kommentarspalte getönt (`pane`, `.list-pane` rückt `slate-50` eine Stufe dunkler), Übersichtsseiten mit `detail_tint` (Heute, Meine Foren)
- [x] 42.2 Navigation: aktiver Punkt `brand-100`/`brand-800`, Hover `slate-200/60`, Suchfeld als weißes Feld; Elternpunkt mit Unterpunkten nur farbige Schrift
- [x] 42.3 Bausteine: Karten mit leichtem Schatten und getönter Kopfzeile `.card-header`, Zweitknöpfe mit Schatten, Leer-Zustände mit Symbol im Kreis, gewählter Listeneintrag mit grünem Balken, Kontrollkästchen in Markenfarbe (`accent-color`), Rundgang- und Neuigkeiten-Karte grün getönt
- [x] 42.4 Initialen-Avatare sanft getönt je Name (`avatar_hue()`, `.avatar-tint`), hell und dunkel
- [x] 42.5 Neutraltöne: `slate-50/100/200` etwas dunkler, `slate-500` 0,53 statt 0,554 (axe: Nebentexte auf getönten Flächen ≥ 4,5:1); Kacheln auf „Heute“ liefen am Handy über (`grid-cols-1`)

## Phase 43 – Interne Themen nach dem Übernehmen des Forums (Branch `claude/project-thread-2hlqej`, 0.53.1, Entscheidung 132)
Anlass: Nach „Ins Forum übernehmen“ war unklar, wie man ein internes Thema eröffnet.

- [x] 43.1 „Verfassen → Forenthema“ führt bei übernommenem Forum zu „Neues Thema“ im Forum (`community_new_topic?intern=1`, eine interne Kategorie ist dann vorausgewählt); bei mehreren Organisationen in der Auswahl als „Internes Thema eröffnen“. Keine neuen Bereiche mehr in übernommenen Organisationen (`forum_board_new`), „Erste Schritte“ zählt das übernommene Forum als eingerichtet
- [x] 43.2 Kategorie-Feld beim neuen Thema nach Lesekreis gruppiert (`group_by` auf `CommunityAccess`), interne Kategorien zuerst; Projektfeld direkt darunter, Projekt per `?projekt=` vorbelegt (Projektseite: „Internes Thema eröffnen“)
- [x] 43.3 Schild „Für Mitglieder der Organisation“ mit Schloss in internen Themen
- [x] 43.4 Internes Forum ohne Bereiche bekommt beim Übernehmen die Kategorie „Intern“; Migration legt sie für schon übernommene Organisationen ohne interne Kategorie an. Kategorienamen beim Übernehmen auf 80 Zeichen (Spaltenlänge) gekürzt
- [x] 43.5 Gruppen nur in der Gruppe (Marie, Entscheidung 133): „Neues Thema“ ohne Gruppenkategorien; mit `?kategorie=<gruppe>` feste Zeile „In der Gruppe …“ statt Auswahl, Knopf „Neues Thema“ auf der Gruppenseite

## Phase 44 – Gesamtprüfung, zweite Runde vom 22.12.2026 (Branch `claude/project-thread-jncl5e`, 0.54.0, Entscheidungen 134–139)
Aufbauend auf Phase 41: diesmal ganze Abläufe (Sitzung von der Planung bis zur Genehmigung, Aufgabe, Umfrage, öffentliche Seite) statt einzelner Seiten. Bericht: https://claude.ai/artifact/AK9CuCxtrrwKTPJwEpNH2M

- [x] 44.1 Fehler: öffentliche Formulare ohne Bestätigung (Turbo verwirft 200 auf POST → `data-turbo="false"`, `TemplateLintTest`), beendete Umfragen als „läuft“ (Twig rief `Survey::open()` auf → `start()`, `TwigAccessTest`), Zustand der Formular-Controller nach 422/Morphing (`assets/after_morph.js`), Sprung zum ersten Fehler (`assets/form_errors.js`), Kontakte nach angezeigtem Namen sortiert, „Erste Schritte“ ohne Organisation
- [x] 44.2 Sitzungen: Tagesordnung sammeln und übernehmen, neue Sitzung nach Vorlage, Absage, Änderung mitteilen, „durchgeführt“ erst ab Beginn, Genehmigung sperrt auch Tagesordnung und Anwesenheit, Protokoll je TOP als Karte, „Alle übrigen anwesend“
- [x] 44.3 Aufgaben und Termine: Kommentare (auch per E-Mail-Antwort), „Angelegt von“/„Erledigt von“, Formular nach Art mit „Weitere Angaben“
- [x] 44.4 Übersicht: Projektseite mit Sitzungen/Beschlüssen/Abstimmungen, „Zuletzt hochgeladen“ und „Zuletzt geändert“, Wochentag bei Terminen, Erklärung je Abstimmungsart, Beschlussfilter ohne Knopf, „Gesendet“ statt „Ausgang“, Kommentarspalte bleibt stehen, Handbuch mit formatiertem Editor
- [x] 44.5 Browser-Tests: neuer Test für abgelehnte Formulare, axe auf weiteren Seiten, drei veraltete Tests (Einladung, Erledigt-Knopf, eingeklapptes Menü) an die Oberfläche angepasst
- [x] 44.6 Offene Vorschläge umgesetzt (Entscheidungen 138–139): vertagte Punkte in die nächste Sitzung mitnehmen (`AgendaItem::$postponed`/`$carriedFrom`), formatierter Editor in E-Mails (nur eigener Text, `assets/mail_text.js`), Hinweis „Anhang vergessen?“ (`attachment-reminder`), Termin per Klick in die Zeitleiste (`calendar-slots`), Trefferausschnitt in der Suche (`Search\Excerpt`), Kontaktliste mit „Neu“ und „…“-Menü
- [x] 44.7 Teaser der E-Mail-Liste ohne Markdown (0.55.1): `Message::snippetOf()` über `Excerpt::plain()`, vorhandene Nachrichten per Migration. `Excerpt::plain()` (auch Suche) kennt jetzt einfache Sternchen/Unterstriche, Trennlinien, Codeblöcke und verlinkte Bilder und lässt „24. Dezember“, „Schüler*innen“ und `max_m` stehen

## Phase 45 – Versandfehler erkennen (Branch `claude/project-thread-n256in`, 0.55.0, Entscheidung 140)
Anlass: Eine Testmail kam nicht an, obwohl Rokoso den Versand scheinbar als erfolgreich meldete.

- [x] 45.1 Ergebnis nach dem Senden als Kurzmeldung (`mail_outbox_result`), bei Fehlern zusätzlich Benachrichtigung (`NotificationType::Undelivered`), Ursache in einfachen Worten (`DeliveryHint`)
- [x] 45.2 Versandstatus an gesendeten E-Mails (`Message::$smtpReply`, `$deliveryProblems`), Filter „Nicht zugestellt“, letzter Versand und Versandfehler am E-Mail-Konto und auf „Heute“
- [x] 45.3 Unzustellbar-Meldungen beim Abruf erkennen und der gesendeten E-Mail zuordnen (`DeliveryReportParser`)
- [x] 45.4 Fehler behoben: Bei manchen Mailservern (z. B. Postfix) wurde statt der Message-ID deren Warteschlangen-Kennung gespeichert, Antworten landeten nicht im selben Gespräch

## Phase 46 – Datenschutztexte auf aktuellem Stand (Branch `claude/project-thread-d6d83q`, 0.55.2, Entscheidung 141)
Anlass: Prüfung, ob die Standard-Datenschutzerklärung noch zu den tatsächlichen Datenflüssen passt.

- [x] 46.1 Muster für `/privacy` in `docs/BETRIEB.md` mit dem Code abgeglichen: ergänzt u. a. Passkeys, Kontakte/Einrichtungen, vertraulicher Kontakt, Wahlmeldungen, geschlossene Gruppen, KI-Agenten, Cookies `locale` und `public_theme`, Entwürfe im Forum; berichtigt u. a. Push-Inhalt, Löschfrist der Kontaktanfragen, Browserkennung im Sicherheitsprotokoll, Drittländer. Verarbeitungsverzeichnis ebenso
- [x] 46.2 Standardtext der öffentlichen Seite je eingeschaltetem Baustein in allen Sprachen
- [ ] 46.3 Neue Fassung unter `/admin/legal` auf rokoso.de und rokoso.stev-halle.de eintragen (Projektinhaber, Stand dort 21.11.2026)
- [x] 46.4 Nie bestätigte Konten 30 Tage nach der Registrierung löschen (`RetentionCleaner`), Einladungen bleiben; Datenschutztexte angepasst (0.55.3, Entscheidung 142)

---

## Ideen-Parkplatz
Neue Ideen, die noch keiner Phase zugeordnet sind:

- Weitere UI-Sprachen (Texte liegen bereits in Übersetzungsdateien)
- Weitere Mitwirkungsmöglichkeiten für Eltern und Pädagog*innen (Vorschläge willkommen)
