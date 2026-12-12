# Forum: ehrlicher Vergleich mit Discourse (intern)

Stand: 12.12.2026, Branch `feature/community`. Grundlage: Durchsicht von Code und Oberfläche (Desktop 1400 px, Mobil 390 px) mit dem Demo-Thema „Ganztag an der Grundschule“ (126 Beiträge).

Priorität: **A** = stört sofort beim Benutzen, **B** = fällt erfahrenen Discourse-Nutzer:innen auf, **C** = Feinschliff.
Status: offen / erledigt / bewusst nicht.

## Gesamteindruck

Funktional ist vieles da: Listen, Kategorien, Likes, Lesezeichen, Lösungen, Meldungen, Freigabe, Profile, Suche und Benachrichtigungen. Das Gefühl ist aber noch **„klassisches Forum mit Seitenzahlen“** und nicht Discourse. Am deutlichsten merkt man das beim Lesen und Antworten in langen Themen:

- Man blättert in 20er-Seiten, statt zu scrollen.
- Man sieht nicht, wo man im Thema steht.
- Zum Antworten muss man ans Seitenende.
- Nach dem Absenden landet man irgendwo auf der letzten Seite.

Discourse fühlt sich an wie **ein durchgehendes Gespräch** mit einem Editor, der immer greifbar ist.

## Themenansicht und Navigation

| Punkt | Discourse | Rokoso vorher | Prio | Status |
|---|---|---|---|---|
| Beitragsstrom | endlos in beide Richtungen, lädt beim Scrollen nach | 20er-Seiten mit Blätterleiste oben und unten | A | erledigt |
| Zeitleiste | rechts: Datum Anfang/Ende, Griff mit „x / y“ und Datum, ziehbar; mobil Fortschrittsbalken unten | keine Positionsanzeige | A | erledigt |
| URL folgt dem Lesen | `/t/slug/9/61` ändert sich beim Scrollen, teilbar | URL bleibt `?seite=…` | A | erledigt |
| Einstieg an einer Beitragsnummer | `/t/…/61` scrollt zu Beitrag 61 und hebt ihn hervor | `/t/9/61` zeigt nur die richtige Seite und bleibt oben | A | erledigt |
| Weiterlesen | Thema öffnet beim zuletzt gelesenen Beitrag; Sprung „zuletzt gelesen“ in der Zeitleiste | Liste verlinkt auf `lastRead+1`, sonst nichts | B | erledigt |
| Gelesen-Status | zählt Beiträge, die wirklich im Blick waren | ganze Seite gilt beim Öffnen als gelesen | B | erledigt |
| Ende des Themas | Fußleiste: Antworten, Lesezeichen, Teilen, Benachrichtigungsstufe; darunter „Vorgeschlagene Themen“ | Benachrichtigungsstufe und Moderation, keine Vorschläge | B | erledigt |
| Tastatur | `j`/`k`, `r`, `Umschalt+R`, `l`, `b`, `#`, `?` | keine Kürzel | B | erledigt: `j`/`k`, `r`, `Umschalt+R`, `q`, `l`, `b`, Esc, `?`, `/`, `g`+Buchstabe (ohne `#`) |
| Neue Beiträge während des Lesens | Hinweis „1 neue Antwort“ live | nur nach Neuladen | C | erledigt (Abfrage alle 30 s, Zahl im Tab-Titel) |

## Beiträge

| Punkt | Discourse | Rokoso vorher | Prio | Status |
|---|---|---|---|---|
| Aktionsleiste | rechts unten: ♥ mit Zahl, Link teilen, Lesezeichen, „…“ (Bearbeiten, Melden, Löschen), Antworten | alle Knöpfe einzeln nebeneinander, Antworten und Zitieren als Text | B | erledigt |
| Aktionen ohne Seitensprung | Like, Lesezeichen usw. ändern nur den Beitrag | POST mit Umleitung; mit Endlos-Strom würde die Seite springen | A | erledigt |
| Link teilen | kopiert den Beitragslink | nur der Zeitstempel als Link | B | erledigt |
| „Antwort an“ | Klick klappt den beantworteten Beitrag direkt darüber auf | Link springt (oft auf eine andere Seite) | B | erledigt |
| Antworten auf einen Beitrag | „2 Antworten“ unter dem Beitrag, klappt sie auf | fehlt | C | erledigt |
| Wer hat geliked | Klick auf die Zahl zeigt die Avatare | nur die Zahl | C | erledigt |
| Hervorhebung | angesprungener Beitrag kurz farbig hinterlegt | fehlt | A | erledigt |

## Editor (Antworten)

| Punkt | Discourse | Rokoso vorher | Prio | Status |
|---|---|---|---|---|
| Position | angedockt am unteren Rand, bleibt beim Scrollen offen | Formular am Seitenende; „Antworten“ scrollt dorthin | A | erledigt |
| Kontext | „↩ eva“ bzw. Thementitel im Kopf des Editors | „Antwort auf Beitrag #n“ über dem Feld | A | erledigt |
| Größe | minimieren (Leiste mit Entwurf), Vollbild, normal | fest | B | erledigt |
| Vorschau | Live-Vorschau daneben | keine | B | erledigt |
| Entwurf | wird gespeichert, überlebt Neuladen | öffentliche Seiten haben die Formularsicherung abgeschaltet | B | erledigt (im Browser) |
| Nach dem Senden | Editor schließt, neuer Beitrag erscheint im Strom und wird hervorgehoben | Umleitung auf die letzte Seite, Turbo verliert `#post-n`, man landet nicht bei der Antwort | A | erledigt |
| Strg+Enter / Esc | senden / minimieren | fehlt | B | erledigt |
| Bearbeiten im Editor | Bearbeiten öffnet denselben Editor | eigene Seite | C | erledigt (Seite bleibt als Rückfall ohne JavaScript) |

## Themenlisten, Kategorien, Kopf

| Punkt | Discourse | Rokoso vorher | Prio | Status |
|---|---|---|---|---|
| Spalten | Thema, Teilnehmende (Avatare), Antworten, Aufrufe, Aktivität | ein Avatar (Ersteller:in) | C | erledigt (bis zu 5 Beteiligte ab breiten Bildschirmen) |
| Neu/ungelesen | blauer Punkt für neue Themen, Zahl für ungelesene Antworten | Zahl vorhanden, kein Punkt für neue Themen | C | erledigt (Abzeichen „Neu“ statt Punkt – lesbar ohne Farbe) |
| Kategorie-Abzeichen | Farbiges Kästchen + Name | Farbpunkt + Name | – | passt |
| Kopf | Suche, Glocke, Avatar-Menü | vorhanden | – | passt |
| Benachrichtigungen | Aufklappmenü an der Glocke | eigene Seite | C | erledigt (Menü lädt beim Öffnen, Seite bleibt) |

## Weitere Bereiche

- **Suche**: Treffer mit Auszug um die Fundstelle, Suchwörter markiert, Filter nach Kategorie, Zeitraum und „nur Themen“. Erledigt. Discourse hat zusätzlich Operatoren wie `@name` oder `#kategorie` im Suchfeld – bewusst nicht, die Filter sind für Eltern verständlicher.
- **Profile**: Kennzahlen, Beiträge und Themen sind da. Es fehlen „Likes erhalten/gegeben“ als Liste und das Abzeichen-System. Prio C, bewusst klein gehalten.
- **Moderation**: Prüfwarteschlange, Meldungen, Sperren und Verschieben sind da. Sie sind funktional sinnvoller als Discourse für kleine Vereine, deshalb kein Handlungsbedarf.
- **Mobil**:
  - Seitenzahlen und Knopfreihen brechen um.
  - Neu: Fortschrittsbalken unten, Editor fast im Vollbild, Aktionen ins „…“-Menü verschoben.
- **Dunkelmodus**: läuft über die Farbvariablen. Neue Elemente nutzen `bg-surface`. Umschalter Hell/System/Dunkel unten im Forum und auf der öffentlichen Seite (Cookie, auch ohne Konto).
- **Ohne JavaScript**:
  - Blätterlinks bleiben als Rückfall, auch für Suchmaschinen.
  - Antworten funktioniert über das Formular am Ende.
  - Aktionen funktionieren als normale Formulare.

## Umsetzung (Phase 38, Entscheidung 102)

- `community_topic_controller.js` steuert Strom, Zeitleiste, URL, Gelesen-Status, Tastatur und Beitragsaktionen per fetch.
- `community_composer_controller.js` ist der angedockte Editor mit Vorschau und Entwurf.
- Fragment-Endpunkt `GET /t/{id}/beitraege?after|before|near=N` liefert die `<li>`-Beiträge.
- `POST /t/{id}/gelesen` speichert die Leseposition.
- `POST /vorschau` rendert die Vorschau.
- Antworten per fetch liefern JSON mit der Nummer.
- Beitragsaktionen mit Header `X-Community-Fragment` liefern den neu gerenderten Beitrag.

## Nachtrag (Entscheidung 103)

- `GET /t/{id}/stand` liefert Nummern und Daten aller sichtbaren Beiträge für den Live-Hinweis.
- `GET /t/{id}/beitrag/{n}/antworten` und `GET /beitrag/{id}/likes` liefern Fragmente zum Aufklappen.
- Bearbeiten im Editor: `community_post_edit` mit `Accept: application/json` (GET lädt Text und Titel, POST speichert, 422 bei Fehlern).
- `community_keys_controller.js` für Kürzel auf allen Forenseiten, `_keys_dialog.html.twig` als Übersicht.
- Glocke: `<details>` mit lazy Turbo-Frame `community_notifications_menu`.
