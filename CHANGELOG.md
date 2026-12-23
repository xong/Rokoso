# Neuigkeiten in Rokoso

Was sich von Version zu Version ändert – in der App unter Profil → „Neuigkeiten“.
Neue Version: oben einen Abschnitt `## <Version> – <JJJJ-MM-TT>` ergänzen (Nummerierung nach [SemVer](https://semver.org/lang/de/)).
Der oberste Abschnitt ist die aktuelle Version; der Text richtet sich an die Nutzerinnen und Nutzer.

## 0.55.3 – 2026-12-23

### Verbessert

- **Nie bestätigte Konten:** Wer sich registriert, aber die E-Mail-Adresse nicht bestätigt, dessen Konto löscht Rokoso nach 30 Tagen automatisch. Danach ist eine neue Registrierung mit derselben Adresse möglich. Einladungen bleiben unverändert gespeichert, bis sie angenommen oder zurückgezogen werden.

## 0.55.2 – 2026-12-22

### Verbessert

- **Datenschutzhinweis der öffentlichen Seite:** Ohne eigenen Text zeigt Rokoso jetzt einen vollständigen Standardtext in allen neun Sprachen. Er nennt nur die Bausteine, die ihr eingeschaltet habt – etwa Kontaktformular, Umfragen, Forum oder vertraulicher Kontakt –, samt euren Löschfristen, Cookies, Spamschutz und Rechten. Ein eigener Text ersetzt ihn wie bisher.

## 0.55.1 – 2026-12-22

### Verbessert

- **E-Mail-Liste ohne Formatierungszeichen:** Die Textvorschau unter dem Betreff zeigt nur noch lesbaren Text statt Sternchen, Rauten und Link-Adressen – auch bei vorhandenen Nachrichten, im Gesprächsverlauf und in Benachrichtigungen.

## 0.55.0 – 2026-12-22

### Neu

- **E-Mail nicht angekommen?** Nach dem Senden sagt Rokoso, ob der Mailserver die E-Mail angenommen hat. Klappt es nicht, erscheint ein Fehler mit der Ursache in einfachen Worten, die E-Mail liegt wieder unter „Entwürfe“, und du bekommst eine Benachrichtigung – auch wenn du inzwischen auf einer anderen Seite bist.
- **Unzustellbare E-Mails:** Meldet ein Mailserver später, dass eine E-Mail nicht zugestellt werden konnte, steht das direkt an der gesendeten E-Mail, mit Adresse und Grund. Unter „Gesendet“ zeigt der Filter „Nicht zugestellt“ alle betroffenen E-Mails.
- **Versandstatus:** Jede gesendete E-Mail zeigt, wann der Mailserver sie angenommen hat, samt seiner Antwort. Damit findet euer E-Mail-Anbieter sie in seinen Protokollen.

### Verbessert

- **E-Mail-Konto:** Administratoren sehen beim Konto, wann zuletzt gesendet wurde, und auf „Heute“, wenn der Versand über ein Postfach gestört ist.

### Behoben

- **Gespräche:** Antworten auf E-Mails aus Rokoso standen bei manchen E-Mail-Anbietern nicht im selben Gespräch wie die gesendete E-Mail. Das gilt für E-Mails ab dieser Version.

## 0.54.0 – 2026-12-22

### Neu

- **Tagesordnung übernehmen:** In einer Sitzung fügst du mit „Mehrere Punkte auf einmal hinzufügen“ eine ganze Liste ein oder übernimmst die Tagesordnung einer früheren Sitzung. Über „… → Neue Sitzung nach dieser Vorlage“ entsteht die nächste Sitzung einer Reihe mit Ort, Gästen und Tagesordnung.
- **Sitzung absagen:** Mit Grund, wenn du magst. Alle Eingeladenen erfahren davon, die mitgeschickte Kalenderdatei kennzeichnet den Termin als abgesagt. Eine Absage lässt sich zurücknehmen.
- **Verschobene Sitzungen mitteilen:** Ändern sich Termin oder Ort nach der Einladung, weist Rokoso darauf hin und verschickt die neuen Angaben mit „Änderung mitteilen“.
- **Kommentare an Aufgaben und Terminen:** Rückfragen und Zwischenstände stehen direkt an der Aufgabe; Beteiligte werden benachrichtigt und können auch per E-Mail antworten, wenn das für euer Postfach eingerichtet ist. Erledigte Aufgaben zeigen, wer sie wann erledigt hat.
- **Projektseite mit Entscheidungen:** Sitzungen, Beschlüsse und Abstimmungen eines Projekts stehen jetzt dort, wo auch Termine und Aufgaben sind.
- **Vertagte Punkte mitnehmen:** Was in einer Sitzung liegen bleibt, markierst du im Protokoll oder im Menü „…“ des Punkts als vertagt. Die nächste Sitzung bietet diese Punkte zum Übernehmen an, samt Unterlagen und Verweis auf die frühere Sitzung. Nach einer Absage gilt das für die ganze Tagesordnung.
- **Formatierter Editor in E-Mails:** Fett, Listen und Links siehst du beim Schreiben so, wie sie ankommen. Signatur und zitierte Nachricht stehen unverändert darunter; das Zitat lässt sich mit einem Klick entfernen. Wer lieber Markdown schreibt, schaltet um.
- **Anhang vergessen?** Ist im Text von einem Anhang die Rede, aber keine Datei angehängt, fragt Rokoso vor dem Senden nach – bei E-Mails und Direktnachrichten.
- **Termin per Klick anlegen:** In der Wochen- und Tagesansicht genügt ein Klick auf eine freie Stelle, Tag und Uhrzeit sind dann schon eingetragen.
- **Neueste Dateien und Handbuchseiten:** Die Startseiten von Dateien und Handbuch zeigen, was zuletzt dazugekommen ist oder geändert wurde.

### Verbessert

- **Suche mit Fundstelle:** Die Ergebnisse zeigen den Ausschnitt, in dem dein Suchwort steht – in E-Mails und ihren Anhängen, Forenbeiträgen, Terminen, Beschlüssen und Handbuchseiten – und heben es hervor.
- **Kontakte:** „Neu“ ist beschriftet; Verteiler, Import und Export stehen mit Namen im Menü „…“.
- **Protokoll schreiben:** Jeder Tagesordnungspunkt mit Beschreibung, Beschlüssen und Aufgaben in einer Karte, mit formatiertem Text. Anwesenheit: erst die Ausnahmen, dann „Alle übrigen anwesend“.
- **Notizen vor der Sitzung:** Wer das Protokoll schon vorbereitet, schließt damit nicht mehr die Zu- und Absagen. Als durchgeführt gilt eine Sitzung erst ab ihrem Beginn.
- **Genehmigtes Protokoll:** Tagesordnung und Anwesenheit stehen damit ebenfalls fest, bis die Genehmigung aufgehoben wird.
- **Aufgaben und Termine anlegen:** Das Formular zeigt nur noch die Felder, die zur gewählten Art passen; Seltenes steht unter „Weitere Angaben“.
- **Fehler in Formularen:** Fehlt eine Angabe, springt die Seite zum betroffenen Feld, und deine Auswahl bleibt stehen.
- **Wochentage:** Termine, Sitzungen und Einladungen nennen überall den Wochentag.
- **Handbuch:** Seiten schreibst du mit dem formatierten Editor samt Überschriften.
- **Abstimmungen:** Zu jeder Art steht dabei, wofür sie gut ist. Die Beschlusssammlung filtert sofort, ohne Knopf.
- **E-Mails:** Der Ordner „Ausgang“ heißt „Gesendet“. „Als Rundschreiben einzeln versenden“ erscheint nicht mehr bei Antworten.

### Behoben

- **Öffentliche Seite:** Nach dem Absenden von Kontaktformular, Umfrage, Anmeldung oder Verteiler-Abo erschien keine Bestätigung, obwohl alles angekommen war.
- **Umfragen:** Beendete Umfragen wurden als laufend angezeigt.
- **Signatur:** Beim Wechsel des Absenders landete eine neue Signatur manchmal über dem schon geschriebenen Text.
- **Kontakte** ohne Nachnamen standen unter dem falschen Buchstaben.
- **Erste Schritte:** Ohne eigene Organisation führten einige Schritte ins Leere.

## 0.53.1 – 2026-12-21

### Verbessert

- **Interne Themen im Forum:** Nach dem Umzug des internen Forums ins Forum führt „Verfassen → Forenthema“ direkt zu einem neuen Thema – mit der internen Kategorie schon ausgewählt, wenn es nur eine gibt. Im Feld „Kategorie“ stehen die internen Kategorien oben in einer eigenen Gruppe, getrennt von denen, die auch Eltern lesen. Interne Themen zeigen ein Schild mit Schloss, und auf der Projektseite gibt es „Internes Thema eröffnen“.
- **Themen in Gruppen:** Ein Thema in einer geschlossenen Gruppe eröffnest du jetzt in der Gruppe selbst – auf der Gruppenseite oder in ihrer Themenliste mit „Neues Thema“. Im allgemeinen „Neues Thema“ stehen nur noch Kategorien des Forums zur Auswahl, Gruppen nicht mehr.
- **Kategorie „Intern“:** Hatte das interne Forum noch keine Bereiche, gibt es nach dem Umzug die Kategorie „Intern“ für Themen nur unter Mitgliedern.

## 0.53.0 – 2026-12-21

### Verbessert

- **Heller Modus mit mehr Tiefe:** Statt Weiß auf Weiß liegen Liste und Inhalt jetzt als weißes Blatt auf einer hellgrauen Arbeitsfläche, die Listenspalte ist leicht getönt und hebt sich vom Inhalt ab. Der gewählte Menüpunkt und der geöffnete Eintrag sind deutlicher grün markiert.
- **Karten und Übersichten:** Kacheln auf „Heute“ haben eine getönte Kopfzeile und einen leichten Schatten; Rundgang und Neuigkeiten sind grün hinterlegt. Leere Bereiche zeigen ihr Symbol in einem Kreis.
- **Farbige Initialen:** Personen ohne Profilbild bekommen eine eigene, sanfte Farbe – so lassen sich Absender in Listen schneller auseinanderhalten.
- **Lesbarkeit:** Graue Nebentexte sind eine Spur dunkler, Kontrollkästchen und Auswahlknöpfe erscheinen in Moosgrün. Am Handy liefen die Kacheln auf „Heute“ nicht mehr über den Rand.

## 0.52.0 – 2026-12-21

### Neu

- **Abstimmungen korrigieren:** Solange eine Abstimmung läuft, lassen sich Titel, Beschreibung und Frist über „… → Bearbeiten“ ändern – etwa für einen Tippfehler oder eine längere Frist. Antwortmöglichkeiten bleiben fest, damit abgegebene Stimmen gültig bleiben.
- **Fehlende Stimmen auf einen Blick:** Unter „Abstimmungen“ stehen oben die laufenden Abstimmungen, bei denen deine Stimme noch fehlt; in der Liste markiert ein Schild „Deine Stimme fehlt“.
- **Aufgaben rückgängig machen:** Nach dem Abhaken oder Verschieben einer Aufgabe zeigt die Meldung „Rückgängig“. Eine neue Aufgabe aus der Aufgabenliste führt nach dem Speichern zurück in die Liste.
- **Mehrere auf einmal:** Aufgaben lassen sich in der Liste per Kästchen auswählen und gemeinsam auf Offen, In Arbeit oder Erledigt setzen. Admins geben in der Mitgliederliste mehreren Personen das Stimmrecht, entziehen es oder beenden ihre Amtszeit. Beides lässt sich über die Meldung rückgängig machen.
- **Vorlagen für Abstimmungen:** Über „… → Als Vorlage speichern“ steht eine Abstimmung beim Anlegen neuer Abstimmungen zur Auswahl – mit Titel, Art, Antwortmöglichkeiten und Einstellungen.
- **Begründung bei „Nein“:** Bei Entscheidungen lässt sich festlegen, dass Gegenstimmen begründet werden müssen.
- **Forenthema als Markdown kopieren:** Über „…“ im Thema landet die ganze Diskussion mit Namen und Datum in der Zwischenablage – fürs Protokoll oder das Handbuch.
- **Suche verzeiht Tippfehler:** Findet die Suche nichts, sucht sie mit der ähnlichsten Schreibweise („Elternbeirta“ → „Elternbeirat“).

### Verbessert

- **Verwaltung:** Die Liste der Organisationen zeigt Mitglieder, Gäste und ehemalige Mitglieder getrennt („2 Mitglieder · 1 Gast“). Einstellungen, öffentliche Seite, Archiv und Löschen liegen im Menü „…“ statt in einzelnen Symbolen; die Karten der Übersicht führen direkt zu den passenden Reitern. „Übergabe“ heißt jetzt „Zuständigkeiten übertragen“, damit der Unterschied zum „Amtswechsel“ klar ist.
- **Sitzungen:** Die Beschlussfähigkeit heißt vor der Sitzung „Voraussichtlich noch nicht beschlussfähig“, und bei „Noch ohne Antwort“ steht, wer kein Stimmrecht hat.
- **Formulare:** Pflichtfelder mit Auswahlknöpfen tragen das Sternchen an der Frage statt an jeder einzelnen Möglichkeit. Farben für Forumsbereiche werden mit Farbfeld und Namen („Moosgrün“, „Petrol“ …) angeboten.
- **Heute:** Leere Kacheln sagen, was fehlt („Keine laufenden Abstimmungen“ statt nur „Nichts“). Für Neue steht der Rundgang als erster Punkt in „Erste Schritte“ statt in einer eigenen Karte.
- **Öffentliches Forum:** „Ausblenden“ liegt für die Moderation im Menü „…“ des Beitrags; die Moderationszeile erscheint nur noch, wenn etwas zu entscheiden ist.
- **Nach der Registrierung:** Nach dem Bestätigen der E-Mail-Adresse ist sie im Anmeldeformular schon eingetragen.
- **Neue Konten** sehen keine Hinweise mehr auf Neuigkeiten, die vor ihrer Registrierung erschienen sind.
- **Handy:** Die Rundgang-Karte auf „Heute“ und Kopfzeilen im Forum werden nicht mehr zusammengequetscht; das öffentliche Forum ließ sich seitlich verschieben, weil die Reiterleiste überstand. Tastenkürzel wie „Strg K“ brechen nicht mehr um. In der Leiste unten heißt das interne Forum kurz „Forum“.

## 0.51.4 – 2026-12-21

### Behoben

- **Einstellungen einer Organisation:** Der Reiter „Einstellungen“ war schmaler als die anderen Reiter. Dadurch war rechts eine leere Fläche, die Reiterleiste wurde abgeschnitten und das Formular hatte wenig Platz. Er ist jetzt so breit wie die übrigen Reiter.

## 0.51.3 – 2026-12-21

### Behoben

- **Reiter ohne Scrollbalken:** Die Reiter der Verwaltung (Überblick, Mitglieder …) zeigten einen unnötigen senkrechten Scrollbalken. Alle waagerecht verschiebbaren Reiter- und Filterleisten (Verwaltung, Forum, Moderation) nutzen jetzt dieselbe Lösung, ein automatischer Test verhindert, dass es wieder auftritt.

## 0.51.2 – 2026-12-21

### Behoben

- **Antworten im Forum:** Bei wenig Platz (etwa mit „Antwort an …“ über dem Feld) rutschte das Textfeld über die Knöpfe. Es wird jetzt kleiner statt darüber zu hängen.
- **Antwortfenster schließen:** Das X schließt das Fenster jetzt wie „Entwurf verwerfen“ – mit Rückfrage, wenn schon Text da ist. Nur verkleinern geht weiter über den Pfeil oder die Escape-Taste.

## 0.51.1 – 2026-12-20

### Verbessert

- **Ausgeblendete Beiträge im Forum:** Sie tragen jetzt ein orangefarbenes Schild „Ausgeblendet“, links einen farbigen Balken und stehen in einem gestrichelten Rahmen mit „Trotzdem anzeigen“. Die Moderation sieht den Text weiterhin offen, aber blasser und mit dem Hinweis, dass alle anderen ihn nur zugeklappt sehen.
- **Antworten schreiben:** Zwischen Textfeld, Hinweis unter dem Feld und den Knöpfen „Antworten“ und „Vorschau“ ist jetzt deutlich mehr Abstand.

## 0.51.0 – 2026-12-20

### Neu

- **Passkeys:** Unter Profil → Sicherheit legst du einen Passkey an und meldest dich danach mit Fingerabdruck, Gesichtserkennung oder der PIN deines Geräts an – ohne Passwort und ohne Code der Zwei-Faktor-Anmeldung. Der Knopf „Mit Passkey anmelden“ steht auf der Anmeldeseite und auf der Anmeldeseite der Foren.

## 0.50.0 – 2026-12-20

### Neu

- **Suche in PDF-Dateien:** Die Suche findet jetzt auch Wörter im Inhalt von PDFs und Textdateien – im Dateibereich und in E-Mail-Anhängen. Die Trefferliste zeigt die passende Stelle. Neue Dateien sind nach wenigen Minuten durchsuchbar; eingescannte PDFs ohne Textebene bleiben nur über ihren Namen auffindbar.

## 0.49.0 – 2026-12-20

### Verbessert

- **Benachrichtigungen aus dem Forum in deiner Sprache:** E-Mails und Push-Nachrichten aus dem Forum kommen in der Sprache, in der du das Forum zuletzt gelesen hast – etwa auf Ukrainisch oder Arabisch.

## 0.48.0 – 2026-12-20

### Neu

- **Zwei-Faktor-Pflicht:** Administratoren können in den Einstellungen der Organisation die Zwei-Faktor-Anmeldung für Administratoren oder für alle Mitglieder verlangen. Wer sie noch nicht hat, wird zur Einrichtung geleitet; die Mitgliederliste zeigt, wer noch fehlt.

## 0.47.0 – 2026-12-20

### Neu

- **Wer macht mit?** Eine neue Abstimmungsart sammelt Freiwillige für Aufgaben und Schichten – auf Wunsch mit Höchstzahl je Aufgabe („Kuchen backen [3]“). Alle sehen, wer wobei dabei ist.
- **Punkte verteilen:** Jede Person verteilt eine feste Zahl Punkte auf die Möglichkeiten. Gut, um Prioritäten im Gremium zu finden.

## 0.46.0 – 2026-12-20

### Neu

- **Archiv der Organisation:** Administratoren laden im Überblick der Verwaltung ein ZIP herunter – mit Mitglieder- und Beschlussliste als Tabellen, Sitzungen und Abstimmungen mit Protokoll, Handbuch, allen Dateien und den Kontakten. Praktisch für Amtsübergabe und Jahresbericht.

## 0.45.0 – 2026-12-20

### Neu

- **Anfragen ohne Antwort:** Bleibt eine Anfrage über das Kontaktformular oder eine zugeordnete E-Mail drei Tage unbeantwortet, steht sie auf „Heute“ und die Verantwortlichen – ohne Verantwortliche die Administratoren – bekommen einmal eine Benachrichtigung.
- **Abwesenheit mit Vertretung:** Unter Profil → Abwesenheit trägst du ein, bis wann du nicht da bist, und wer dich vertritt. Neue Zuweisungen gehen solange an die Vertretung, und die anderen sehen, dass du abwesend bist.

## 0.44.0 – 2026-12-20

### Neu

- **Zur Kenntnis nehmen:** Bei wichtigen Mitteilungen im Forum bittest du alle Mitglieder um eine Bestätigung. Sie sehen das Thema auf „Heute“ und tippen auf „Gelesen und zur Kenntnis genommen“; du siehst, wer bestätigt hat und wer noch fehlt, und kannst die Fehlenden erinnern. Das geht im internen Forum und in internen Kategorien des Forums der öffentlichen Seite.

## 0.43.0 – 2026-12-20

### Neu

- **Stichwahl und Losentscheid:** Endet eine Wahl mit Stimmengleichheit um den letzten Platz, startet ihr mit einem Klick eine Stichwahl unter den Stimmengleichen – oder lasst, wenn eure Satzung es vorsieht, das Los entscheiden. Das Ergebnis der Stichwahl bzw. des Loses vervollständigt die ursprüngliche Wahl.
- **Wahlprotokoll:** Jede beendete Abstimmung und Wahl hat ein Protokoll zum Drucken oder als PDF – mit Stimmberechtigten, Anwesenden in der Sitzung, abgegebenen Stimmen, Enthaltungen, Ergebnis und Unterschriftszeilen.
- **Funktion für Gewählte:** Nach einer Wahl tragen Administratoren das Ergebnis direkt als Funktion in die Mitgliedschaft ein, etwa „Vorsitzende“ oder „Delegierter Landeselternrat“.

## 0.42.0 – 2026-12-20

### Neu

- **Menü nach Nutzung:** Bereiche, in denen eure Organisation noch nichts angelegt hat – etwa Beschlüsse, Umfragen oder das Handbuch –, stehen jetzt ganz unten unter „Weitere Bereiche“. Sobald dort jemand etwas anlegt, rücken sie von selbst ins Menü. Unter **Profil → Menü** legst du für dich fest, was immer sichtbar ist und was unter „Weitere Bereiche“ bleibt.
- **Rundgang für Neue:** Auf „Heute“ lädt ein Rundgang in vier kurzen Schritten ein: deine Organisationen, was in welchem Bereich steckt, wie du auf dem Laufenden bleibst und wie du loslegst. Mit „Nicht nötig“ verschwindet er.

## 0.41.0 – 2026-12-20

### Verbessert

- **Weniger Symbole, mehr Klartext:** Detailansichten (E-Mail, Sitzung, Handbuch, Projekt, Kontakt, Verteiler, Datei, Ordner, Forenthema und -bereich) zeigen oben höchstens zwei Hauptaktionen mit Beschriftung, z. B. „Antworten“ und „Erledigt“. Alles Weitere steht im Menü „…“ – mit Text statt nur mit Symbol, Löschen und Sperren rot und unten abgesetzt. Am Handy bleiben die beiden Hauptaktionen als Symbol mit Beschriftung für Bildschirmleser.

## 0.40.0 – 2026-12-20

### Verbessert

- **Verwaltung in Reitern:** Die Seite einer Organisation ist jetzt aufgeteilt in Überblick, Mitglieder, Postfach, Projekte, Öffentliche Seite und Einstellungen. Der Überblick zeigt das Wichtigste – wartende Beitrittsanfragen, Abrufprobleme, die Adresse der öffentlichen Seite – und bringt euch mit einem Klick zum Einladen.
- **Öffentliche Seite in Bausteinen:** Jeder Baustein (Infoseite, Kontaktformular, Umfragen, Veranstaltungen, Verteiler, Vertraulicher Kontakt, Wahlmeldung, Forum) ist eine eigene Karte mit Schalter; seine Einstellungen erscheinen erst, wenn er an ist. Eine Vorschau zeigt die Seite direkt in der Verwaltung.

## 0.39.0 – 2026-12-20

### Neu

- **Neun Sprachen für Eltern:** Öffentliche Seite, Forum, Formulare und Anmeldung gibt es jetzt außer auf Deutsch und Englisch auch auf Ukrainisch, Arabisch, Türkisch, Russisch, Polnisch, Rumänisch und Persisch. Arabisch und Persisch werden von rechts nach links angezeigt. Die Sprache wählt man unten auf der Seite im Sprachmenü, sonst gilt die Sprache des Browsers. Eure eigenen Texte und Beiträge werden nicht übersetzt; was an euch geht, bleibt Deutsch.

## 0.38.0 – 2026-12-20

### Neu

- **Antworten per E-Mail:** Auf Benachrichtigungen zu Kommentaren, Forenbeiträgen und Direktnachrichten antwortet ihr einfach per E-Mail – die Antwort erscheint an der richtigen Stelle in Rokoso, ohne Zitat und Signatur. Administratoren schalten das beim E-Mail-Konto ein.
- **Plus-Adressen prüfen:** Ein Test beim E-Mail-Konto schickt eine Testmail an eine Plus-Adresse (z. B. info+test@…) und erkennt beim Abruf, ob euer Mailanbieter sie zustellt. Der Link in der Testmail bestätigt den Empfang auch von Hand.

## 0.37.0 – 2026-12-20

### Verbessert

- **Übernommenes Forum mit allem, was dazugehört:** Interne Themen im Forum (Kategorien nur für Mitglieder) haben wieder Abstimmungen, „Aufgabe erstellen“ und ein Projekt. Beim Übernehmen des internen Forums ziehen Abstimmungen, Aufgaben, Projekte, beobachtete Themen und „Gemerkt“ mit um – auch für Organisationen, die schon übernommen haben. Projekte zeigen ihre Forenthemen wieder.

## 0.36.0 – 2026-12-19

### Neu

- **Wahlen:** Neue Abstimmungsart mit Kandidierenden, Zahl der zu besetzenden Plätze und Enthaltung, standardmäßig geheim. Das Ergebnis zeigt, wer gewählt ist, und weist auf einen Gleichstand um den letzten Platz hin. In Sitzungen startet ihr eine Wahl direkt am Tagesordnungspunkt.
- **Rangfolge:** Alle bringen die Möglichkeiten in eine Reihenfolge, gezählt wird nach Punkten – gut für Prioritätenlisten.
- **Gemeinsame Stellungnahmen:** Im Handbuch gibt es Stellungnahmen. Alle kommentieren einzelne Absätze, danach geht der Text als Umlaufbeschluss in die Abstimmung. Während der Abstimmung ist er gesperrt, der Beschluss enthält genau den abgestimmten Text.
- **Ein Forum statt zwei:** Administratoren können das interne Forum ins Forum der öffentlichen Seite übernehmen. Die Bereiche werden Kategorien, die nur Mitglieder der Organisation lesen; Themen, Beiträge, Anhänge und alte Links bleiben erhalten.
- **Elternseiten auf Englisch:** Öffentliche Seite, Forum, Formulare und Anmeldung gibt es jetzt auch auf Englisch – unten auf der Seite umschaltbar, sonst nach Sprache des Browsers. Eure eigenen Texte werden nicht übersetzt.

## 0.35.0 – 2026-12-19

### Neu

- **Amtswechsel Schritt für Schritt:** Bei den Mitgliedern führt „Amtswechsel“ durch alles, was nach den Wahlen ansteht – vom Meldeformular über Einladungen und Amtszeiten bis zur konstituierenden Sitzung – und hakt Erledigtes ab.
- **Viele auf einmal einladen:** Adressliste einfügen, alle Vertretungen der Einrichtungen oder einen Verteiler wählen – Rokoso legt die Einladungen an und bereitet eine Rundmail mit dem Beitrittslink vor.
- **Beitrittslink:** Ein Link für alle. Wer eingeladen ist, tritt direkt bei; alle anderen fragen an und die Verwaltung nimmt sie mit einem Klick auf.
- **Wahlergebnis melden:** Neuer Baustein der öffentlichen Seite. Kitas und Schulen melden ihre gewählte Vertretung und Stellvertretung selbst; ihr übernehmt die Meldung unter Kontakte → Einrichtungen in die Kontakte.
- **Ohne Wahlmeldung:** Die Einrichtungen zeigen, wer im laufenden Schuljahr noch nicht gemeldet hat, und bieten ein fertiges Erinnerungs-Rundschreiben mit Link zum Formular.
- **Vorlagen für neue Organisationen:** Stadtelternvertretung, Elternvertretung einer Kita oder Schule oder Arbeitsgruppe – mit passenden Bereichen und ersten Ordnern.

## 0.34.0 – 2026-12-19

### Neu

- **Zu- und Absagen für Sitzungen:** Auf der Sitzungsseite sagt ihr unter „Teilnahme“ zu oder ab, antwortet mit „Vielleicht“ oder meldet eure Stellvertretung mit Namen. Alle sehen, ob die Sitzung voraussichtlich beschlussfähig ist; die Sitzungsleitung sieht, wer noch nicht geantwortet hat. Die Anwesenheitsliste ist am Sitzungstag aus den Antworten vorbefüllt.
- **Sitzungsmappe:** Einladung, Tagesordnung und alle Unterlagen in einer ZIP-Datei, nach Tagesordnungspunkten geordnet.
- **Sitzungsmodus:** Große Ansicht für Beamer oder geteilten Bildschirm – ein Tagesordnungspunkt nach dem anderen, laufende Abstimmungen mit Ergebnis.
- **Erinnerung an Abstimmungen:** 24 Stunden vor der Frist bekommen alle, die noch nicht abgestimmt haben, eine Erinnerung. Wer die Abstimmung verwaltet, kann zusätzlich selbst erinnern.
- **Begründung zur Stimme:** Bei offenen Abstimmungen lässt sich die eigene Stimme kurz begründen; die Begründungen stehen beim Ergebnis.
- **Umsetzung von Beschlüssen:** Angenommene Beschlüsse bekommen einen Stand (offen, in Umsetzung, umgesetzt, verworfen), eine Notiz, eine Wiedervorlage und verknüpfte Aufgaben. Fällige Wiedervorlagen stehen in der wöchentlichen Übersicht, öffentliche Beschlüsse zeigen den Stand auch auf der öffentlichen Seite.

## 0.33.0 – 2026-12-19

### Neu

- **Wöchentliche Übersicht:** Unter Profil → Benachrichtigungen gibt es „Wöchentlich“: montags früh eine E-Mail mit allem Ungelesenen und dem, was in der Woche ansteht – Termine, Sitzungen, eigene Aufgaben mit Frist und Abstimmungen, bei denen die eigene Stimme fehlt.
- **Nächste Sitzung auf einen Blick:** Über der Sitzungsliste steht die nächste Sitzung mit Datum, Ort und Zahl der Tagesordnungspunkte.
- **Posteingang mit Überblick:** Oben im Eingang steht, wie viele E-Mails offen, ungelesen und noch ohne Verantwortliche sind – ein Klick filtert danach.

### Verbessert

- **Datum bei kommenden Terminen:** Listen zeigen bei Terminen und Fristen in der Zukunft jetzt immer den Tag („Morgen 19:30“, „Do 18:00“, „29.12. 19:00“) statt nur der Uhrzeit.
- **E-Mail auf dem Smartphone:** Der Betreff hat eine eigene Zeile und wird nicht mehr abgeschnitten; auf großen Bildschirmen sind „Antworten“ und „Erledigt“ beschriftet.
- **Heute:** Leere Kacheln rutschen nach hinten, damit oben steht, was zu tun ist.
- **Aufgaben filtern** wirkt sofort, ohne Knopf.
- **Wochenansicht:** Kurze Termine zeigen Uhrzeit und Titel in einer Zeile.
- **Öffentliches Forum auf dem Smartphone:** Die Seitennavigation ist in einem Menü „Seiten“ zusammengefasst, die Reiter des Forums zeigen, dass sie seitlich weitergehen.
- **Direktnachrichten** zeigen keine Projekt- und Verantwortlichen-Auswahl mehr, die dort nicht passt.
- **Internes Forum** heißt im Menü so, damit es nicht mit den öffentlichen Foren verwechselt wird.
- Einzelne Knöpfe zeigten ihren Text doppelt übersetzt bzw. als Schlüssel – behoben.

## 0.32.0 – 2026-12-19

### Neu

- **Formatierter Editor im Forum:** Beiträge im Forum, im öffentlichen Forum und private Nachrichten schreibt ihr jetzt so, wie sie später aussehen – fett, kursiv, Listen, Zitate und Links über die Leiste, Strg+B/Strg+I oder Markdown-Kürzel wie `**`. Erwähnungen mit @, Zitieren, Bilder per Einfügen oder Ziehen und Entwürfe funktionieren wie bisher. Wer lieber Markdown tippt, schaltet am Feld auf „Markdown“ um.

## 0.31.0 – 2026-12-18

### Neu

- **Private Nachrichten im Forum:** Über „Nachricht schreiben“ im Profil eines Mitglieds oder das Sprechblasen-Symbol oben im Forum schreibt ihr euch direkt – zu zweit oder in kleiner Runde. Lesen können nur die Beteiligten, auch die Moderation nicht. Neue Gespräche beginnen können Mitglieder, deren erste Beiträge freigegeben sind; neue Mitglieder schreiben bis dahin der Moderation oder Mitgliedern ihrer geschlossenen Gruppen. Push und E-Mail sagen nur, wer geschrieben hat.
- **Melden und abschalten:** Eine unangenehme Nachricht könnt ihr der Moderation melden – sie sieht dann nur diese eine Nachricht. In den Forum-Einstellungen lässt sich der Empfang privater Nachrichten abschalten, und jedes Gespräch kann man verlassen.

## 0.30.1 – 2026-12-18

### Verbessert

- **Gesperrte Absender:** Die Liste in der Verwaltung der Organisation ist jetzt aufklappbar und zeigt im Titel, wie viele Absender gesperrt sind. Die Adressen stehen platzsparend nebeneinander; nach dem Sperren oder Entsperren bleibt die Liste offen.

### Geändert

- **Vom Forum zurück in die App:** Mitglieder einer Organisation sehen im Forum oben den Knopf „Zur App“. Bei mehreren Organisationen stehen sie zusätzlich einzeln im Kontomenü des Forums und führen direkt zu ihrem „Heute“.

## 0.30.0 – 2026-12-18

### Neu

- **Mit welcher Adresse bin ich angemeldet?** Die E-Mail-Adresse steht jetzt im Profil unter „Name und Bild“, in den Einstellungen des Forums und im Kontomenü des Forums – nur für dich sichtbar, mit Link zum Ändern.
- **Profilbild im Forum:** In den Einstellungen des Forums kannst du ein eigenes Bild hochladen oder dein Bild von Gravatar übernehmen. Gravatar wird nur gefragt, wenn du auf den Knopf drückst; das Bild wird danach in Rokoso gespeichert.

## 0.29.1 – 2026-12-18

### Behoben

- **Einstellungen der öffentlichen Seite:** Ließ sich eine Angabe weiter oben nicht speichern (z. B. Kontaktformular ohne Postfach oder Verteiler ohne öffentlichen Verteiler), blieb die Ansicht unten beim „Speichern“ stehen und es sah aus, als hätte sich nichts getan – auch beim Design. Jetzt steht direkt über dem Knopf, was fehlt, mit Link zum Feld.

## 0.29.0 – 2026-12-18

### Neu

- **Startseite nach der Anmeldung:** Wer in einem öffentlichen Forum mitmacht, wählt im Profil, wo es nach der Anmeldung und beim Öffnen der App losgeht – „Heute“, „Meine Foren“ oder ein bestimmtes Forum.
- **Vom Forum zur eigenen Organisation:** Wer nur im Forum ist, findet unter „Meine Foren“ und im Kontomenü des Forums „Eigene Organisation anlegen“. Danach gibt es die ganze App, die Foren bleiben im Menü.
- **Hinweis für Eltern auf der Anmeldeseite:** Wer nur ins Forum der Schule oder Kita will, sieht dort, wie die Anmeldung klappt.

## 0.28.1 – 2026-12-18

### Neu

- **Forum auf der Startseite:** Ist das Forum eingeschaltet, steht es auf der Startseite der öffentlichen Seite ganz oben – mit den neuesten Themen, die alle lesen dürfen, und Knöpfen zum Forum und zur Registrierung.
- **Passwort fürs Forum:** Wer sich per E-Mail-Link registriert hat, kann im Forum unter „Einstellungen“ ein Passwort festlegen und sich damit auch ohne Link anmelden – im Forum und in der App.

### Behoben

- **Registrierung und Anmeldelink im Forum:** Nach dem Absenden erschien keine Bestätigung, obwohl die E-Mail verschickt wurde. Jetzt öffnet sich eine Seite mit dem Hinweis, im Postfach nachzusehen.

## 0.28.0 – 2026-12-18

### Neu

- **Geschlossene Gruppen im Forum:** Eltern einer Klasse, eines Jahrgangs oder eines Projekts schreiben in einer eigenen Gruppe, die nur ihre Mitglieder lesen – ohne WhatsApp. Eingeladen wird per Link (gültig bis zu 90 Tage, auf Wunsch begrenzt nutzbar und mit Bestätigung); wer noch kein Profil hat, registriert sich dabei. Die Leitung der Gruppe nimmt Anfragen an und moderiert. Die Moderation des Forums liest nicht mit, sie sieht nur gemeldete Beiträge. Archivierte Gruppen sind nur noch lesbar und werden nach zwölf Monaten gelöscht.
- **Direkt ins Forum:** Wer nur im Forum mitmacht und zu keiner Organisation gehört, landet nach der Anmeldung direkt im eigenen Forum. Bei mehreren Foren zeigt „Meine Foren“ alle mit neuen und ungelesenen Themen.
- **Überblick bei mehreren Organisationen:** Auf „Heute“ kannst du oben eine Organisation wählen; das Gerät merkt sich die Auswahl. Eure öffentlichen Foren erscheinen als Kachel auf „Heute“ und in der Seitenleiste unter „Öffentliche Foren“. Im Forum wechselst du über dein Kontomenü in ein anderes Forum.
- **Forum als App:** In den Einstellungen des Forums zeigt Rokoso, wie es sich wie eine App aufs Handy legen lässt. Antworten, Erwähnungen und neue Beiträge im Forum kommen als Push-Benachrichtigung (unter Profil → Benachrichtigungen „Öffentliches Forum“). Bei Gruppen steht darin nur der Name der Gruppe und wer geschrieben hat.

### Geändert

- **Anmeldung im Forum:** Neue Mitglieder bestätigen, dass sie mindestens 16 Jahre alt sind.

## 0.27.0 – 2026-12-11

### Neu

- **Forum auf der öffentlichen Seite:** Organisationen können auf ihrer öffentlichen Seite ein Forum öffnen (Verwaltung → Öffentliche Seite → Forum). Eltern melden sich nur mit ihrer E-Mail-Adresse an und bekommen einen Anmeldelink, Mitglieder nutzen ihr Rokoso-Konto. Pro Kategorie legt ihr fest, ob alle mitlesen dürfen oder nur angemeldete Forenmitglieder. Es gibt Themen mit Antworten, „Gefällt mir“, @-Erwähnungen, Lesezeichen, als Lösung markierte Antworten, angeheftete Themen, Suche, Profilseiten und Benachrichtigungen – per E-Mail nur, wenn man sie einschaltet. Die ersten Beiträge neuer Mitglieder prüft die Moderation, bevor sie erscheinen; gemeldete Beiträge landen ebenfalls dort.
- **Lesen wie in einem Gespräch:** Themen laden beim Scrollen weiter – nach unten und nach oben –, statt in Seiten zu blättern. Rechts zeigt eine Zeitleiste, wo du im Thema stehst (am Handy unten eine Anzeige „12 / 128“); du kannst sie ziehen, um zu springen. Die Adresse im Browser zeigt immer den Beitrag, den du gerade liest, und lässt sich so weitergeben. Ein Thema öffnet beim ersten ungelesenen Beitrag.
- **Antworten, ohne die Stelle zu verlieren:** „Antworten“ öffnet den Editor unten am Bildschirmrand, mit dem Hinweis, wem du antwortest. Du kannst ihn verkleinern, vergrößern, eine Vorschau ansehen und markierten Text zitieren. Der Entwurf bleibt erhalten, auch nach dem Neuladen. Nach dem Senden springt das Forum zu deiner Antwort.
- **Schneller im Forum:** „Gefällt mir“, Lesezeichen und Moderation wirken sofort, ohne dass die Seite neu lädt. Tastenkürzel: `j`/`k` nächster/vorheriger Beitrag, `r` antworten, `q` zitieren, `l` gefällt mir, `b` Lesezeichen, Strg+Enter senden, `/` Suche, `g` + Buchstabe zu einer Liste (z. B. `g u` Ungelesen). `?` zeigt alle Kürzel.
- **Live mitlesen:** Kommen neue Antworten, während du ein Thema liest, erscheint unten „1 neue Antwort“ – ein Klick bringt dich hin. Der Seitentitel zeigt die Zahl, auch wenn der Tab im Hintergrund ist.
- **Gespräche nachverfolgen:** Unter einem Beitrag klappt „2 Antworten“ die Antworten darauf auf. Ein Klick auf die Zahl bei „Gefällt mir“ zeigt, wem der Beitrag gefällt. Eigene Beiträge bearbeitest du direkt im Editor unten, ohne die Seite zu verlassen.
- **Überblick in den Listen:** Die Themenliste zeigt, wer sich an einem Thema beteiligt hat. Die Glocke öffnet die neuesten Benachrichtigungen als Menü, mit „Alle als gelesen markieren“.
- **Bessere Forensuche:** Die Suchwörter sind in den Treffern markiert, und der Auszug zeigt die Stelle, an der sie vorkommen. Du kannst nach Kategorie und Zeitraum filtern oder nur Thementitel und erste Beiträge durchsuchen.
- **Hell, dunkel oder wie das Gerät:** Das Farbschema stellst du jetzt mit einem Klick unten in der Seitenleiste um (bisher nur im Profil). Auf der öffentlichen Seite und im Forum können auch Besucher:innen ohne Konto zwischen hell, dunkel und der Einstellung ihres Geräts wählen; der Browser merkt sich die Wahl.

## 0.26.0 – 2026-11-22

### Neu

- **Tägliche Übersicht neuer E-Mails:** Unter Profil → Benachrichtigungen kannst du jetzt „Täglich eine Übersicht der neuen E-Mails“ anhaken. Dann bekommst du morgens eine E-Mail mit allem, was seit gestern in den Postfächern deiner Organisationen angekommen ist: Datum und Uhrzeit, Absender, Betreff und die ersten 100 Zeichen, jeweils mit Link zur E-Mail in Rokoso. Wer Benachrichtigungen täglich bekommt, erhält beides in einer E-Mail.

## 0.25.0 – 2026-11-21

### Geändert

- **Sitzungseinladungen aus dem eigenen Postfach:** Auch die Mitglieder bekommen die Einladung zu einer Sitzung jetzt aus dem E-Mail-Postfach der Organisation – in deinem Namen, mit deiner Signatur, jede Person einzeln und mit Link zur Sitzung in Rokoso. Die Einladung liegt danach unter „Gesendet“, Antworten landen in eurem Eingang. Rokoso selbst verschickt keine Sitzungseinladungen mehr: Ist kein Postfach eingerichtet, sehen Mitglieder die Einladung nur unter ihren Benachrichtigungen, und die Kalenderdatei kannst du selbst weitergeben.

### Behoben

- **E-Mails mehrfach auswählen:** „Erledigt“ und die anderen Sammelaktionen funktionieren wieder, wenn mehrere E-Mails markiert sind.
- **Filter und Seite bleiben:** Wer eine E-Mail aus einer gefilterten Liste (z. B. nach Projekt) oder von einer späteren Seite erledigt, kommt wieder zu genau dieser Liste zurück – auch nach Wiedervorlage, Projekt, Verantwortlichen und Kommentaren.

## 0.24.0 – 2026-11-19

### Geändert

- **Einladungen persönlich verschicken:** Rokoso schickt keine Einladungs-E-Mails mehr an Personen, die noch kein Konto haben. Nach „Einladung anlegen“ wählst du, wie der Link ankommt: als vorbereitete E-Mail aus dem Postfach eurer Organisation (Text vorher anpassbar) oder als kopierter Text bzw. Link für Messenger und private E-Mail. Unter „Offene Einladungen“ geht das jederzeit wieder über „Verschicken“. Wer schon ein Konto hat, sieht die Einladung weiterhin unter den Benachrichtigungen.
- **Gäste aus dem eigenen Postfach einladen:** Einladungen an Gäste ohne Konto – bei Sitzungen und Terminen – gehen jetzt aus dem E-Mail-Postfach der Organisation raus, jede Adresse einzeln, mit Kalenderdatei. Sie liegen danach unter „Gesendet“, und Antworten landen direkt in eurem Eingang. Ohne Postfach kannst du die Kalenderdatei herunterladen und selbst weitergeben.

## 0.23.0 – 2026-11-19

### Neu

- **Anmeldeseite erklärt Rokoso:** Neben dem Anmeldeformular steht jetzt, wofür Rokoso gedacht ist, darunter was es kann, wie man dazukommt und wie es mit dem Datenschutz aussieht. Die Betreiber einer Installation können oben einen eigenen Begrüßungstext ergänzen, etwa für wen die Installation ist und wie man Zugang bekommt (Plattform → „Begrüßung und Rechtliches“).

## 0.22.0 – 2026-11-18

### Neu

- **Datenschutzerklärung und Impressum:** Die Betreiber einer Rokoso-Installation hinterlegen beides unter Plattform → „Datenschutz und Impressum“. Die Texte sind öffentlich und auf der Anmeldeseite, im Profil und in jeder E-Mail von Rokoso verlinkt. Zeilenumbrüche, etwa in der Anschrift, bleiben erhalten.

## 0.21.1 – 2026-11-15

### Datenschutz

- **Systemmails ohne Nachverfolgung:** Bestätigungen, Passwort-Links, Einladungen und Benachrichtigungen bitten den Versanddienst ausdrücklich, weder Öffnungen zu zählen noch Links umzuleiten. Links in diesen Mails führen damit direkt zu Rokoso.

## 0.21.0 – 2026-10-25

### Verbessert

- **Spaltenbreite pro Seite:** Wie breit die Liste und die Kommentarspalte sind, merkt sich jetzt jede Seite für sich – E-Mails, Kalender, Kontakte, Einrichtungen, Dateien usw. Eine breitere Liste bei den E-Mails verändert also nicht mehr die anderen Seiten. Bisher eingestellte Breiten gelten nicht mehr; einmal neu ziehen genügt.

## 0.20.2 – 2026-10-16

### Verbessert

- **E-Mail-Liste bleibt auf ihrer Seite:** Wer über „Ältere“ blättert und dort eine Nachricht öffnet, sieht links weiter dieselbe Seite an derselben Stelle – die Liste springt nicht mehr auf die erste Seite zurück.

## 0.20.1 – 2026-10-16

### Verbessert

- **Suche in den E-Mails repariert:** Sobald es Projekte gab, lief jede Suche ins Leere – die Seite lud einfach neu und zeigte wieder alle Nachrichten. Jetzt filtert die Liste schon kurz nach dem Tippen, und du kannst gleich weiterschreiben. Leeren des Felds zeigt wieder alle Nachrichten.
- **Filter mit „Alle …“:** Die Auswahl „Alle Projekte“, „Alle Konten“, „Alle Jahre“ usw. führte bei Aufgaben, Beschlüssen, Kalender, Kontakten und E-Mails zu einer Fehlerseite. Das ist behoben.

## 0.20.0 – 2026-10-16

### Neu

- **KI-Agenten:** KI-Assistenten wie Claude können mit Rokoso arbeiten – E-Mails sichten und Antwortentwürfe vorbereiten, Kontakte und Einrichtungen pflegen, Aufgaben und Termine eintragen, im Forum, Handbuch und in den Dateien nachschlagen. Ein Agent handelt mit deinen Rechten und nur in den Bereichen, die du freigibst. E-Mails verschickt er nie, er legt nur Entwürfe an. Alles, was ein Agent anlegt, ist mit „über KI-Agent“ gekennzeichnet. Admins schalten den Bereich unter „Organisation bearbeiten“ ein, danach verbindest du Claude im Profil unter „KI-Agenten“.

## 0.19.1 – 2026-10-16

### Verbessert

- **Suche in den E-Mails:** Die Suche findet Wörter jetzt im ganzen Text statt nur am Anfang, außerdem in Empfängern und Namen von Anhängen. Mehrere Wörter müssen alle vorkommen, aber nicht direkt hintereinander (Wortgruppen in Anführungszeichen). Aus dem Eingang heraus findet sie auch erledigte Nachrichten.

## 0.19.0 – 2026-10-15

### Neu

- **Einrichtungen:** Unter Kontakte → „Einrichtungen“ führt ihr Kitas, Schulen und andere Einrichtungen mit ihrer Vertretung und Stellvertretung. Die Personen werden als Kontakte gespeichert und brauchen kein Konto. Mit „Gemeldet am“ seht ihr, wann eine Wahl mitgeteilt wurde; nach einem Jahr wird die Einrichtung zum Prüfen markiert. Filter zeigen Einrichtungen ohne Vertretung oder Stellvertretung, und mit einem Klick schreibt ihr ein Rundschreiben an alle Vertretungen – auch nur für einen Stadtteil oder an die Einrichtungen, für die noch niemand gemeldet ist.

## 0.18.1 – 2026-10-15

### Verbessert

- **Termine im Dunkelmodus:** Einträge im Kalender sind im dunklen Farbschema dunkel getönt mit heller Schrift und dadurch gut lesbar.
- **App auf Android:** Die Leiste hinter den Handy-Tasten folgt deinem Farbschema, statt im Dunkelmodus weiß zu bleiben. Eine bereits installierte App übernimmt das nach ihrer nächsten Aktualisierung durch Android (meist innerhalb eines Tages) oder nach einer Neuinstallation.
- **Profil am Handy:** Ein Tipp auf „Profil“ zeigt direkt die Übersicht der Profilbereiche.
- **Ende folgt dem Beginn:** Beim Anlegen eines Termins wird das Ende eine Stunde nach dem Beginn vorausgefüllt; verschiebst du den Beginn, wandert das Ende mit und die Dauer bleibt gleich.
- **Aufgaben nur mit Frist:** Aufgaben haben kein Ende mehr und erscheinen im Kalender nur am Tag ihrer Frist statt über einen ganzen Zeitraum.

## 0.18.0 – 2026-10-15

### Neu

- **Automatisch speichern:** Beim Bearbeiten von Sitzungen, Tagesordnungspunkten, Protokollen, Terminen, Handbuchseiten, Projekten, Kontakten, Beschlüssen, Umfragen, Forenbeiträgen und Textbausteinen speichert Rokoso deine Änderungen während des Schreibens. Neben „Speichern“ steht, wann zuletzt gespeichert wurde. Neu eingetragene Verantwortliche werden erst beim Klick auf „Speichern“ benachrichtigt.
- **Nichts geht verloren:** Neue Einträge, Kommentare, Antworten und Nachrichten merkt sich dein Browser, bis du sie abschickst – nach einem Neuladen oder versehentlichen Schließen steht der Text wieder da.
- **Mitwachsende Textfelder:** Textfelder werden beim Schreiben größer, statt zu scrollen.

### Verbessert

- **E-Mail-Entwürfe:** Das automatische Speichern von Entwürfen schlug in manchen Fällen still fehl; jetzt klappt es zuverlässig.

## 0.17.0 – 2026-10-12

### Neu

- **Mehrere Projekte pro E-Mail:** Eine Nachricht lässt sich jetzt mehreren Projekten zuordnen – in der Nachricht per Häkchen, für mehrere Nachrichten über die Sammelaktion („Zuordnen“ bzw. „Entfernen“). Die Liste zeigt das erste Projekt und die Zahl der weiteren.
- **Push-Benachrichtigungen nach Wahl:** Im Profil unter „Benachrichtigungen“ legst du fest, wofür sich dein Smartphone oder Browser meldet – etwa nur für Erwähnungen, Direktnachrichten und Zuweisungen. Mit „Testnachricht senden“ prüfst du, ob es klappt.
- **Neue E-Mails als Push:** Auf Wunsch meldet sich dein Gerät, wenn in einem gemeinsamen Postfach neue E-Mails eintreffen – eine Zusammenfassung je Abruf. Standardmäßig aus.
- **Zahl am App-Symbol:** Die installierte App zeigt die Zahl deiner ungelesenen Benachrichtigungen am Symbol (je nach Gerät).

### Verbessert

- **Liste springt nicht mehr:** Beim Anklicken einer E-Mail bleibt die Liste an ihrer Stelle, statt wieder nach oben zu springen – auch in den anderen Bereichen mit Liste.
- **Push zuverlässiger:** Gehört das Push-Abo eines Geräts nicht mehr zum Server, erneuert Rokoso es beim Öffnen der Benachrichtigungs-Einstellungen selbst. Lehnt der Push-Dienst die Testnachricht ab, steht der Grund in der Meldung.
- **Mehr Benachrichtigungen:** Direktnachrichten, Einladungen zu Sitzungen und Anfragen über das Kontaktformular (ohne zuständige Person beim Thema an alle, die das Postfach sehen) erscheinen jetzt auch unter Benachrichtigungen und als Push.

## 0.16.0 – 2026-10-12

### Neu

- **Aussehen der öffentlichen Seite:** Unter „Öffentliche Seite → Aussehen“ wählt ihr ein Design (Klassisch, Banner oder Schlicht), ein Farbschema (Hell, Dunkel oder Automatisch) und eine Akzentfarbe. Die Seite ist jetzt standardmäßig hell – bisher hing das Farbschema am Gerät der Besucher.
- **Formulare direkt auf der Startseite:** Kontaktformular und Verteiler-Anmeldung stehen direkt auf der öffentlichen Seite. Die Navigation springt zu den Abschnitten (Termine, Umfragen, Beschlüsse, Kontakt, Verteiler, Vertraulich).

## 0.15.1 – 2026-10-10

### Verbessert

- **Benachrichtigungen abbestellen:** Benachrichtigungsmails lassen sich jetzt mit einem Klick abbestellen, viele E-Mail-Programme zeigen dafür „Abbestellen“ neben dem Absender. Die Benachrichtigungen erscheinen danach weiter in Rokoso. Im Profil kannst du die E-Mails jederzeit wieder einschalten.
- **E-Mail-Versand prüfen:** Wer die Installation betreut, kann unter „Plattform → E-Mail-Versand“ eine Testmail schicken und sieht sofort, ob der Mailserver sie annimmt.

### Behoben

- **Sprung zu einem Abschnitt:** Links wie „Verwaltung → Mitglieder“ verschoben die ganze Ansicht nach oben, sodass der Kopf abgeschnitten war und unten eine leere Fläche blieb. Jetzt scrollt nur die Spalte.

## 0.15.0 – 2026-10-08

### Neu

- **Erledigt für dich:** „Erledigt“ räumt eine E-Mail jetzt nur aus deinem eigenen Eingang – die anderen sehen sie weiterhin. So kann jede und jeder den eigenen Eingang leer bekommen. Erledigte E-Mails bleiben unter „Erledigt“ und „Alle E-Mails“ erreichbar.
- **Für alle erledigt:** Der doppelte Haken markiert eine E-Mail wie bisher für alle als erledigt, etwa wenn du sie beantwortet hast. Regeln tun das weiterhin automatisch.
- **Wiedervorlage:** gilt jetzt nur für dich.

## 0.14.5 – 2026-10-06

### Verbessert

- **Anhänge:** stehen jetzt kompakt im Kopf der E-Mail (unter Absender und Empfängern) statt erst unter dem Text.

## 0.14.4 – 2026-10-06

### Behoben

- **App installieren:** Rokoso lässt sich wieder als App auf dem Handy installieren (Chrome: „Zum Startbildschirm hinzufügen“ bzw. „App installieren“). Die App-Symbole waren auf dem Server nicht erreichbar; dadurch fehlte auch das Logo in den E-Mails von Rokoso.

## 0.14.3 – 2026-10-06

### Behoben

- **Umlaute in der HTML-Ansicht:** Viele E-Mails (z. B. aus Outlook) zeigten in der HTML-Ansicht „Ã¼“ statt „ü“, obwohl die Textansicht stimmte. Das ist behoben – auch für bereits abgerufene E-Mails.

## 0.14.2 – 2026-10-06

### Behoben

- **Umlaute in E-Mails:** E-Mails, deren Absender den Zeichensatz nicht angibt, zeigten Umlaute als „Ã¼“ o. Ä. Solche Nachrichten werden beim Abruf jetzt richtig gelesen.

## 0.14.1 – 2026-10-06

### Verbessert

- **Menü „Verfassen“:** Wieder kompakt – nur noch die Namen der Einträge. Die Erklärungen stehen jetzt ausführlicher oben auf der jeweiligen Seite zum Anlegen: wofür eine E-Mail, ein Forenthema, ein Termin, eine Aufgabe, eine Sitzung, eine Abstimmung oder eine Umfrage gedacht ist und was danach passiert.

## 0.14.0 – 2026-10-06

### Neu

- **Hilfe:** Unter „Verwaltung → Hilfe“ erklärt Rokoso jetzt jeden Bereich kurz und gibt Schritt-für-Schritt-Anleitungen für typische Abläufe – z. B. jemanden einladen, ein E-Mail-Konto verbinden, ein Rundschreiben verschicken, einen Umlaufbeschluss fassen, einen Termin finden, eine Sitzung vorbereiten oder eine Umfrage durchführen. Das Fragezeichen oben in jedem Bereich führt direkt zum passenden Artikel; die Hilfe ist auch über die Suche und die Befehlspalette (Strg+K) zu finden.
- **Erste Schritte für Mitglieder:** Wer einer Organisation beitritt, sieht auf „Heute“ jetzt eigene erste Schritte: Profilbild hochladen, Kalender abonnieren und die Zwei-Faktor-Anmeldung einrichten.

### Verbessert

- **Menü „Verfassen“:** Jeder Eintrag sagt in einer Zeile, wofür er gedacht ist. Sitzung, Abstimmung und Umfrage lassen sich jetzt ebenfalls direkt dort anlegen.
- **Einleitungen:** E-Mails, Abstimmungen und Umfragen erklären auf ihrer Übersichtsseite, wofür sie da sind – und worin sich Abstimmungen (für Mitglieder) und Umfragen (für Außenstehende) unterscheiden.
- **Einheitliche Begriffe:** Überall heißt es jetzt „Organisation“ (statt teils „Gremium“), „E-Mail-Konto“ (statt „Postfach“), „Mitglied“ (statt „Nutzer“) und „Handbuch“ (statt „Wiki“ oder „Wissen“).

### Behoben

- **Verwaltung:** Der Einleitungstext der Verwaltungsseite fehlte.

## 0.13.3 – 2026-10-05

### Verbessert

- **Neue Umfrage:** Beim Anlegen steht jetzt dabei, dass Fragen und Antwortmöglichkeiten im nächsten Schritt folgen; der Knopf heißt „Weiter zu den Fragen“.

## 0.13.2 – 2026-10-05

### Behoben

- **Dunkelmodus:** Der Hinweis mit den Ersatzcodes der Zwei-Faktor-Anmeldung (und der beim Löschen des Kontos) war kaum lesbar. Auch das Abzeichen „Erledigt“ bei Aufgaben, „Aktiv“ bei der Zwei-Faktor-Anmeldung und einige grüne und blaue Texte haben jetzt genug Kontrast.

## 0.13.1 – 2026-10-05

### Verbessert

- **Einladungslink kopieren:** Bei den offenen Einladungen einer Organisation gibt es jetzt „Link kopieren“ – praktisch, um eine Einladung z. B. per Messenger weiterzugeben. Kann die Einladungs-E-Mail nicht verschickt werden, bleibt die Einladung trotzdem bestehen und du bekommst einen Hinweis statt einer Fehlerseite.

## 0.13.0 – 2026-10-05

### Neu

- **Einladungen für bestehende Konten:** Wer schon ein Konto hat, findet eine Einladung in eine Organisation jetzt auch unter den Benachrichtigungen (Glocke) und kann sie dort mit einem Klick annehmen. Die E-Mail sagt dazu, dass man sich einfach anmelden kann. Wird die Einladung zurückgezogen, verschwindet auch die Benachrichtigung.

### Verbessert

- **Einladungen gelten nur für die eingeladene Adresse:** Ein weitergeleiteter Link lässt sich mit einem anderen Konto nicht mehr annehmen. Die Einladungsseite zeigt, für welche Adresse sie gilt, und bietet bei falschem Konto das Abmelden an.

## 0.12.1 – 2026-10-05

### Verbessert

- **Wiederholung im Abstand:** statt „Intervall“ steht jetzt „Wiederholen alle [2] Wochen“ – die Einheit passt sich an, und das Feld erscheint nur bei wiederholten Terminen. Beim Termin und in Einladungen steht entsprechend z. B. „Alle 2 Wochen am Donnerstag“.

## 0.12.0 – 2026-10-05

### Neu

- **Termine wie „jeden 2. Donnerstag im Monat“:** bei „Wiederholen“ gibt es jetzt „Monatlich am selben Wochentag“ und „Monatlich am letzten Wochentag“. Die Auswahl richtet sich nach dem Beginn – trag den ersten Termin ein, dann steht dort z. B. „Monatlich am 2. Donnerstag“. Das klappt auch im Kalender-Abo auf dem Handy und in Einladungen.

### Behoben

- Bei langen Listen ließ sich die Seite über ihr Ende hinaus in einen leeren Bereich scrollen.
- Der Hinweis „Neue Nachrichten sind eingegangen“ war im Dunkelmodus kaum lesbar.

## 0.11.0 – 2026-10-05

### Neu

- **Vertraulicher Kontakt:** über die öffentliche Seite können Eltern und andere euch anonym etwas mitteilen. Sie bekommen einen Zugangscode, mit dem sie eure Antworten lesen und weiterschreiben – ganz ohne Konto. Lesen und antworten können nur Mitglieder, die in der Mitgliederverwaltung als **Vertrauensperson** markiert sind; die Inhalte werden verschlüsselt gespeichert und nach einer einstellbaren Frist gelöscht. Einschalten unter Verwaltung → Öffentliche Seite.

### Verbessert

- **Verteiler-Abo:** der Link „Verteiler abonnieren“ erscheint auf der öffentlichen Seite nur noch, wenn mindestens ein Verteiler öffentlich abonnierbar ist – vorher führte er sonst auf eine leere Seite. In den Einstellungen siehst du, wie viele Verteiler das gerade sind.

## 0.10.0 – 2026-10-05

### Neu

- **Spaltenbreite anpassen:** die Liste und die Kommentarspalte lassen sich am Rand mit der Maus (oder per Tab und Pfeiltasten) breiter oder schmaler ziehen. Die Breite merkt sich dein Gerät, ein Doppelklick auf den Rand stellt sie zurück.

## 0.9.0 – 2026-10-05

Die erste Testversion von Rokoso.

### Neu

- **Heute:** die Startseite zeigt auf einen Blick, was ansteht – Nachrichten, Aufgaben, Termine, Abstimmungen und neue Forenbeiträge.
- **Postfach:** gemeinsame E-Mail-Postfächer der Organisation mit Zuständigkeit, Status, Wiedervorlage und Regeln; Senden lässt sich kurz rückgängig machen.
- **Kontakte und Verteiler:** Rundschreiben gehen einzeln adressiert an alle Empfänger eines Verteilers.
- **Forum, Kalender und Aufgaben:** Themen mit @-Erwähnungen, Termine mit Wiederholung und Einladungen, Aufgaben als Liste oder Board.
- **Sitzungen:** Tagesordnung, Einladung, Anwesenheit, Protokoll und Beschlussliste.
- **Abstimmungen:** offen oder geheim, auch als Umlaufbeschluss oder Terminfindung.
- **Dateien und Handbuch:** Ablage mit Versionen und Freigabelinks, Handbuch für das Wissen des Gremiums.
- **Öffentliche Seite:** Kontaktformular, Umfragen, Anmeldungen und Verteiler-Abo für Eltern.
- **Sicherheit:** Zwei-Faktor-Anmeldung, Datenexport und Konto löschen im Profil.
- **Spam:** vom Mailserver gekennzeichnete E-Mails und E-Mails gesperrter Absender landen im Ordner „Spam“ statt im Eingang – mit „Kein Spam“ holst du sie zurück.
- **Neuigkeiten:** nach einem Update steht auf „Heute“, was sich geändert hat.
