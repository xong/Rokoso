# Betrieb – Rokoso installieren, aktualisieren, sichern

Diese Anleitung richtet sich an die Person, die Rokoso für eine Stadtelternvertretung betreibt.

## Voraussetzungen

- Webserver mit **PHP ≥ 8.4** und den Erweiterungen `ctype, iconv, curl, fileinfo, gd, intl, mbstring, openssl, pdo_mysql, sodium, zip`
- **MariaDB ≥ 10.11 / MySQL ≥ 8** (PostgreSQL funktioniert über Doctrine ebenfalls; die Migrationen sind für MySQL/MariaDB erzeugt)
- **Composer** und SSH-Zugang (für Installation und Updates)
- Möglichkeit für **Cronjobs** (E-Mail-Abruf, Versand, Erinnerungen, Löschfristen)
- Ein SMTP-Zugang für die Systemmails (Bestätigung, Passwort, Benachrichtigungen)
- HTTPS (Pflicht für die installierbare App und sichere Cookies)

Node.js wird nicht benötigt.

## Installation

```bash
git clone <repository> rokoso && cd rokoso
composer install --no-dev --optimize-autoloader
```

`.env.local` anlegen (wird nicht eingecheckt):

```dotenv
APP_ENV=prod
APP_SECRET=<64 zufällige Hex-Zeichen, z. B. php -r "echo bin2hex(random_bytes(32));">
DATABASE_URL="mysql://rokoso:PASSWORT@127.0.0.1:3306/rokoso?serverVersion=11.8.0-MariaDB&charset=utf8mb4"
MAILER_DSN=smtp://benutzer:passwort@smtp.example.org:465
MAILER_FROM="Rokoso <system@example.org>"
DEFAULT_URI=https://rokoso.example.org
# Fehlerlog als Datei (Standard: stderr, passend für Docker)
LOG_PATH="%kernel.logs_dir%/%kernel.environment%.log"
```

> **Wichtig:** Aus `APP_SECRET` wird der Schlüssel abgeleitet, mit dem die Passwörter der E-Mail-Konten verschlüsselt sind.
> Wird `APP_SECRET` geändert, müssen alle E-Mail-Konto-Passwörter neu eingegeben werden. `APP_SECRET` also sicher aufbewahren.

Datenbank, Assets und Cache vorbereiten:

```bash
php bin/console doctrine:database:create --if-not-exists
php bin/console doctrine:migrations:migrate -n
php bin/console app:js:build --minify
php bin/console tailwind:build --minify
php bin/console asset-map:compile
php bin/console cache:clear
```

Der **Document Root** des Webservers zeigt auf `public/`. Für Apache liefert `composer require symfony/apache-pack` eine passende `.htaccess`; für nginx siehe die Symfony-Dokumentation („Configuring a Web Server“).

Schreibrechte für den Webserver-Benutzer: `var/` (Cache, Logs, **Anhänge, Dateien und Forum-Uploads in `var/storage`**) und `public/uploads/` (Profilbilder, Logos, Fotos).

Die Zeitzone ist auf `Europe/Berlin` ausgelegt: in der `php.ini` `date.timezone = Europe/Berlin` setzen.

Dateien (Menü „Dateien“, Forum-Anhänge) dürfen bis zu **50 MB** groß sein. Damit das klappt, in der `php.ini` z. B. `upload_max_filesize = 50M`, `post_max_size = 200M` und `max_file_uploads = 20` setzen (bei nginx zusätzlich `client_max_body_size 200m;`).

## Alternative: Betrieb mit Docker

Statt eines eigenen Webservers kann Rokoso als Docker-Image laufen. Das Image basiert auf **FrankenPHP** (Caddy + PHP 8.4) und holt sich für die eingetragene Domain automatisch ein HTTPS-Zertifikat (Let's Encrypt). Ein Beispiel mit Datenbank liegt in `compose.prod.yaml`:

| Dienst | Aufgabe |
|---|---|
| `app` | Webserver; führt beim Start die Datenbank-Migrationen aus |
| `cron` | Hintergrundaufgaben ohne System-Cron (Ausgang jede Minute, Abruf und PDF-Text alle 5 Min., `app:notify` alle 15 Min., Passwort-Links täglich) |
| `db` | MariaDB 11.8 |

`.env.prod` neben `compose.prod.yaml` anlegen (nicht einchecken):

```dotenv
SERVER_NAME=rokoso.example.org
DEFAULT_URI=https://rokoso.example.org
APP_SECRET=<64 zufällige Hex-Zeichen>
DB_PASSWORD=<zufällig>
DB_ROOT_PASSWORD=<zufällig>
MAILER_DSN=smtp://benutzer:passwort@smtp.example.org:465
MAILER_FROM="Rokoso <system@example.org>"
VAPID_PUBLIC_KEY=...
VAPID_PRIVATE_KEY=...
```

```bash
docker compose -f compose.prod.yaml --env-file .env.prod up -d --build
docker compose -f compose.prod.yaml --env-file .env.prod exec app php bin/console app:user:promote <E-Mail>
```

Läuft ein anderer Reverse-Proxy davor, `SERVER_NAME=:80` setzen und nur Port 80 freigeben. **Update:** `git pull` und denselben `up -d --build`-Befehl erneut ausführen. **Sicherung:** die Volumes `db`, `storage` (= `var/storage`) und `uploads` (= `public/uploads`) sowie `.env.prod`.

## Cronjobs

```cron
# Neue E-Mails aller aktiven Konten abrufen (alle 5 Minuten)
*/5 * * * * cd /pfad/zu/rokoso && php bin/console app:mail:sync --no-interaction >> var/log/mail-sync.log 2>&1

# Ausgang: verzögert gesendete E-Mails („Senden rückgängig“) verschicken (jede Minute)
* * * * * cd /pfad/zu/rokoso && php bin/console app:mail:outbox --no-interaction >> var/log/outbox.log 2>&1

# Text neuer PDF- und Textdateien für die Suche auslesen (alle 5 Minuten)
*/5 * * * * cd /pfad/zu/rokoso && php bin/console app:files:index --no-interaction >> var/log/files-index.log 2>&1

# Erinnerungen, Tageszusammenfassung, Aufräumen und Löschfristen (alle 15 Minuten)
*/15 * * * * cd /pfad/zu/rokoso && php bin/console app:notify --no-interaction >> var/log/notify.log 2>&1

# Abgelaufene Passwort-Links aufräumen (täglich)
15 3 * * * cd /pfad/zu/rokoso && php bin/console reset-password:remove-expired --no-interaction
```

Ein Dauer-Worker (Messenger) ist **nicht** nötig: Systemmails werden direkt verschickt.

**Cron per URL (ohne passendes PHP auf der Kommandozeile, z. B. KeyHelp bei GN2):** In `shared/.env.local` bzw. `.env.local` ein `CRON_TOKEN` mit mindestens 32 Zeichen setzen (z. B. `openssl rand -hex 24`) und im Hosting-Panel **eine** Aufgabe anlegen, die jede Minute die URL `https://<domain>/_cron/<CRON_TOKEN>` aufruft (KeyHelp: *Geplante Aufgaben* → Typ „Befehl“ mit `curl -sS --fail-with-body https://<domain>/_cron/<CRON_TOKEN>`; bei curl älter als 7.76 `-fsS` statt `-sS --fail-with-body`). Rokoso führt mit dem PHP des Webservers die fälligen Aufgaben aus – in denselben Abständen wie oben (Ausgang jede Minute, Abruf und PDF-Text alle 5 Minuten, `app:notify` alle 15 Minuten, Passwort-Links täglich). **Ist alles in Ordnung, kommt eine leere Antwort (204)** – curl gibt nichts aus, der Cron-Dienst schickt keine Mail. Schlägt eine Aufgabe fehl (auch ein E-Mail-Konto, das sich nicht abrufen lässt), antwortet Rokoso mit 500 und der Ausgabe der fehlgeschlagenen Aufgaben; curl gibt sie aus und der Cron-Dienst mailt sie. Die letzten Läufe stehen in `var/cache/prod/cron.json`, das gleichzeitig als Sperre dient (nach einem Deployment laufen alle Aufgaben einmal sofort; läuft der vorige Aufruf noch, passiert nichts). Fehler stehen zusätzlich im Fehlerlog; ein falscher Token ergibt 404 (mit curl `-f`/`--fail-with-body` ebenfalls eine Fehlermeldung). Ohne `CRON_TOKEN` ist der Aufruf abgeschaltet. Den Token wie ein Passwort behandeln – er steht im Zugriffslog des Webservers, erlaubt aber nur, die Aufgaben früher anzustoßen.

**Abruf beim Öffnen:** Zusätzlich ruft Rokoso die Postfächer ab, wenn jemand „Heute“ oder den Posteingang öffnet und der letzte Abruf länger als `MAIL_SYNC_INTERVAL` Minuten (Standard 5, `0` = aus) zurückliegt – nach dem Ausliefern der Seite, also ohne Wartezeit. Der Cronjob bleibt trotzdem empfohlen. Hängt der Abruf eines Kontos länger als eine Stunde oder ist er fehlgeschlagen, sehen die Admins der Organisation einen Hinweis auf „Heute“ und in der Organisation.

`app:notify` setzt auch die **Löschfristen** um (einstellbar je Organisation unter „Organisation bearbeiten“):

| Was | Standard | Wirkung |
|---|---|---|
| Papierkorb | 30 Tage | Nachrichten im Papierkorb werden samt Anhängen endgültig gelöscht |
| Nachrichten | unbegrenzt | E-Mails und interne Nachrichten älter als X Jahre werden gelöscht (auf dem IMAP-Server bleiben sie) |
| Öffentliche Einsendungen | 2 Jahre | Umfrage-Antworten und Veranstaltungs-Anmeldungen |
| Sicherheitsprotokoll | 1 Jahr | fest, IP-Adressen werden gekürzt gespeichert |
| Unbestätigte Anfragen der öffentlichen Seite | 7 Tage | fest |
| Konten mit nie bestätigter E-Mail-Adresse | 30 Tage | fest, ab der Registrierung; Einladungen bleiben, bis sie angenommen oder zurückgezogen werden |

## Erste Schritte nach der Installation

1. Unter `/register` ein Konto anlegen und die E-Mail-Adresse bestätigen.
2. Unter **Organisationen** die Stadtelternvertretung anlegen – wer sie anlegt, ist Administrator.
3. In der Organisation ein **E-Mail-Konto** hinzufügen (IMAP + SMTP) und „Verbindung testen“.
4. Mitglieder per E-Mail **einladen**.
5. Das eigene Konto zum **Plattform-Admin** machen: `php bin/console app:user:promote <E-Mail>` (Rücknahme mit `--revoke`). Plattform-Admins sehen unter `/admin` alle Konten (sperren, löschen), die Organisationen (ohne deren Inhalte) und das Sicherheitsprotokoll.

## Deployment mit GitHub Actions (Shared Hosting)

Für Hosting ohne Docker und ohne passendes PHP auf der Kommandozeile (z. B. KeyHelp bei GN2: Web-PHP 8.5, per SSH nur 8.2) liegt `.github/workflows/deploy.yml` bei. Bei jedem Push auf `main` laufen zuerst `composer check` (mit MariaDB-Dienst), dann der Build auf GitHub (Composer ohne Dev-Pakete, Tailwind, JavaScript, Assets). Auf dem Server wird nur hochgeladen und umgeschaltet.

**Instanzen:** Jede Domain ist eine eigene Instanz mit eigenem Ordner, eigener Datenbank und eigener `shared/.env.local` (eigene `APP_SECRET`, `DEFAULT_URI`, `DEPLOY_TOKEN`, `CRON_TOKEN`, VAPID-Schlüssel, eigene KeyHelp-Aufgabe für den Cron). Der Code ist überall derselbe.

| Ziel (GitHub-Environment, `bin/deploy`) | Domain | Art | Wann |
|---|---|---|---|
| `stage` | stage.rokoso.de | Staging, passwortgeschützt | automatisch bei jedem Push auf `main` |
| `rokoso` | rokoso.de | live | von Hand |
| `stev-halle` | rokoso.stev-halle.de | live | von Hand |

Live-Instanzen werden unter *Actions → Test & Deploy → Run workflow* mit dem passenden Ziel ausgeliefert (`live` = beide gleichzeitig), sobald der Stand auf Staging geprüft ist. Lokal entsprechend `bin/deploy rokoso stev-halle` (siehe unten).

**Passwortschutz (Staging):** In der `shared/.env.local` der Instanz `BASIC_AUTH="benutzer:passwort"` setzen. Rokoso fragt dann vor jeder Seite per Browser-Dialog nach Benutzer und Passwort (HTTP Basic Auth, nur über HTTPS sinnvoll). Der Schutz steckt in der App statt im Webserver, damit er Deployments übersteht; Deploy-Hook (`/_deploy`) und Cron-URL (`/_cron/…`) bleiben erreichbar, weil sie eigene Tokens haben. Leer = aus.

**Push-Benachrichtigungen (VAPID):** Das Schlüsselpaar lokal erzeugen – es ist an keinen Server gebunden, auf dem Server ist also kein PHP auf der Kommandozeile nötig: `php bin/console app:vapid-keys` (unter Windows/XAMPP vorher in PowerShell `$env:OPENSSL_CONF = 'C:\xampp\php\extras\ssl\openssl.cnf'` bzw. in Git Bash `OPENSSL_CONF='C:\xampp\php\extras\ssl\openssl.cnf'` vor den Befehl setzen, sonst „Unable to create the key“). Die beiden ausgegebenen Zeilen `VAPID_PUBLIC_KEY=…` und `VAPID_PRIVATE_KEY=…` in die `shared/.env.local` der Instanz eintragen (z. B. mit dem Datei-Editor von KeyHelp); sie wirken ohne neues Deployment. Je Instanz ein eigenes Paar, den privaten Schlüssel wie ein Passwort behandeln (nicht committen). **Später nicht mehr wechseln:** Die Push-Abos der Geräte hängen am öffentlichen Schlüssel – nach einem Wechsel kommt nichts mehr an, bis alle Push auf ihren Geräten aus- und wieder einschalten. Ohne Schlüssel zeigt das Profil „nicht eingerichtet“.

Aufbau auf dem Server (je Instanz):

```
/www/stage.rokoso.de/
├── current -> releases/<zeit>-<commit>   (Document Root: current/public)
├── releases/                             (die letzten 5 Stände)
└── shared/
    ├── .env.local                        (Zugangsdaten, nur hier)
    ├── var/storage, var/log              (Dateien, Anhänge, Fehlerlog prod.log über LOG_PATH)
    └── public/uploads                    (Profilbilder, Logos)
```

Ablauf: Upload per rsync in einen neuen Ordner unter `releases/` (unveränderte Dateien als Hardlink), Verlinken von `shared/`, Umschalten von `current`, dann ruft GitHub den **Deploy-Hook** `POST /_deploy` auf. Er führt mit dem Web-PHP die Migrationen und `cache:warmup` aus. Geschützt ist er durch `DEPLOY_TOKEN` (mind. 32 Zeichen, in `.env.local` und als GitHub-Secret; ohne Token ist er aus). Der OPcache des Webservers hält `current/public/index.php` sonst dauerhaft auf dem alten Release fest; daher legt der Workflow vorher kurz eine PHP-Datei mit Zufallsnamen an, die `opcache_reset()` aufruft, und löscht sie wieder. Liefert der Webserver trotzdem noch den alten Stand aus, antwortet der Hook mit 409 und GitHub leert den Cache erneut und versucht es noch einmal.

Einstellungen im GitHub-Repository unter *Settings → Environments*, je ein Environment `stage`, `rokoso` und `stev-halle` (für die Live-Instanzen am besten mit *Deployment branches* = `main`):

| Art | Name | Inhalt |
|---|---|---|
| Secret | `SSH_PRIVATE_KEY` | privater Deploy-Schlüssel (ed25519, ohne Passphrase) |
| Secret | `DEPLOY_TOKEN` | derselbe Wert wie in `shared/.env.local` |
| Variable | `SSH_HOST` | z. B. `robert-rupf.host-011.gn2.hosting` |
| Variable | `SSH_USER` | SSH-Benutzer |
| Variable | `SSH_KNOWN_HOSTS` | Ausgabe von `ssh-keyscan <host>` |
| Variable | `DEPLOY_PATH` | z. B. `/www/stage.rokoso.de` |
| Variable | `APP_URL` | z. B. `https://stage.rokoso.de` |

**Zurück auf den vorigen Stand:** per SSH `cd /www/<instanz> && ln -sfn releases/<älterer Ordner> current.new && mv -Tf current.new current`. Migrationen werden dabei nicht zurückgedreht.

### Deployment von lokal (ohne GitHub Actions)

Läuft GitHub Actions nicht, macht `bin/deploy` dieselben Schritte vom eigenen Rechner aus (unter Windows in der Git Bash). Gebaut wird der eingecheckte Stand (`HEAD`) einmal in einem temporären Ordner; Tailwind- und esbuild-Binary sowie `assets/vendor` werden aus dem Projekt übernommen. Hochgeladen wird für jedes Ziel per `tar` über SSH (kein rsync nötig, dafür ohne Hardlinks – jeder Stand belegt den vollen Platz, aufgeräumt wird wie im Workflow auf 5 Stände).

Einstellungen je Ziel in `.env.deploy.<ziel>.local` im Projektordner (nicht eingecheckt), z. B. `.env.deploy.stage.local`:

```
SSH_TARGET=<ssh-benutzer>@robert-rupf.host-011.gn2.hosting
SSH_KEY=~/.ssh/deploy_rokoso
DEPLOY_PATH=/www/stage.rokoso.de
APP_URL=https://stage.rokoso.de
# DEPLOY_TOKEN=…   (optional; sonst aus shared/.env.local auf dem Server gelesen)
```

Aufruf:

- `bin/deploy stage` – `composer check`, Build, Upload, Umschalten, Deploy-Hook (Migrationen), Aufräumen
- `bin/deploy rokoso stev-halle` – einmal bauen, nacheinander auf beide Live-Instanzen (bricht beim ersten Fehler ab)
- `bin/deploy --skip-check <ziel …>` – ohne `composer check`
- `bin/deploy --build-only` – nur bauen (zum Ausprobieren, lädt nichts hoch)

Schlägt der Deploy-Hook fehl, zeigt `current` schon auf den neuen Stand; zurück wie oben beschrieben.

Die Zeitzone kommt aus der `php.ini` (siehe oben); die Tests in GitHub Actions laufen deshalb ebenfalls mit `date.timezone=Europe/Berlin`.

Apache braucht die mitgelieferte `public/.htaccess` (Weiterleitung auf `index.php`).

## Updates

```bash
git pull
composer install --no-dev --optimize-autoloader
php bin/console doctrine:migrations:migrate -n
php bin/console app:js:build --minify
php bin/console tailwind:build --minify
php bin/console asset-map:compile
php bin/console cache:clear
```

## Datensicherung

Zu sichern sind:

- die **Datenbank** (z. B. täglich `mysqldump --single-transaction rokoso > rokoso-$(date +%F).sql`)
- **`var/storage/`** – Anhänge von E-Mails und Nachrichten, Dateien (`files/`) und Forum-Uploads
- **`public/uploads/`** – Profilbilder, Logos, Kontaktfotos
- **`.env.local`** – insbesondere `APP_SECRET` (siehe oben)

E-Mails liegen zusätzlich weiterhin auf dem IMAP-Server; Rokoso verändert dort nichts.

## Systemmails zuverlässig zustellen

Rokoso verschickt Bestätigungen, Passwort-Links, Einladungen und Benachrichtigungen über `MAILER_DSN` mit dem Absender `MAILER_FROM`.
Über den SMTP-Server eines Webhosters klappt das technisch, aber dessen IP teilen sich viele Kunden. Vor allem **Microsoft 365** nimmt solche Mails oft an und legt sie dann **ohne Rückläufer in die Quarantäne**.
Für Systemmails daher einen Dienst für Transaktionsmails nutzen. Wegen der personenbezogenen Daten einen EU-Anbieter mit Auftragsverarbeitungsvertrag (AVV) wählen, z. B. Mailjet, Brevo oder Scaleway.
Die Postfächer (z. B. `system@…` für Antworten und Rückläufer) bleiben beim Webhoster.

**Prüfen:** Unter **Plattform → E-Mail-Versand** (`/admin/mail`, nur Plattform-Admins) stehen Absender und Server. Dort lässt sich eine Testmail schicken.
Rokoso zeigt dann die Fehlermeldung des Servers oder die Kennung, unter der er die Mail angenommen hat. Mit der Kennung kann man beim Anbieter nachfragen.
Ob Absender, SPF, DKIM und DMARC stimmen, zeigt eine Testmail an die Adresse von https://www.mail-tester.com.
Fehlgeschlagene Einladungen, Benachrichtigungen und Rundschreiben stehen als Fehler im Log.

**Beispiel Mailjet:**

Vorher Datenschutzerklärung und Impressum unter `/admin/legal` eintragen. Mailjet prüft neue Konten und hält den Versand an, wenn die Website keine öffentliche Datenschutzerklärung hat oder die Mails nicht darauf verlinken. Fragt Mailjet nach den Mailarten: Rokoso verschickt über den Versanddienst nur Mails an Personen mit eigenem Konto bzw. ausgelöst durch deren eigene Aktion (Registrierung, Passwort, Adressänderung, Formular auf der öffentlichen Seite, Benachrichtigungen nach eigener Einstellung). Einladungen jeder Art gehen nie über den Versanddienst. Adressen ohne Konto bekommen nie eine Systemmail: Einladungen in eine Organisation gibt die einladende Person selbst weiter (vorbereitete E-Mail aus dem Postfach der Organisation oder kopierter Link), Sitzungseinladungen (an Mitglieder und Gäste) und Termineinladungen an Gäste gehen aus dem Postfach der Organisation. Rundschreiben und E-Mails der Organisationen gehen ebenfalls über deren eigene Postfächer (Mailjet verlangt nach AUP 1c eine Zustimmung der Empfänger für nicht rein transaktionale Mails).

1. Konto anlegen und unter „Absender & Domains“ die Domain hinzufügen (z. B. `rokoso.de`). Die Domain bestätigen, entweder mit einer Datei bzw. einem TXT-Eintrag oder mit einer Mail an die Absenderadresse.
2. **DKIM:** den angezeigten TXT-Eintrag `mailjet._domainkey` im DNS anlegen.
3. **SPF:** den vorhandenen Eintrag ergänzen, nicht ersetzen, z. B. `v=spf1 a mx include:spf.mailjet.com -all`. Auch das Webmail beim Hoster soll weiter senden dürfen.
4. In Mailjet unter „SMTP-Einstellungen“ API-Schlüssel und Secret Key ablesen und in `shared/.env.local` jeder Instanz eintragen:

   ```dotenv
   MAILER_DSN="smtp://API-SCHLUESSEL:SECRET-KEY@in-v3.mailjet.com:587"
   MAILER_FROM="Rokoso <system@rokoso.de>"
   ```

   Sonderzeichen in Benutzername und Passwort URL-kodieren: `@` → `%40`, `&` → `%26`, `#` → `%23`, `/` → `%2F`, `:` → `%3A`. Ein Neustart ist nicht nötig.
5. Testmail unter `/admin/mail` schicken, auch an eine Microsoft-365-Adresse. Im Mailjet-Dashboard steht danach für jede Mail, ob sie zugestellt, abgelehnt oder als Spam markiert wurde.
6. Unter Kontoeinstellungen → Tracking das Zählen von Öffnungen und Klicks abschalten. Rokoso schickt dafür zusätzlich die Header `X-Mailjet-TrackOpen: 0` und `X-Mailjet-TrackClick: 0` mit (andere Server ignorieren sie). Sonst baut Mailjet ein Zählpixel ein und leitet Links, auch Passwort-Links, über eigene Server um.

**DKIM-Eintrag prüfen:** `nslookup -type=TXT mailjet._domainkey.<domain>` muss den ganzen Wert `k=rsa; p=…` zeigen. Steht dort nur `k=rsa`, hat das DNS-Panel den Wert am `;` abgeschnitten (Kommentarzeichen in Zonendateien). Dann den Wert in Anführungszeichen eintragen und, weil er länger als 255 Zeichen ist, auf zwei Zeichenketten aufteilen: `"k=rsa; p=…erster Teil" "zweiter Teil"`.

**Mails angenommen, aber nicht zugestellt:** Meldet `/admin/mail` „angenommen“ und erscheint die Mail trotzdem nicht in Mailjet, zeigt die API die zuletzt verarbeiteten Mails: `curl -s -u "API_KEY:SECRET_KEY" "https://api.mailjet.com/v3/REST/message?Limit=10&ShowSubject=true&Sort=ArrivedAt+DESC"` (im eigenen Terminal ausführen). Fehlen die neuen Mails dort, hält Mailjet sie zurück, etwa weil das Konto geprüft oder angehalten wird. Dann mit der Kennung aus `/admin/mail` beim Mailjet-Support nachfragen.

**DMARC-Berichte:** Den TXT-Eintrag `_dmarc.<domain>` auf `v=DMARC1; p=none; rua=mailto:dmarc@<domain>` setzen. Die großen Anbieter schicken dann täglich Berichte, wer im Namen der Domain sendet und ob es durchkommt. Wenn alles passt, auf `p=quarantine` verschärfen.

Benachrichtigungsmails haben die Header `List-Unsubscribe` und `List-Unsubscribe-Post` (Abbestellen mit einem Klick, RFC 8058). Darauf achten Gmail und Yahoo. Der signierte Link `/unsubscribe/<id>` schaltet nur die E-Mails ab und gilt nur für die aktuelle Adresse des Kontos.

## Datenschutz-Hinweise

- Rokoso liest Postfächer nur (IMAP read-only); „Papierkorb“ wirkt nur in Rokoso.
- Externe Bilder in HTML-Mails werden standardmäßig blockiert.
- Anhänge liegen außerhalb des Web-Roots und werden nur angemeldeten, berechtigten Mitgliedern ausgeliefert.
- Jede Person kann im Profil unter **Konto und Daten** ihre Daten als JSON herunterladen (Art. 15/20 DSGVO) und ihr Konto löschen (Art. 17). Beim Löschen werden persönliche Daten entfernt; Beiträge in gemeinsamen Bereichen bleiben unter „Gelöschtes Konto“ erhalten. Wer einziger Admin einer Organisation ist, muss vorher die Rolle übergeben.
- **Zwei-Faktor-Anmeldung** (TOTP-App, Ersatzcodes) kann jede Person im Profil unter **Sicherheit** einschalten; dort gibt es auch „Überall abmelden“ und das persönliche Sicherheitsprotokoll. Für Admins einer Organisation wird sie dringend empfohlen.
- **Vertraulicher Kontakt:** Betreff, Nachrichten und die optionale E-Mail-Adresse liegen verschlüsselt in der Datenbank; der Schlüssel hängt an `APP_SECRET`. **`APP_SECRET` nach dem Einrichten nie ändern** – sonst sind alle vertraulichen Gespräche unlesbar (und die Zugangscodes ungültig). Rokoso speichert dafür keine IP-Adressen und keine Uhrzeiten; die **Zugriffsprotokolle des Webservers** enthalten aber IP-Adressen – sie sollten kurz aufbewahrt bzw. gekürzt werden (beim Hoster einstellbar), wenn ihr Anonymität zusagt.
- **Forum und geschlossene Gruppen:** Gruppen des öffentlichen Forums lesen nur ihre Mitglieder; Moderation und Administration der Organisation sehen nur Name, Größe und Leitung sowie gemeldete Beiträge. Push-Benachrichtigungen aus Gruppen nennen nur Gruppe und Absender, nicht den Inhalt (sie laufen über die Push-Dienste der Browser). Private Nachrichten zwischen Forumprofilen lesen nur die Beteiligten, die Moderation nur gemeldete einzelne Nachrichten; sie sind nicht in der Suche. Archivierte Gruppen löscht `app:notify` nach zwölf Monaten mit allen Beiträgen. Wer sich im Forum anmeldet, bestätigt, mindestens 16 Jahre alt zu sein. Ergänzt das Forum samt Gruppen in der Datenschutzerklärung der Organisation.
- **KI-Agenten** (MCP unter `https://<domain>/mcp`) sind pro Organisation standardmäßig **aus**. Wer sie einschaltet, sollte das in der Datenschutzerklärung erwähnen: Was ein Agent liest, geht an den jeweiligen KI-Anbieter (z. B. Anthropic). Zugänge lassen sich im Profil widerrufen, „Überall abmelden“ beendet alle; abgelaufene Zugänge löscht `app:notify`. Ein zusätzlicher Cronjob ist nicht nötig. Damit Agenten durchkommen, muss der Webserver den `Authorization`-Header an PHP weitergeben (`public/.htaccess` erledigt das bei Apache); ein `BASIC_AUTH`-Passwortschutz gilt für `/mcp`, `/oauth/token`, `/oauth/register` und `/.well-known/` nicht.
- **Auftragsverarbeitung (Art. 28 DSGVO):** Hoster und Versanddienst verarbeiten personenbezogene Daten im Auftrag, mit beiden ist ein Vertrag zur Auftragsverarbeitung (AVV) nötig. Der Versanddienst bekommt nur die Systemmails (Bestätigungen, Passwort-Links, Benachrichtigungen); E-Mails der Organisationen laufen über deren eigene Postfächer, den AVV mit diesem E-Mail-Anbieter schließt die jeweilige Organisation. Viele Anbieter machen ihn zum Teil ihrer AGB, bei anderen muss man ihn im Kundenbereich abschließen oder anfordern – je Anbieter prüfen und mit Datum im Verarbeitungsverzeichnis festhalten. Betreibt eine Einzelperson die Installation für eine Elternvertretung, braucht es zusätzlich einen AVV zwischen Elternvertretung (Verantwortliche) und dieser Person; Hoster und Versanddienst sind dann Unterauftragsverarbeiter.
- **Öffentliche Seiten der Organisationen** haben unter `/p/<kurzname>/privacy` einen eigenen Datenschutzhinweis. Ohne eigenen Text zeigt Rokoso einen Standardtext, der zu den eingeschalteten Bausteinen und den Löschfristen der Organisation passt (`templates/public/_privacy_default.html.twig`, in allen Sprachen). Anschrift und Kontakt der Organisation kennt er nicht: Wer das Kontaktformular nicht nutzt, sollte einen eigenen Text hinterlegen.
- Für den Betrieb sind ein Impressum und eine Datenschutzerklärung der betreibenden Stelle nötig. Beides pflegt ein Plattform-Admin unter `/admin/legal` (Markdown, dort auch der optionale Begrüßungstext der Anmeldeseite, z. B. für wen die Installation ist und wie man Zugang bekommt); veröffentlicht unter `/privacy` und `/imprint`, verlinkt auf den Anmeldeseiten, im Profil und im Fuß jeder Systemmail. Leere Texte werden nicht veröffentlicht. Muster: siehe unten; es ist auf dem Stand der Version, mit der es ausgeliefert wird – nach größeren Updates mit dem eigenen Text vergleichen. Versanddienste wie Mailjet verlangen eine öffentliche Datenschutzerklärung, auf die die Mails verlinken.

## Fehlersuche

- Logs: `var/log/prod.log`, E-Mail-Abruf: `var/log/mail-sync.log`
- Abruf eines einzelnen Kontos testen: `php bin/console app:mail:sync <Konto-ID>`
- Der letzte Abruffehler eines Kontos steht auch in der Oberfläche beim E-Mail-Konto und auf „Heute“ (nur Admins).
- E-Mails der Organisation kommen nicht an: Unter **E-Mails → Gesendet** stehen an der E-Mail die Antwort des Mailservers mit seiner Warteschlangen-Kennung und die Message-ID; damit findet der Anbieter des Postfachs sie in seinem Protokoll. Nicht gesendete E-Mails liegen mit der Fehlermeldung unter „Entwürfe“ und als Fehler im Log.
- Systemmails kommen nicht an: Testmail unter `/admin/mail` (siehe „Systemmails zuverlässig zustellen“); nimmt der Server sie an, liegt es an der Zustellung (Spam-Ordner, Quarantäne bei Microsoft 365, Rückläufer im Absender-Postfach).
- Docker: `docker compose -f compose.prod.yaml logs -f app cron`

## Für Entwickler: Browser- und Barrierefreiheitstests

`composer check` deckt Code-Stil, PHPStan und die PHPUnit-Tests ab. Zusätzlich gibt es Tests in einem echten Chrome (Symfony Panther):

```bash
vendor/bin/bdi detect drivers   # passenden chromedriver nach drivers/ laden (einmalig, Chrome muss installiert sein)
composer test:browser
```

Sie prüfen Anmeldung, Befehlspalette/Tastenkürzel, Turbo-Aktionen im Posteingang sowie mit **axe-core** die wichtigsten Seiten in hellem und dunklem Design auf WCAG-2.2-AA-Verstöße (Stufe „serious“/„critical“). axe-core (MPL-2.0) wird nur zur Testzeit nach `var/` geladen und ist nicht Teil von Rokoso. Die Tests schreiben echte Daten in die Testdatenbank (`rokoso_test`). Eine Stichprobe mit einem Screenreader (NVDA) ersetzen sie nicht.

## Muster: Verzeichnis der Verarbeitungstätigkeiten (Art. 30 DSGVO)

Vorlage für die betreibende Stelle – Angaben in eckigen Klammern ergänzen. Die Verantwortung liegt bei der Stadtelternvertretung bzw. dem Träger, nicht bei den Entwicklern von Rokoso.

| Feld | Angabe |
|---|---|
| **Verantwortliche Stelle** | [Name der Stadtelternvertretung / des Trägervereins, Anschrift, Kontakt] |
| **Datenschutzbeauftragte*r** | [falls vorhanden, sonst „nicht benannt (nicht erforderlich)“] |
| **Bezeichnung** | Kollaborationsplattform „Rokoso“ für die Gremienarbeit der Elternvertretung |
| **Zwecke** | Kommunikation der Mitglieder (E-Mail-Postfach, interne Nachrichten, Forum), Organisation von Sitzungen, Beschlüssen, Abstimmungen, Terminen und Aufgaben, Ablage von Dokumenten, Kontakt zu Eltern und Institutionen, Beteiligung der Öffentlichkeit (Kontaktformular, Umfragen, Anmeldungen, Verteiler, Forum mit geschlossenen Gruppen und privaten Nachrichten, vertraulicher Kontakt, Meldung von Wahlergebnissen) |
| **Rechtsgrundlagen** | Art. 6 Abs. 1 lit. e DSGVO i. V. m. [Landesschulgesetz, § … Elternvertretung] für die Gremienarbeit; Art. 6 Abs. 1 lit. a (Einwilligung) für Verteiler-Abos, freiwillige Angaben in Umfragen, Teilnahme am Forum, vertrauliche Gespräche und Push-Benachrichtigungen; Art. 6 Abs. 1 lit. f für Sicherheitsprotokoll und Spamschutz |
| **Betroffene** | Mitglieder und Gäste der Organisation; Eltern, Lehrkräfte, Schulleitungen, Verwaltung und weitere Absender*innen von E-Mails; Teilnehmende an Umfragen, Anmeldungen, Verteilern und am Forum; gewählte Vertretungen der Einrichtungen; Personen, die sich vertraulich melden |
| **Datenkategorien** | Mitglieder: Name, E-Mail, Profilbild, Funktion/Amtszeit, Inhalte (Nachrichten, Beiträge, Kommentare, Dateien), Passkeys (nur öffentlicher Schlüssel), Zu- und Absagen, Abwesenheit, Kenntnisnahmen, Anmeldeprotokoll mit gekürzter IP und Browserkennung. Externe: Name, E-Mail-Adresse, Inhalt der Nachricht samt Anhängen, ggf. Kontaktdaten (Institution, Funktion, Telefon, Anschrift, Geburtstag, Notizen). Öffentlichkeit: Formulareingaben, ggf. Name/E-Mail; Forum: E-Mail-Adresse, Benutzername, Profil, Beiträge, private Nachrichten |
| **Besondere Kategorien (Art. 9)** | Nicht vorgesehen; in Elternanfragen, im Forum und in vertraulichen Gesprächen können jedoch Gesundheits- oder Sozialdaten von Kindern enthalten sein → sparsam weitergeben, Löschfristen nutzen |
| **Empfänger** | Mitglieder der jeweiligen Organisation (rollenbasiert, Gäste nur freigegebene Projekte); Hoster [Name, AV-Vertrag vom …]; E-Mail-Anbieter [Name, AV-Vertrag vom …]; Versanddienst für Systemmails [Name, AV-Vertrag vom …]; Push-Dienste der Browser; [KI-Anbieter, falls der Bereich „KI-Agenten“ eingeschaltet ist] |
| **Drittlandübermittlung** | Hosting in der EU: keine. Ausnahmen: Web-Push über den Push-Dienst des jeweiligen Browsers (meist USA; Inhalt Ende-zu-Ende verschlüsselt); Gravatar (USA) nur auf Knopfdruck der Person; [KI-Anbieter]; [Unterauftragnehmer des Versanddienstes, siehe dessen Liste] |
| **Löschfristen** | Papierkorb und Spam [30] Tage; Nachrichten samt Kontaktanfragen [unbegrenzt / X Jahre]; Umfrage-Antworten und Anmeldungen [2] Jahre; vertrauliche Gespräche [6] Monate nach der letzten Nachricht; bearbeitete Wahlmeldungen 30 Tage; archivierte Forengruppen 12 Monate; Sicherheitsprotokoll 1 Jahr; unbestätigte Anfragen 7 Tage; nie bestätigte Konten 30 Tage; Einladungen bis zur Annahme oder Rücknahme; Prüfwert der IP-Adresse für den Spamschutz 1 Tag; Konten auf Wunsch sofort (Inhalte in gemeinsamen Bereichen werden anonymisiert); Mitgliedschaften nach Ende der Amtszeit ohne Zugriff, [Löschung nach … ] |
| **Technische und organisatorische Maßnahmen** | HTTPS; Passwörter mit modernem Hash (bcrypt/argon2); optionale Zwei-Faktor-Anmeldung (je Organisation verpflichtend einstellbar) und Passkeys; Sperre nach wiederholten Fehlversuchen; „Überall abmelden“; Postfach-Passwörter verschlüsselt (aus `APP_SECRET`); Anhänge außerhalb des Web-Roots, Auslieferung nur nach Rechteprüfung; externe Bilder in E-Mails blockiert; Sicherheitsprotokoll; tägliche Datensicherung [Ort, Aufbewahrung]; Updates [Rhythmus] |

## Muster: Datenschutzerklärung

Vorlage zum Einfügen unter `/admin/legal` – Angaben in eckigen Klammern ergänzen, Nicht-Zutreffendes streichen. Keine Rechtsberatung; die Verantwortung liegt bei der betreibenden Stelle. Den Satz zur Auftragsverarbeitung unter „Empfänger“ erst stehen lassen, wenn die Verträge abgeschlossen sind (siehe „Datenschutz-Hinweise“).

```markdown
## Verantwortliche Stelle

[Name der Stadtelternvertretung / des Trägervereins]
[Anschrift]
E-Mail: [Kontaktadresse]
[Datenschutzbeauftragte*r: Name und Kontakt, falls benannt]

[Nur wenn die Installation auch für andere Organisationen betrieben wird: Für Konten, Anmeldung und den Betrieb der Plattform sind wir verantwortlich. Für die Inhalte, die eine Organisation in Rokoso verarbeitet – Postfach, Kontakte, Sitzungen, öffentliche Seite, Forum –, ist diese Organisation verantwortlich; wir verarbeiten sie in ihrem Auftrag.]

## Worum es geht

Rokoso ist die Arbeitsplattform der [Stadtelternvertretung …]. Mitglieder organisieren hier E-Mails, Sitzungen, Beschlüsse, Termine, Aufgaben und Dateien. Eltern erreichen die Organisationen über deren öffentliche Seiten und tauschen sich im Forum aus. Ein Konto bekommt nur, wer sich registriert oder eingeladen wird.

## Welche Daten wir verarbeiten

- **Konto:** Name, E-Mail-Adresse, Passwort (nur als Hash), optional Profilbild, Zwei-Faktor-Schlüssel und Passkeys. Von einem Passkey speichern wir nur den öffentlichen Schlüssel, seinen Namen und die letzte Nutzung; Fingerabdruck oder Gesicht bleiben auf eurem Gerät. Dazu kommen eure Einstellungen.
- **Mitarbeit:** Mitgliedschaften mit Funktion, Amtszeit und Vertretung sowie alles, was ihr in Rokoso schreibt oder hochladet. Andere Mitglieder eurer Organisation sehen auch Zu- und Absagen zu Sitzungen, eingetragene Abwesenheiten und bei Themen mit Bitte um Kenntnisnahme, wer wann bestätigt hat.
- **E-Mails der Organisation:** Die Postfächer der Organisationen werden abgerufen und für die Mitglieder angezeigt, einschließlich Absender, Inhalt und Anhängen. Bei gesendeten E-Mails speichern wir, ob der Mailserver sie angenommen hat und welche Adressen nicht erreichbar waren.
- **Kontakte und Einrichtungen:** Organisationen speichern Ansprechpersonen und gewählte Vertretungen von Schulen und Kitas, je nach Angabe mit Name, Funktion, E-Mail-Adresse, Telefon, Anschrift, Geburtstag und Notizen. Die Angaben stammen von den Personen selbst, aus E-Mails an die Organisation, aus den Einrichtungen oder deren Trägern.
- **Einladungen:** Lädt eine Organisation jemanden ein, speichern wir die angegebene E-Mail-Adresse, die vorgesehene Rolle und wer eingeladen hat.
- **Öffentliche Seiten und Formulare:** Eingaben in Kontaktformulare (auch Anhänge), Umfragen, Anmeldungen und Verteiler, bei Verteilern mit Bestätigung per E-Mail (Double-Opt-in). Einrichtungen können ihr Wahlergebnis melden, mit Name und Kontaktdaten der gewählten Vertretungen und der meldenden Person.
- **Vertraulicher Kontakt:** Nachrichten und die freiwillige E-Mail-Adresse werden verschlüsselt gespeichert; lesen können sie nur die Vertrauenspersonen der Organisation, die E-Mail-Adresse wird niemandem angezeigt. Zum Gespräch speichern wir weder IP-Adresse noch Uhrzeit, nur das Datum.
- **Forum:** Wer im Forum einer Organisation mitschreibt, legt ein Konto mit E-Mail-Adresse an (Anmeldung per Link, Mindestalter 16 Jahre) und ein Forumprofil mit Benutzername, optional Name, Selbstbeschreibung und Profilbild. Ein Profilbild von Gravatar (Automattic Inc., USA) wird nur auf Wunsch der Person einmalig abgerufen; dabei erhält Gravatar eine Prüfsumme (SHA-256) der E-Mail-Adresse und die IP-Adresse des Servers, das Bild wird danach bei uns gespeichert. Beiträge, Gefällt-mir-Angaben und das Profil sind je nach Kategorie öffentlich oder für angemeldete Forenmitglieder sichtbar, öffentliche Beiträge auch für Suchmaschinen. Beiträge in geschlossenen Gruppen lesen nur deren Mitglieder, die Moderation nur gemeldete. Lesezeichen, Lesestand und Benachrichtigungen sind nur für euch sichtbar. Private Nachrichten lesen nur die Beteiligten; die Moderation sieht eine Nachricht nur, wenn jemand sie meldet. Wer das Forum verlässt oder das Konto löscht, dessen Beiträge und Nachrichten bleiben ohne Namen stehen.
- **Sicherheitsprotokoll:** Anmeldungen und sicherheitsrelevante Änderungen mit gekürzter IP-Adresse und Kennung des Browsers (User-Agent), ein Jahr lang.
- **Schutz vor Spam und Missbrauch:** Beim Absenden öffentlicher Formulare speichern wir für etwa einen Tag einen nicht umkehrbaren Prüfwert der IP-Adresse, um massenhafte Einsendungen zu begrenzen. Das gilt auch für den vertraulichen Kontakt; mit den Einsendungen ist der Prüfwert nicht verknüpft. Aufrufe von Forenthemen zählen wir ohne Personenbezug; ein Prüfwert aus IP-Adresse und Browserkennung verhindert eine Stunde lang doppeltes Zählen.
- **Server-Logs:** Der Webserver protokolliert Zugriffe mit IP-Adresse; [Aufbewahrung beim Hoster, z. B. 7 Tage].

Ohne die Pflichtangaben in den Formularen können wir das Konto nicht anlegen oder das Anliegen nicht bearbeiten. Eine automatisierte Entscheidungsfindung oder Profilbildung findet nicht statt.

## Zwecke und Rechtsgrundlagen

- Gremienarbeit der Elternvertretung, einschließlich Kontakten und Meldung von Wahlergebnissen: Art. 6 Abs. 1 lit. e DSGVO i. V. m. [Landesschulgesetz, § …].
- Konto und Nutzung der Plattform und des Forums: Art. 6 Abs. 1 lit. b DSGVO.
- Verteiler-Abos, Angaben in öffentlichen Formularen, vertraulicher Kontakt, Forum-Mails, Push-Benachrichtigungen und Gravatar: Einwilligung, Art. 6 Abs. 1 lit. a DSGVO, jederzeit widerrufbar. Enthält eine Nachricht besonders geschützte Angaben, etwa zur Gesundheit, gilt die Einwilligung auch dafür (Art. 9 Abs. 2 lit. a DSGVO).
- Sicherheitsprotokoll und Spamschutz: berechtigtes Interesse an einem sicheren Betrieb, Art. 6 Abs. 1 lit. f DSGVO.

## E-Mails von Rokoso

Rokoso schickt nur E-Mails an Personen mit Konto bzw. auf deren eigene Anfrage:

- Bestätigung der Adresse, Anmeldelinks und Passwort zurücksetzen,
- Benachrichtigungen mit dem Namen der handelnden Person und dem Betreff, einzeln oder als tägliche bzw. wöchentliche Zusammenfassung (wöchentlich mit den nächsten Terminen, Sitzungen und Aufgaben),
- auf Wunsch eine tägliche Übersicht neuer E-Mails in den Postfächern der eigenen Organisationen (Datum, Absender, Betreff und die ersten 100 Zeichen),
- nur nach eigener Einstellung Benachrichtigungen aus den Foren mit dem Anfang des Beitrags (bis 240 Zeichen), bei privaten Nachrichten nur mit dem Benutzernamen,
- Bestätigungen zu Formularen auf den öffentlichen Seiten der Organisationen (Bestätigungslink, auf Wunsch eine Kopie der eigenen Nachricht) und beim vertraulichen Kontakt einen Hinweis ohne Inhalt, wenn eine Antwort da ist.

Einladungen verschickt Rokoso nicht selbst; sie kommen persönlich von der einladenden Person oder aus dem Postfach der jeweiligen Organisation. Benachrichtigungsmails lassen sich im Profil oder mit einem Klick in der Mail abbestellen. Wo eine Organisation das eingerichtet hat, könnt ihr auf Benachrichtigungen per E-Mail antworten; eure Antwort geht dann an das Postfach der Organisation, und Rokoso übernimmt ihren Text als Beitrag oder Kommentar. Die Mails gehen über [Versanddienst, z. B. Mailjet SAS, Paris] als Auftragsverarbeiter; Öffnungen und Klicks werden nicht gezählt.

## Cookies und Speicher im Browser

Rokoso verwendet nur Cookies und Browser-Speicher, die für den Betrieb nötig sind oder eine Einstellung speichern, die ihr selbst vornehmt. Eine Einwilligung ist dafür nicht erforderlich (§ 25 Abs. 2 Nr. 2 TDDDG). Es gibt keine Analyse-, Werbe- oder Tracking-Cookies und keine eingebundenen Inhalte Dritter; die Cookies werden nicht an andere weitergegeben.

| Name | Zweck | Speicherdauer |
|---|---|---|
| `PHPSESSID` | Sitzung: hält euch nach der Anmeldung angemeldet, auch beim Absenden von Formularen | bis zum Schließen des Browsers bzw. zur Abmeldung |
| `REMEMBERME` | nur wenn ihr „Angemeldet bleiben“ wählt | 30 Tage, „Überall abmelden“ macht es ungültig |
| `__Host-csrf-token_…` | Schutz vor gefälschten Formularen (CSRF) | wird nach dem Absenden gelöscht |
| `locale` | von euch gewählte Sprache der öffentlichen Seiten, des Forums und der Anmeldung | 1 Jahr |
| `public_theme` | von euch gewähltes helles oder dunkles Farbschema der öffentlichen Seiten | 1 Jahr |
| `nav_collapsed` | ob die Navigation eingeklappt ist | 1 Jahr |
| `panel_…` | von euch eingestellte Spaltenbreite je Seite | 1 Jahr |
| `today_org` | auf „Heute“ gewählte Organisation, wenn ihr mehreren angehört | 1 Jahr |

Außerdem nutzt Rokoso den Speicher eures Browsers:

- **Formular-Sicherung (Local Storage):** Was ihr in ein Formular schreibt, wird bis zum Absenden auf eurem Gerät zwischengespeichert, damit nichts verloren geht. Die Sicherung wird beim Absenden gelöscht und verfällt nach 7 Tagen. In den Formularen der öffentlichen Seiten und beim vertraulichen Kontakt ist sie abgeschaltet.
- **Entwürfe im Forum (Local Storage):** Eine angefangene Antwort bleibt auf eurem Gerät, bis ihr sie abschickt oder verwerft.
- **Editor (Local Storage):** ob ihr mit formatiertem Text oder mit Markdown schreibt.
- **Sitzungsspeicher (Session Storage):** merkt sich kurzzeitig, welches Suchfeld den Fokus hatte; wird beim Schließen des Tabs gelöscht.
- **App-Cache:** Der Browser legt eine Offline-Seite, das App-Symbol und feste Programmdateien ab, damit Rokoso schneller lädt und sich als App installieren lässt – keine Inhalte.

Ihr könnt Cookies und Browser-Speicher jederzeit in den Einstellungen eures Browsers löschen; danach müsst ihr euch neu anmelden.

## Push-Benachrichtigungen

Wer Push-Benachrichtigungen einschaltet, bekommt sie über den Push-Dienst des eigenen Browsers (z. B. Google, Mozilla, Apple). Wir speichern dafür die Adresse, die der Push-Dienst eurem Gerät gibt. Übertragen werden der kurze Text der Benachrichtigung (z. B. wer geschrieben hat und der Betreff), der Link und die Zahl der ungelesenen Benachrichtigungen, bei neuen E-Mails auf Wunsch auch Absender und Betreff. Der Inhalt ist Ende-zu-Ende verschlüsselt: Der Push-Dienst erfährt nur, dass und wann euer Gerät eine Nachricht bekommt. Bei Beiträgen in geschlossenen Gruppen des Forums enthält die Benachrichtigung nur den Namen der Gruppe und wer geschrieben hat, bei privaten Nachrichten nur, wer geschrieben hat. Welche Benachrichtigungen kommen, stellt ihr im Profil ein; dort oder im Browser schaltet ihr sie auch wieder ab.

## KI-Agenten

[Streichen, wenn keine Organisation den Bereich eingeschaltet hat.] Eine Organisation kann erlauben, dass Mitglieder einen KI-Assistenten (z. B. Claude von Anthropic, USA) mit Rokoso verbinden. Das ist standardmäßig aus. Der Assistent sieht höchstens, was das Mitglied selbst sieht, und nur die Bereiche, die es freigibt; was er liest, geht an den Anbieter des KI-Dienstes. Was er anlegt, ist in Rokoso gekennzeichnet; E-Mails verschicken oder etwas endgültig löschen kann er nicht. Mitglieder können den Zugang jederzeit im Profil widerrufen.

## Empfänger

Inhalte sehen nur die Mitglieder der jeweiligen Organisation, je nach Rolle; Gäste nur freigegebene Projekte. Öffentlich sind nur Inhalte, die eine Organisation auf ihrer öffentlichen Seite zeigt, öffentliche Beiträge im Forum und Dateien, für die jemand einen Freigabelink erstellt hat (für alle, die den Link kennen, bis er abläuft). Mit einem Kalender-Abo ruft das Kalenderprogramm eurer Wahl eure Termine über einen geheimen Link ab.

Technische Dienstleister: [Hoster, Sitz] für den Betrieb der Plattform und [Versanddienst, Sitz] nur für die Systemmails von Rokoso (siehe „E-Mails von Rokoso“); mit beiden besteht ein Vertrag zur Auftragsverarbeitung nach Art. 28 DSGVO. Die E-Mails der Elternvertretungen selbst – Korrespondenz, Antworten, Rundschreiben, Sitzungs- und Termineinladungen – laufen nicht über den Versanddienst, sondern über deren eigene Postfächer bei [E-Mail-Anbieter der Organisation]; Rokoso ruft sie dort ab und versendet über deren Postausgangsserver.

Die Plattform wird in [Deutschland / der EU] betrieben. Daten gelangen nur in diesen Fällen in Länder außerhalb der EU: über den Push-Dienst eures Browsers, wenn ihr Push einschaltet; an Gravatar, wenn ihr euer Bild von dort übernehmt[; an den Anbieter eines KI-Assistenten, wenn ein Mitglied ihn verbindet][; an Unterauftragnehmer des Versanddienstes in den USA, z. B. für dessen Kundensupport, auf Grundlage von … (Angemessenheitsbeschluss / Standardvertragsklauseln)].

## Speicherdauer

| Daten | Löschung |
|---|---|
| Konto | jederzeit selbst im Profil; Beiträge in gemeinsamen Bereichen bleiben unter „Gelöschtes Konto“ erhalten |
| E-Mails, interne Nachrichten und Kontaktanfragen | nach der Frist der jeweiligen Organisation [unbegrenzt / X Jahre]; Papierkorb und Spam nach [30] Tagen |
| Umfrage-Antworten und Anmeldungen zu Veranstaltungen | nach [2] Jahren |
| Registrierungen, deren E-Mail-Adresse nie bestätigt wurde | nach 30 Tagen |
| Einladungen (E-Mail-Adresse und Rolle) | gelten 14 Tage; sie bleiben gespeichert, bis jemand sie annimmt oder die Organisation sie zurückzieht |
| Unbestätigte Anfragen über öffentliche Formulare | nach 7 Tagen |
| Verteiler | Austragen jederzeit; den Kontakteintrag löscht die Organisation auf Wunsch |
| Vertrauliche Gespräche | [6] Monate nach der letzten Nachricht |
| Gemeldete Wahlergebnisse | 30 Tage nach der Bearbeitung; übernommene Kontaktdaten, solange das Amt besteht und die Organisation sie braucht |
| Gruppen im Forum | zwölf Monate nach dem Archivieren |
| Sicherheitsprotokoll | nach einem Jahr |
| Datensicherungen | werden nach [Zeitraum] überschrieben |

Die Fristen für Nachrichten, Papierkorb, Umfragen, Anmeldungen und vertrauliche Gespräche legt jede Organisation in ihren Einstellungen fest. E-Mails liegen zusätzlich im Postfach beim E-Mail-Anbieter der Organisation; dort löscht Rokoso nichts.

## Eure Rechte

Ihr habt das Recht auf Auskunft, Berichtigung, Löschung, Einschränkung der Verarbeitung, Datenübertragbarkeit und Widerspruch sowie auf Widerruf einer Einwilligung (der Widerruf gilt für die Zukunft). Im Profil unter „Konto und Daten“ könnt ihr eure Daten herunterladen und das Konto löschen. Außerdem könnt ihr euch bei einer Datenschutz-Aufsichtsbehörde beschweren, z. B. [Landesbeauftragte*r für den Datenschutz …].
```
