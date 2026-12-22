---
group: guide
feature: mail
---
# Gemeinsames E-Mail-Konto verbinden

Damit E-Mails an eure Adresse (z. B. info@…) im gemeinsamen Eingang landen, verbindet ein Administrator das Postfach mit Rokoso. Das Postfach selbst bleibt bei eurem E-Mail-Anbieter; Rokoso ruft es regelmäßig ab und verschickt darüber.

## Das brauchst du

Die Zugangsdaten für **IMAP** (Empfang) und **SMTP** (Versand): Server, Port, Benutzername und Passwort. Sie stehen in der Hilfe eures Anbieters, meist unter „E-Mail-Programm einrichten“.

## So geht's

1. **Verwaltung → E-Mail-Konten → E-Mail-Konto hinzufügen**.
2. **Allgemein**: Bezeichnung (z. B. „Postfach SEV“), E-Mail-Adresse und Absendername.
3. **Empfang (IMAP)**: Server, Port, Verschlüsselung, Benutzername und Passwort. Unter **Erster Abruf** legst du fest, wie viele Tage zurück vorhandene E-Mails übernommen werden.
4. **Versand (SMTP)**: Server, Port und Verschlüsselung. Benutzername und Passwort kannst du leer lassen, wenn sie dieselben wie bei IMAP sind.
5. Optional: **Ordner für gesendete E-Mails** (z. B. „Sent“ oder „Gesendet“), damit Antworten auch im Postfach beim Anbieter landen.
6. Speichern und **Verbindung testen**. Klappt beides, holt **Jetzt abrufen** die ersten E-Mails.

Rokoso liest das Postfach nur und löscht dort nichts. Entfernst du das Konto in Rokoso, bleibt beim Anbieter alles erhalten.

**Abruf gestört?** Auf **Heute** und beim Konto steht dann ein Hinweis mit der Fehlermeldung. Häufige Ursache ist ein geändertes Passwort.

**Versand gestört?** Scheitert das Senden an der Anmeldung, der Verbindung oder der Absenderadresse, steht auch das auf **Heute** und beim Konto. Nach der Korrektur zeigt **Verbindung testen**, ob es wieder geht. Der Test meldet sich nur am Server an und verschickt keine E-Mail.

## Antworten per E-Mail

Wer eine Benachrichtigung per E-Mail bekommt, kann direkt darauf antworten: Die Antwort erscheint als Kommentar, als Beitrag im Forum oder als Antwort auf die Direktnachricht. Dafür trägt jede Benachrichtigung eine eigene Antwortadresse eures Postfachs, z. B. `info+r1a2b…@verein.de`. Ob euer Mailanbieter solche **Plus-Adressen** zustellt, ist von Anbieter zu Anbieter verschieden – deshalb gibt es einen Test.

1. Beim E-Mail-Konto unter **Antworten per E-Mail** auf **Plus-Adressen prüfen** klicken. Rokoso schickt über euer SMTP eine Testmail an eine Plus-Adresse des Postfachs.
2. **Jetzt abrufen und nachsehen**: Ist die Testmail im Posteingang angekommen, steht dort „Plus-Adressen funktionieren“. Alternativ bestätigt der Link in der Testmail den Empfang.
3. **Antworten per E-Mail einschalten**. Das geht für ein Postfach je Organisation.

Gut zu wissen:

- Rokoso übernimmt nur Antworten von der Adresse, an die die Benachrichtigung ging, und nur mit den Rechten dieser Person. Zitat und Signatur werden abgeschnitten, Anhänge nicht übernommen.
- Antworten landen nicht im gemeinsamen Eingang. Abwesenheitsnotizen verwirft Rokoso. Lässt sich eine Antwort nicht übernehmen (Inhalt gelöscht, kein Zugriff mehr, kein neuer Text), bekommt die Person eine kurze E-Mail.
- Rokoso liest nur den Posteingang: Sortiert euer Anbieter Plus-Adressen in einen anderen Ordner, funktioniert es nicht. Bei einer neuen E-Mail-Adresse des Kontos muss der Test neu laufen.

