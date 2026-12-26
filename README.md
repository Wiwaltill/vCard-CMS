# Digital vCard CMS

Für die zusätzliche SAML-Anmeldung und die verbindliche SSO-Pflicht bei aktiver Kopplung gilt der [zentrale SAML-Leitfaden](https://github.com/Wiwaltill/sso/blob/main/integrations/saml.md). Zuerst das Portal mit PHP 8.3+ aktualisieren, anschließend dieses Tool (PHP 8.2+, OpenSSL, DOM, zlib, cURL). Bestehende Kontenzuordnungen und Rollen bleiben erhalten. Lokale Passwortanmeldungen und `local=1` sind bei aktiver Kopplung gesperrt; ohne aktive Kopplung bleibt die lokale Anmeldung verfügbar. Ein Portalausfall aktiviert keinen lokalen Zugang.

**Digitale Visitenkarten für dein Team – mit eigenem Branding und ohne Datenbank.**

Ein kleines PHP-CMS mit Adminbereich, Kontaktkarten, vCard-Downloads und QR-Codes. Kontakte und Einstellungen werden als JSON gespeichert; die Einrichtung erfolgt über einen Installationsassistenten.

[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)
[![GitHub release](https://img.shields.io/github/v/release/Wiwaltill/vCard-CMS)](https://github.com/Wiwaltill/vCard-CMS/releases)

[Installation](#installation) · [Verwendung](#verwendung) · [REST API](#rest-api) · [Backups & Updates](#backups--updates) · [Wartung & Papierkorb](#wartung-und-papierkorb) · [Betrieb & Sicherheit](#betrieb--sicherheit) · [Tests](#tests)

## Leitfäden für Entwicklung und Portal-Integration

Für neue Integrationen, die gemeinsame Oberfläche und beauftragte Fremdagenten gelten die zentralen Leitfäden des Produktionsportals:

- [Verbindliche Agentenübergabe und Abnahme](https://github.com/Wiwaltill/sso/blob/main/integrations/AGENT-HANDOFF.md)
- [Integrationsleitfaden](https://github.com/Wiwaltill/sso/blob/main/integrations/README.md)
- [Dienste-Menüs: Layout, Bootstrap-Beispiel und Browser-Abnahme](https://github.com/Wiwaltill/sso/blob/main/integrations/header-menus.md)
- [API-Vertrag v1](https://github.com/Wiwaltill/sso/blob/main/integrations/portal-api-v1.md)

Sie enthalten die verbindlichen Vorgaben zu SSO, Freigaben, Gestaltung, Dienste-Menüs, mobiler Bedienung, Footer, Updater und Abnahme. Vor Änderungen den aktuellen Stand lesen und mit dem Code abgleichen.

## Funktionen

| Bereich | Möglichkeiten |
| --- | --- |
| Kontaktkarten | Responsive Karten, Profilbilder, Position und konfigurierbare Kontaktfelder |
| Teilen | Download als `.vcf`, lokal erzeugte QR-Codes als PNG oder SVG |
| Branding | Firmenname, Logo, Akzentfarbe und Links zu Impressum und Datenschutz |
| Darstellung | Themes **Classic**, **Minimal** und **Glass**; heller, dunkler oder systemabhängiger Modus |
| Sprache | Deutsch und Englisch, automatische Browser-Erkennung und Sprachwahl auf Kontaktkarten |
| Verwaltung | Kontakte suchen, nach Position filtern, seitenweise anzeigen und mit Live-Vorschau bearbeiten |
| Bilder | Verkleinerung im Browser für neue Uploads und bestehende Bilder; serverseitig geprüfte WebP-Ausgabe |
| Datenaustausch | CSV-Import und -Export sowie REST API zum Lesen und Schreiben von Kontakten |
| Wartung | Server-Check, Bildoptimierung mit vorherigem Backup und fortsetzbarem Fortschritt, Kontakt-Papierkorb |
| Datensicherung | ZIP-Backups mit Konfiguration, Kontakten und Uploads; Download und Wiederherstellung im Adminbereich |
| PWA | Web-App-Manifest und Service Worker zum Hinzufügen auf den Homescreen; Unterstützung abhängig von Browser und Gerät |

## Installation

### Voraussetzungen

- PHP **8.2 oder neuer** (empfohlen: **8.4**); für den Betrieb eine gepflegte PHP-Version einsetzen.
- Apache mit `mod_rewrite` und erlaubten `.htaccess`-Regeln, beispielsweise `AllowOverride All` für `public/`.
- PHP-Erweiterungen **fileinfo**, **gd** mit JPEG-, PNG- und WebP-Unterstützung, **mbstring** und **zip** (`ZipArchive`).
- **exif** wird zusätzlich für die Ausrichtung von JPEGs bei der direkten serverseitigen Verarbeitung empfohlen. Browser-vorbereitete Bilder benötigen keine EXIF-Verarbeitung in PHP.
- Für Live-Vorschau, Bildverkleinerung, Bildmigration und Änderungswarnungen einen aktuellen Browser mit aktiviertem JavaScript verwenden.
- Für browser-vorbereitete Bilder werden **128 MB PHP-Speicher oder mehr** empfohlen; Upload und Migration wurden mit **192 MB** und einem JPEG mit 24 Megapixeln geprüft. Das ist keine Garantie für die direkte Verarbeitung großer Originale in PHP.
- Schreibzugriff des PHP-Prozesses auf `data/` und `public/uploads/`.
- HTTPS für den produktiven Betrieb und die Service-Worker-Funktion.

Es sind weder eine Datenbank noch ein Node.js-Build oder eine Composer-Installation erforderlich. Die Bibliotheken für die lokale QR-Erzeugung sind mit ihren Lizenzen im Repository enthalten.

### 1. Projekt bereitstellen

```bash
git clone https://github.com/Wiwaltill/vCard-CMS.git
cd vCard-CMS
```

Alternativ das Repository herunterladen und auf den Server kopieren. Auch versteckte Dateien wie `public/.htaccess` müssen mit übertragen werden.

### 2. Webroot konfigurieren

Den **DocumentRoot auf `public/`** setzen. `data/` liegt außerhalb des öffentlich erreichbaren Verzeichnisses und enthält später auch Passwort-Hash und API-Token. Die zusätzliche `data/.htaccess` sperrt unter Apache direkte Zugriffe, sofern `.htaccess`-Regeln aktiviert sind.

```text
vCard-CMS/
├── data/                    # Private Konfiguration und Kontakte
│   ├── config.sample.json
│   ├── contacts.sample.json
│   └── backups/             # Wird bei der ersten Sicherung angelegt
├── public/                  # DocumentRoot des Webservers
│   ├── .htaccess            # URL-Rewriting
│   ├── admin/               # Verwaltung
│   ├── assets/              # Statische Assets
│   ├── includes/            # Gemeinsame PHP-Funktionen und Layout
│   ├── uploads/             # Öffentlich erreichbare Bilder
│   ├── api.php
│   ├── card.php
│   └── install.php
└── README.md
```

Die Anwendung verwendet absolute URL-Pfade wie `/admin` und `/uploads`. Für die Installation eine eigene Domain oder Subdomain verwenden; Unterverzeichnis-Hosting benötigt Anpassungen am Code und am Routing.

### 3. Schreibrechte einrichten

`data/` und `public/uploads/` für den PHP-Prozess beschreibbar machen. `data/backups/` wird automatisch angelegt. Eigentümer und Rechte passend zum Hosting einrichten; pauschale `777`-Rechte sind nicht erforderlich.

### 4. Assistent aufrufen

`https://cards.example.org/install` öffnen und Firmenangaben, E-Mail-Konfiguration sowie einen eigenen Admin-Benutzernamen und ein Passwort festlegen. Der Assistent verlangt mindestens acht Passwortzeichen und startet mit einer leeren Kontaktliste.

**Es gibt keinen vorgesehenen Standard-Login nach der Installation.** Anschließend mit den selbst vergebenen Zugangsdaten unter `/admin/login` anmelden.

## Verwendung

1. Unter `/admin` einen Kontakt anlegen und Kontaktinformationen sowie ein Profilbild hinterlegen.
2. Unter `/admin/datatypes` weitere Felder und ihre Reihenfolge konfigurieren.
3. Unter `/admin/settings` Branding, Sprache, Theme und Darstellung einstellen.
4. Die Kontaktkarte über ihre ID teilen oder den QR-Code herunterladen.

Die Kontaktverwaltung bietet Suche, Positionsfilter und 20, 50 oder 100 Einträge pro Seite. Beim Anlegen und Bearbeiten zeigt die Live-Vorschau die Karte samt ausgewähltem Foto; gespeichert wird erst beim Absenden. Interne Kontakt-IDs und SSO-Zuordnungen bleiben beim Umbenennen erhalten. Die öffentliche Hauptadresse folgt den neuen Initialen; alte Adressen leiten direkt auf die aktuelle weiter (HTTP 308), sodass bereits gedruckte QR-Codes weiter funktionieren. Bei belegten Kürzeln wird ein Zahlenzusatz verwendet. Alte Adressen bleiben auch nach endgültigem Löschen für andere Kontakte gesperrt. Links verwenden automatisch die Domain des aktuellen Aufrufs.

### Fotos und Logos

Beim Auswählen eines Fotos verkleinert der Browser es vor dem Upload. Profilbilder werden auf höchstens **768 Pixel**, Firmenlogos auf **1200 Pixel** Kantenlänge begrenzt; kleine Bilder werden nicht vergrößert. Die Anzeige „Für den Upload vorbereitet“ bestätigt die Vorbereitung. Wird währenddessen gespeichert, wartet das Formular auf die Verarbeitung.

PHP prüft das vorbereitete Bild erneut und speichert es als WebP. Die optimierte Datei enthält keine ursprünglichen EXIF-Metadaten. Der Browser berücksichtigt beim Dekodieren die JPEG-Ausrichtung; bei direkter PHP-Verarbeitung übernimmt dies die EXIF-Erweiterung.

Scheitert die Vorbereitung im Browser, bleibt der ursprüngliche Upload ausgewählt und wird beim Speichern serverseitig geprüft. Scheitert auch die Optimierung eines gültigen Uploads, wird das Originalformat gespeichert. In diesem Fall bleiben ursprüngliche Metadaten erhalten und der Adminbereich zeigt die Ursache unter **Fehlerdetails**. Bestehende Bilder werden erst durch einen neuen Upload oder die Wartungsaktion verändert.

Das Original muss PNG, JPEG oder WebP sein, höchstens **5 MB**, **8192 Pixel pro Seite** und **25 Millionen Pixel insgesamt**. Die PHP-Uploadlimits müssen die tatsächlich gesendete Datei zulassen; für den Original-Fallback mindestens `upload_max_filesize = 5M` und `post_max_size = 6M` vorsehen. Für Backup-Restore sind entsprechend höhere Limits nötig.

| URL | Zweck |
| --- | --- |
| `/admin` | Kontaktverwaltung |
| `/admin/settings` | Einstellungen und Server-Check |
| `/admin/maintenance` | Bestehende Bilder optimieren |
| `/admin/trash` | Gelöschte Kontakte wiederherstellen oder endgültig löschen |
| `/{id}` | Öffentliche Kontaktkarte |
| `/{id}/vcard` | Kontakt als `.vcf` herunterladen |
| `/qr/{id}/png` | QR-Code als PNG anzeigen; mit `?download=1` herunterladen |
| `/qr/{id}/svg` | QR-Code als SVG anzeigen; mit `?download=1` herunterladen |
| `/admin/import_export` | CSV-Import und -Export |
| `/admin/backup` | ZIP-Backups verwalten |
| `/admin/api` | API aktivieren und Token neu erzeugen |

Die Startseite `/` leitet nach der Installation an die konfigurierte Ziel-URL weiter, sofern eine hinterlegt ist. Sie zeigt keine öffentliche Kontaktliste.

### CSV-Import

Am besten zunächst einen CSV-Export als Vorlage herunterladen. Das Trennzeichen ist ein **Semikolon**; die Spalten umfassen auch die konfigurierten Datentypen. Vorhandene Kontakte werden anhand der Spalte `id` aktualisiert. Vor größeren Importen ein Backup erstellen.

### Dauerhafte QR-Ziele

Umbenennen und Bearbeiten verändern die Kontakt-ID nicht. Im Papierkorb liefern Karte und QR-Endpunkte `404`; beim Wiederherstellen funktionieren dieselben Links wieder. Nach endgültigem Löschen bleiben nur ID und Löschmarkierungen gespeichert. Diese ID wird weder automatisch noch per API oder CSV erneut vergeben; alte QR-Codes können dadurch nicht versehentlich auf andere Personen zeigen. ZIP-Backups enthalten die Reservierungen. Beim Einspielen älterer Backups bleiben vorhandene endgültig gelöschte IDs reserviert, sofern das Backup den ursprünglichen Kontakt nicht ausdrücklich wiederherstellt. Bereits vor diesem Update vollständig entfernte IDs lassen sich ohne alte Backups nicht nachträglich ermitteln.

Gedruckte QR-Codes enthalten eine vollständige URL. Bei einem Domainwechsel muss die bisherige Domain weiter auf die entsprechenden Karten umleiten. Die Tests prüfen Umbenennen, Papierkorb, Wiederherstellen, endgültiges Löschen, ID-Reservierung und Backup-Wiederherstellung bei unveränderter Domain.

## Anmeldung über dein Produktionsportal (SSO)

Unter **System → Einstellungen → SSO-Kopplung** wird die eigene **Portal-API v1** eingerichtet, wie bei Stromplaner und Production Cloud. Es handelt sich nicht um OIDC. Der lokale Administrator-Login ist bei aktiver Kopplung gesperrt; Kontaktkarten, vCards und QR-Codes bleiben öffentlich. PHP 8.2+, cURL und HTTPS sind erforderlich. Bei einem Reverse Proxy muss die vertrauenswürdige Serverkonfiguration HTTPS korrekt an PHP melden; beliebige Forwarded-Header werden nicht als Nachweis akzeptiert.

1. Im SSO unter **System → Dienste koppeln** einen Dienst mit der Startadresse der vCard-Installation anlegen. Die Rücksprungadresse ist **`https://cards.example.org/portal-login`**; die Anwendung zeigt die genaue Adresse an.
2. Unter **Team → Freigegebene Konten** die gewünschten Portalkonten für diesen Dienst freigeben.
3. Portal-Adresse, Dienst-ID und Kopplungsschlüssel in der vCard-Oberfläche eintragen und **Verbindung prüfen und speichern** wählen. Discovery, Issuer, Endpunkte und die hinterlegte Rücksprungadresse werden geprüft. Die erste Kopplung ist noch deaktiviert.
4. Unter **Team** in der aktualisierten Kontoliste die Rollen **Admin** oder **Nutzer** ausdrücklich zuordnen; für Nutzer eine vorhandene vCard auswählen oder automatisch einen SSO-Entwurf anlegen lassen. Anschließend unter **System → Einstellungen → SSO-Kopplung** die Portalanmeldung aktivieren. Eine Freigabe im Portal allein vergibt keine Administratorrechte. Admin hat vollständigen Zugriff. Nutzer wird direkt zur zugeordneten vCard geführt und darf nur diese bearbeiten, einschließlich Foto und Vorschau. Einstellungen, Teamverwaltung, Kontakt-Neuanlage, Kontaktlöschung, Papierkorb, API-Verwaltung, Im-/Export, Backups, Wartung und Updater sind für Nutzer serverseitig gesperrt. Neue Freigaben erhalten wie unten beschrieben automatisch einen Entwurf; bestehende Kontakte werden niemals anhand von Namen verknüpft.
5. Auf der Loginseite **Mit dem Produktionsportal anmelden** wählen oder die Anwendung über das Portal öffnen. Bei einem anderen Portal oder einer anderen Dienst-ID müssen die Konten erneut zugeordnet werden.

Die aktualisierte SSO-API liefert in der authentifizierten Kontoliste `is_admin` (0/1). Ein aktives, für das CMS freigegebenes SSO-Administratorkonto erhält damit automatisch vollständige CMS-Adminrechte, unabhängig von seiner lokalen Nutzerzuordnung. Unter Team wird es als **SSO-Admin** markiert. Die auswählbare lokale Rolle gilt, wenn die SSO-Adminrolle wieder entfällt; eine geerbte Adminrolle wird beim Speichern nicht automatisch zu einer dauerhaften lokalen Adminrolle. Der Abgleich erfolgt beim Login, beim manuellen/automatischen Kontenabgleich und spätestens bei der nächsten Sitzungsprüfung nach 60 Sekunden. Rollenänderungen erfordern eine erneute Anmeldung. Nach Entzug der SSO-Adminrolle gelten die lokal zugeordneten Rechte; eine ausdrücklich lokal vergebene Adminrolle bleibt bestehen. Fehlt das neue Feld bei einem älteren SSO, gelten ausschließlich die bisherigen lokalen Zuordnungen. **SSO und CMS müssen beide aktualisiert werden.**

Bestehende Administrator-Zuordnungen aus älteren Versionen bleiben als Rolle Admin erhalten. Das gilt auch bei teilweise migrierten Rollenlisten. Automatische Abgleiche ändern keine bestehende Rolle; im Rollenformular kann ein SSO-Admin sich die eigenen Adminrechte nicht entziehen. Wird eine Sitzung durch Konfigurationsänderungen ungültig, folgt eine erneute Anmeldung statt einer Anzeige als Nutzer. Falls eine falsche Nutzerrolle gespeichert wurde: mit einem freigegebenen SSO-Admin anmelden und die Zuordnung unter Team korrigieren. Unter **Team** kannst du Rollen und Karten ändern. Die vCard-Auswahl bleibt auch bei Admin aktiv; eine persönliche Kartenzuordnung bleibt beim Rollenwechsel erhalten und schränkt Adminrechte nicht ein. Eine Nutzerrolle ohne ausgewählte vorhandene vCard erhält automatisch einen eigenen SSO-Entwurf. Explizit ausgewählte ungültige oder gelöschte Karten werden abgelehnt. Wird eine zugeordnete Karte später in den Papierkorb verschoben oder endgültig gelöscht, erhält der Nutzer keinen Zugriff auf eine andere Karte; nach Wiederherstellung derselben ID funktioniert die Zuordnung wieder. Rollen- und Kartenzuordnungen werden mit den Einstellungen gesichert und bei Code-Updates erhalten. Der lokale Administrator bleibt gespeichert und ist nur ohne aktive Kopplung verfügbar.

**System** führt direkt zu den Einstellungen. Oben stehen Übersichtsbuttons für die Systembereiche und Sprungbuttons zu den einzelnen Einstellungsabschnitten bereit. Die SSO-Kopplung und Designübernahme werden dort separat gespeichert; bestehende Rollen und Kartenzuordnungen bleiben dabei erhalten. Ungespeicherte Eingaben oder ausgewählte Dateien im lokalen Einstellungsformular bleiben beim Speichern der Kopplung bestehen. **Team** enthält die Rollen- und Kartenzuordnung.

Der Adminbereich folgt der Gestaltung von Stromplaner und Production Cloud: einzeiliges Firmenlogo mit Firmenname und App-Name, schlichte Navigationslinks sowie System, Dienste, Darstellung, Profil und eine separate Abmeldung. Auf kleinen Bildschirmen klappt die gesamte Navigation gemeinsam auf. Nutzer sehen „Meine vCard“, Admins zusätzlich Kontakte, Team und System. GitHub und der nur für Admins sichtbare Updater bleiben im Footer. Formulare, Listen, Farben und Hell-/Dunkel-Darstellung verwenden dieselben Designwerte. Öffentliche Kontaktkarten behalten ihre auf das Teilen ausgelegte Oberfläche.

### Automatische SSO-Entwürfe

Neu im Portal für diesen Dienst freigegebene Konten werden beim nächsten Abgleich automatisch als **Nutzer** mit einer eigenen **vCard als Entwurf** angelegt. Der Abgleich läuft bei einem Admin-Aufruf der Übersicht oder Portal-Einstellungen frühestens nach 60 Sekunden erneut sowie immer beim ersten SSO-Login. Unter **Portal verbinden → Freigaben jetzt abgleichen** kann ein Admin ihn sofort starten. Ohne laufende Anwendung gibt es keinen Push vom Portal; für einen unabhängigen Hosting-Cronjob kann beispielsweise jede Minute `php /PFAD/ZU/vCard-CMS/scripts/sync_portal_accounts.php` ausgeführt werden. Dafür muss PHP-CLI mit cURL verfügbar sein. Der Job verwendet dieselbe Speichersperre wie die Webanwendung.

Die erweiterte Konten-API des SSO liefert Anzeigename, Benutzername, strukturierte Vor-/Nachnamen und E-Mail. Ein vorhandenes Profilbild wird einmalig über den authentifizierten Profil-Endpunkt abgerufen und als eigenständiges Mitarbeiterfoto in den Entwurf kopiert. Der Abruf prüft Portal, Dienst-ID, Konto-ID, Bildinhalt, MIME-Typ und Größenlimits (5 MiB, 8192 Pixel pro Seite, 25 Megapixel); er benötigt keinen Bilddecoder und passt damit auch zu einem PHP-Limit von 192M. Das SSO muss dafür ebenfalls aktualisiert werden. Bestehende Kopplungen funktionieren ohne erneute Einrichtung. Ein Bildabruf-Fehler unterbricht die Anlage, sodass ein späterer Abgleich sie vollständig wiederholen kann.

Fehlende Angaben bleiben leer; es wird keine E-Mail-Adresse erfunden. Ohne strukturierte Namen wird der Anzeigename beim ersten Leerzeichen aufgeteilt und sollte geprüft werden. Telefon und Position werden nur übernommen, falls die API sie bereitstellt. Bestehende Entwürfe und veröffentlichte Karten werden nicht nachträglich überschrieben. Das private SSO-Profilbild im Kontomenü bleibt unabhängig von der kopierten Mitarbeiterfoto-Datei.

Die Zuordnung erfolgt dauerhaft über Portal-Issuer und Konto-ID, niemals über gleiche Namen. Ein erneuter Login oder Abgleich erzeugt keine zweite Karte und überschreibt keine bearbeiteten Inhalte. Bestehende manuelle Kartenzuordnungen bleiben bestehen. „Kein Zugang“ blockiert eine spätere automatische Anlage dieses Kontos weiterhin; auch ein Freigabeentzug löscht bestehende Karten nicht automatisch. Vorhandene, bereits bekannte Konten ohne Zuordnung werden bei einem Upgrade nicht nachträglich freigeschaltet.

Entwürfe sind für Admins und den zugeordneten Nutzer bearbeitbar. Öffentliche Karten, vCard-Downloads, QR-Endpunkte und kontaktbezogene PWA-Manifeste liefern bis zur Veröffentlichung `404`. Der zugeordnete **Nutzer** darf seine eigene Karte unter **Veröffentlichung** veröffentlichen und jederzeit wieder auf **Entwurf** setzen. **Admins** dürfen das für alle Karten. Andere Karten bleiben für Nutzer serverseitig gesperrt. Bestehende Karten ohne Entwurfsmarkierung bleiben veröffentlicht. Die administrative API und CSV-Exporte bleiben zugriffsgeschützt und enthalten auch Entwürfe; ZIP-Backups erhalten den Entwurfsstatus und die Zuordnung.

Der Kopplungsschlüssel bleibt serverseitig in der privaten `data/config.json` und wird weder in URLs noch als Formularwert ausgegeben. Ein leeres Schlüsselfeld behält bei gleicher Kopplung den bisherigen Schlüssel; Schlüsselrotation ist über die Oberfläche möglich. Bestehende ZIP-Backups sichern die Verbindung mit und sind entsprechend vertraulich. Updates erhalten sie wie die übrigen Einstellungen.

Die Anmeldung verwendet einmalige Codes, unabhängige Zustände für parallele Anmeldevorgänge und einen serverseitigen Verifier mit SHA-256-Challenge. Zustände verfallen nach zehn Minuten; beim Anmelden wird die Sitzungs-ID erneuert. Konten werden über `(Issuer, sub)` erkannt, nicht über ihren Anzeigenamen. SSO-Sitzungen gelten höchstens acht Stunden; Portal-Freigaben werden beim nächsten Admin-Aufruf spätestens nach 60 Sekunden erneut bestätigt. Bei Freigabeentzug, deaktiviertem Konto oder Portal-Ausfall wird die SSO-Sitzung nicht weiter zugelassen. Änderungen an Schlüssel, Rollen oder Kartenzuordnungen und das Abschalten der Kopplung verwerfen die zugehörigen SSO-Sitzungen. Abmelden beendet nur diese Anwendungssitzung, nicht die zentrale Portalsitzung. Der lokale Login funktioniert auch bei Portal-Ausfall. Mit **Logo, Firmenname und Farben vom Portal übernehmen** wird der Firmenauftritt in Adminbereich, Login, öffentlichen Karten und PWA angewendet. Hauptfarbe, Headerfarbe und Hell-/Dunkel-Präferenz werden geprüft; lokale Einstellungen bleiben als Rückfall erhalten. Das Logo wird ohne Kopplungsschlüssel über HTTPS von derselben Portalinstanz geladen, als PNG/JPEG/WebP geprüft und lokal gespeichert. Das bestätigte Design wird alle fünf Minuten aktualisiert; bei Abruffehlern bleibt der zuletzt gültige Stand erhalten. Ausschalten der Übernahme stellt den lokalen Firmenauftritt wieder her.

Das **Dienste**-Menü im Adminbereich lädt ausschließlich die für das angemeldete Portalkonto freigegebenen Dienste. Sein kurzlebiges Ticket bleibt serverseitig; die Liste wird maximal 60 Sekunden zwischengespeichert. Bei Ablauf oder Ablehnung des Tickets wird zur erneuten Portalanmeldung aufgefordert; bei Ausfällen werden keine veralteten Links als aktuelle Freigaben angezeigt. Nach diesem Update die Portalverbindung einmal erneut speichern und neu über das Portal anmelden, damit Discovery-Endpunkt und Ticket verfügbar sind. Das eigene SSO-Profilbild erscheint neben dem Namen im Adminbereich. Es wird über den Avatar-Endpunkt mit dem serverseitigen Ticket geladen, für fünf Minuten privat zwischengespeichert und nur über eine authentifizierte Route ausgeliefert. Fehlende, abgelaufene oder ungültige Bilder führen zum neutralen Kontosymbol. Beim Abmelden wird der eigene Bildcache gelöscht; alte Cachedateien werden beim nächsten erfolgreichen Abruf nach acht Stunden entfernt. Mitarbeiterfotos und öffentliche Kontaktkarten werden dadurch nicht verändert. Nach dem Update die Portalverbindung erneut speichern, damit der Avatar-Endpunkt aus der Discovery übernommen wird.

## REST API

Die API lässt sich unter `/admin/api` aktivieren. Ein zufälliger Token wird bei der Installation erzeugt; leere Tokens und der bekannte Platzhalter aus älteren Installationen werden automatisch ersetzt. Über **„Token neu erzeugen“** lässt er sich jederzeit wechseln.

Den Token über den Header `X-API-Token` übergeben:

```bash
curl --header "X-API-Token: DEIN_API_TOKEN" \
  https://cards.example.org/api/contacts
```

| Methode | Endpoint | Funktion |
| --- | --- | --- |
| `GET` | `/api/contacts` | Alle aktiven Kontakte abrufen |
| `GET` | `/api/contacts/{id}` | Einzelnen Kontakt abrufen |
| `POST` | `/api/contacts` | Kontakt erstellen |
| `PUT` | `/api/contacts/{id}` | Kontaktfelder aktualisieren |
| `DELETE` | `/api/contacts/{id}` | Kontakt in den Papierkorb verschieben |

Beispiel zum Anlegen eines Kontakts:

```bash
curl --request POST \
  --header "X-API-Token: DEIN_API_TOKEN" \
  --header "Content-Type: application/json" \
  --data '{"vorname":"Erika","nachname":"Mustermann","position":"Design"}' \
  https://cards.example.org/api/contacts
```

Ohne `id` erzeugt die Anwendung eine ID. `PUT` führt übergebene Felder mit dem bestehenden Kontakt zusammen. Die API antwortet mit JSON; typische Statuscodes sind `201` beim Anlegen, `401` bei ungültigem Token, `403` bei deaktivierter API und `404` bei unbekanntem Kontakt.

API und öffentliche Kartenrouten akzeptieren IDs aus zwei bis 20 Kleinbuchstaben oder Ziffern. Schreibanfragen erwarten ein JSON-Objekt mit höchstens 1 MB. Fehlerhaftes JSON liefert `400`, ungültige Felder oder IDs `422` und eine bereits vergebene oder durch einen gelöschten Kontakt reservierte ID `409`. Die API bietet keine Aktion zum Leeren des Papierkorbs; Wiederherstellung und endgültiges Löschen erfolgen im Adminbereich. Tokens ausschließlich als Header übergeben; Tokens in der URL werden nicht akzeptiert.

## Backups & Updates

Unter `/admin/backup` ZIP-Sicherungen erstellen, herunterladen und wiederherstellen. Eine Sicherung enthält:

- `data/config.json` einschließlich Zugangskonfiguration und API-Token
- `data/contacts.json` einschließlich der Kontakte im Papierkorb
- Dateien aus `public/uploads/` (ohne `.htaccess` und `.gitkeep`)

Die ZIP-Dateien werden zusätzlich unter `data/backups/` gespeichert. Sicherungen vertraulich behandeln und eine Kopie außerhalb des Webservers aufbewahren. Beim Restore werden enthaltene Konfiguration, Kontakte und gleichnamige Uploads überschrieben; zusätzliche bestehende Uploads werden nicht entfernt. Vor dem Restore wird automatisch eine Sicherung des aktuellen Zustands angelegt. Dauerhafte Login-Tokens werden nach einem Restore widerrufen.

Restore akzeptiert ZIP-Dateien bis 50 MB, höchstens 1.000 Einträge und maximal 100 MB entpackte Daten. Konfiguration, Kontakte und Bildinhalte werden vor Änderungen geprüft. Backups mit SVGs oder anderen nicht unterstützten Dateien werden abgelehnt; ältere SVG-Bilder vorher in PNG oder WebP umwandeln und ihre Referenzen aktualisieren.

Vor Updates ein Backup herunterladen. Beim Austausch der Programmdateien **private Laufzeitdateien in `data/` und alle Bilder in `public/uploads/` erhalten**. Dazu gehören `config.json`, `contacts.json`, `remember.json`, `.storage.lock`, `backups/` und gegebenenfalls `image-optimization.json` mit dem gespeicherten Migrationsfortschritt. Die `*.sample.json`-Dateien aus der neuen Version mit übertragen; fehlende Konfigurationsschlüssel werden anhand von `config.sample.json` ergänzt. Der alte konfigurierbare GitHub-Link wird entfernt; der Projektlink ist fest hinterlegt.

## Betrieb & Sicherheit

- **Anmeldung:** Serverseitige Sessions mit zufälliger Session-ID, ID-Wechsel nach dem Login und acht Stunden Gültigkeit. „Angemeldet bleiben“ verwendet separate zufällige Tokens mit 30 Tagen Gültigkeit; gespeichert werden nur deren Hashes. Passwort- oder Benutzername-Änderungen entwerten frühere Anmeldungen.
- **Formulare:** CSRF-Tokens schützen Login, Installation und schreibende Adminaktionen. Löschen und Abmelden sind ausschließlich per POST möglich.
- **Bilder:** Neue Uploads akzeptieren PNG, JPEG und WebP mit passender MIME-Erkennung und gültigen Bildmaßen. Limits: 5 MB, 8.192 Pixel pro Seite und 25 Millionen Pixel insgesamt. SVG-Uploads sind gesperrt; Dateinamen enthalten einen zufälligen Anteil. `public/uploads/.htaccess` sperrt ausführbare Dateitypen und aktive Inhalte unter Apache.
- **Datensicherung:** Restore verwendet eine Liste erlaubter Dateipfade und prüft JSON-Struktur, eindeutige Kontakt-IDs, Bildinhalte und Größen. ZIP-Einträge werden nicht frei ins Dateisystem entpackt. Bei fehlgeschlagenen Änderungen wird der vorherige Zustand wiederhergestellt.
- **Speicherung:** Eine gemeinsame Dateisperre umfasst den gesamten Anfrageablauf; JSON wird über temporäre Dateien atomar ersetzt. Schreib- und JSON-Fehler werden erkannt. Dadurch werden Anfragen serialisiert; für große Installationen wäre eine Datenbank sinnvoll.
- **Cache:** Admin- und API-Antworten senden `Cache-Control: no-store`. Der Service Worker speichert ausschließlich das statische App-Icon und entfernt ältere vCard-Caches beim Aktivieren. Kontaktkarten werden nicht offline gespeichert.

Login-Cookies aus früheren Versionen mit dem alten Anmeldeverfahren werden nicht akzeptiert; in diesem Fall erneut anmelden. `data/remember.json` und `data/.storage.lock` gehören zu den privaten Laufzeitdateien und dürfen nicht öffentlich erreichbar sein. Für Uploads die PHP-Limits `upload_max_filesize` und `post_max_size` passend konfigurieren, für ZIP-Restore entsprechend höher als 50 MB.

Die Tests ersetzen keine Prüfung der konkreten Serverkonfiguration. HTTPS, ein DocumentRoot auf `public/` und aktivierte `.htaccess`-Regeln bleiben Voraussetzungen für den produktiven Betrieb.

Bootstrap und Bootstrap Icons werden über jsDelivr geladen. QR-Codes werden vollständig auf dem eigenen Server erzeugt; Kontakt-URLs werden dabei nicht an einen QR-Dienst übertragen. Für einen Betrieb ohne externe Asset-Abhängigkeiten auch Bootstrap und Icons lokal ausliefern.

## Wartung und Papierkorb

### Server-Check

Unter **Einstellungen → Server-Check** stehen PHP-Version, Speicher- und Uploadlimits, Bildfunktionen und Schreibrechte. Ab `memory_limit = 128M` zeigt die Speicherprüfung **OK**. Der Hinweis bezieht sich auf im Browser vorbereitete Bilder; ein größeres Original kann bei direkter PHP-Verarbeitung trotzdem mehr Speicher benötigen.

Für ein Hosting mit höchstens **192 MB** die Browser-Verkleinerung nutzen. PHP dekodiert dann das kleine Ergebnis statt des hoch aufgelösten Originals. Falls die Browser-Verarbeitung nicht verfügbar ist, bleibt die serverseitige Speicherprüfung aktiv. Fehler erscheinen im Adminbereich und werden zusätzlich protokolliert.

### Bestehende Bilder optimieren

1. **Einstellungen → Bestehende Bilder optimieren** öffnen.
2. **„Optimierung starten / fortsetzen“** wählen. Vor einem neuen Durchlauf wird ein ZIP-Backup erstellt; ohne erfolgreiches Backup beginnt keine Verarbeitung.
3. Die Seite geöffnet lassen. Profilbilder, Bilder im Papierkorb und das Firmenlogo werden einzeln im Browser verkleinert und von PHP geprüft und gespeichert. Das Original wird erst nach erfolgreicher Speicherung ersetzt; gemeinsam verwendete Dateien bleiben erhalten, solange sie noch referenziert werden.
4. Fortschritt und Bericht prüfen. Bereits passende WebP-Bilder werden übersprungen. Fehlerhafte oder nicht verarbeitbare Bilder bleiben unverändert; der Bericht nennt den Grund.

**„Nach diesem Bild pausieren“** stoppt vor dem nächsten Schritt. Nach einer Unterbrechung oder einem Neuladen setzt derselbe Startknopf den gespeicherten Durchlauf fort. **„Aktuelles Bild überspringen“** lässt eine blockierende Datei unverändert und erlaubt das anschließende Fortsetzen. Inzwischen geänderte Bilder werden nicht überschrieben.

Unter **Fehlerdetails** stehen PHP-Meldungen oder bei ungültigen Antworten HTTP-Status und Antworttext. Der Abschluss unterscheidet neu optimierte, bereits optimierte und nicht verarbeitete Bilder. Nach Abschluss startet ein erneuter Klick einen neuen Durchlauf mit neuem Backup; damit lassen sich zuvor übersprungene Bilder erneut versuchen.

Das Backup kann unter `/admin/backup` heruntergeladen oder wiederhergestellt werden. Der Fortschritt steht separat in `data/image-optimization.json` und ist nicht Teil des ZIP-Backups.

### Papierkorb und Änderungswarnungen

Löschen im Adminbereich oder per API verschiebt Kontakte in den **Papierkorb**. Öffentliche Karte, vCard, QR-Code, API-Liste und CSV-Export blenden sie aus. Wiederherstellen erhält die ursprüngliche ID und das Foto. IDs im Papierkorb bleiben reserviert; CSV-Import und API dürfen sie nicht überschreiben.

Eine endgültige Löschung entfernt das Foto nur, wenn es nicht mehr verwendet wird. Es gibt keine automatische Leerung. Der Papierkorb ist Teil der Kontaktdatei und damit auch des ZIP-Backups. Bereits vor diesem Update endgültig gelöschte Kontakte können nur aus einem älteren Backup zurückgeholt werden.

Bei ungespeicherten Änderungen in Kontakteditor und Einstellungen warnt der Browser vor dem Verlassen der Seite.

## Tests

Mit einer lokalen PHP-Laufzeit einschließlich der oben genannten Erweiterungen:

```bash
find public tests -name '*.php' -print0 | xargs -0 -n1 php -l
php tests/security.php
php tests/features.php
php tests/updater.php
php tests/portal_sso.php
python3 tests/team_http.py
python3 tests/http_security.py
```

Die Tests verwenden temporäre Verzeichnisse und verändern keine bestehenden Kontakte oder Einstellungen. Der HTTP-Test startet einen lokalen PHP-Testserver mit mehreren Prozessen und prüft unter anderem 20 gleichzeitige API-Schreibzugriffe. Er benötigt ein Unix-System und Python 3. Die JavaScript-Prüfungen benötigen zusätzlich Node.js:

```bash
node tests/service_worker.mjs
node tests/unsaved_changes.mjs
node tests/image_maintenance.mjs
```

Die Funktionstests prüfen Suche, Pagination, Domain-Erkennung, Bildverarbeitung, alle acht EXIF-Ausrichtungen, QR-Code-Rundläufe, Papierkorb, Backups und Migrationsfortschritt. Die JavaScript-Tests prüfen Cache-Isolation, Änderungswarnungen und die Wiederaufnahme nach fehlerhaften Serverantworten.

Die tatsächliche Browser-Verkleinerung zusätzlich mit Foto-Upload und Bildmigration im Browser prüfen; sie wird durch diese Skripte nicht vollständig abgedeckt. GitHub Actions prüft Syntax, Funktionen und Sicherheitsfälle mit PHP 8.2 und 8.4.

## Updates der Abhängigkeiten

Unter **GitHub → Actions → Vendor update check** stehen die eingebundenen Versionen von `php-qrcode` und `php-settings-container` sowie deren neueste stabile Releases. Der Check ist wöchentlich für Montag um **07:23 UTC** geplant und lässt sich über **Run workflow** manuell starten. Neue Releases erscheinen als Warnung und in der Zusammenfassung des Laufs. Ein fehlgeschlagener API-Abruf wird als Fehler gemeldet, nicht als „aktuell“ gewertet. Der Check erstellt keine Issues und verändert keine Vendor-Dateien.

Die Versionsliste steht in [public/includes/vendor/packages.json](public/includes/vendor/packages.json). Bei einem Update Quelldateien, Lizenzhinweise, Versionsliste und Vendor-README gemeinsam aktualisieren. Neue Hauptversionen können eine neuere PHP-Version voraussetzen; vor der Übernahme die Anforderungen prüfen und die Tests ausführen.

**Dependabot** prüft die verwendeten GitHub Actions wöchentlich und erstellt gebündelte Update-Pull-Requests. Automatisches Zusammenführen ist nicht eingerichtet. Die kopierten PHP-Vendor-Dateien werden davon nicht aktualisiert.

Die Konfiguration muss auf GitHub im Standardbranch liegen; Actions und Dependabot müssen für das Repository aktiviert sein. In öffentlichen Repositories kann GitHub geplante Workflows nach 60 Tagen ohne Repository-Aktivität deaktivieren; bei Bedarf unter Actions wieder aktivieren. Eine Warnung im erfolgreichen Vendor-Check garantiert keine E-Mail-Benachrichtigung. Wer Releases direkt abonnieren möchte, kann in den Upstream-Repositories **Watch → Custom → Releases** wählen.

Den Versionsvergleich ohne Netzwerkzugriff testen:

```bash
python3 tests/vendor_updates.py
```

Den aktuellen Stand live abfragen:

```bash
python3 scripts/check_vendor_updates.py
```

## Mitwirken & Lizenz

Fehler und Verbesserungsvorschläge können über die [GitHub Issues](https://github.com/Wiwaltill/vCard-CMS/issues) gemeldet werden. Hinweise zur Mitarbeit stehen in [CONTRIBUTING.md](CONTRIBUTING.md), die Community-Regeln in [CODE_OF_CONDUCT.md](CODE_OF_CONDUCT.md).

Das Projekt steht unter der [MIT-Lizenz](LICENSE). Die mitgelieferten QR-Bibliotheken haben eigene Lizenzhinweise in [public/includes/vendor/README.md](public/includes/vendor/README.md).

Die Kopplung übermittelt `launch_uri` mit dem geschützten `/admin`-Einstieg. Das aktualisierte SSO speichert diesen separat als Ziel der Dienstekachel; eine öffentliche Startadresse überschreibt das registrierte Ziel nicht. Dadurch öffnet die Kachel den Adminbereich und startet bei Bedarf die SSO-Anmeldung. Nach erfolgreicher Anmeldung führt das CMS zu `/admin`; reguläre Nutzer werden dort zur Bearbeitung ihrer zugeordneten Karte geleitet. Für bestehende Kopplungen nach Aktualisierung beider Anwendungen einmal **Team → Zuordnungen und Einstellungen speichern** ausführen. Bis dahin kann im SSO die Dienst-Startadresse manuell auf `https://cards.example.org/admin` gesetzt werden; die Rücksprungadresse bleibt `https://cards.example.org/portal-login`.

Beim Speichern der Team-Einstellungen bleibt die eigene SSO-Admin-Sitzung erhalten, wenn dieselbe Portalinstanz, Dienst-ID und derselbe Schlüssel verwendet werden und das frisch geprüfte Konto weiterhin freigegeben und Admin ist. Die Sitzungskennung wird nach erfolgreichem Speichern abgeglichen; Profilbild-Cache, Name und Diensteticket bleiben erhalten, die maximale Anmeldedauer wird nicht verlängert. Andere alte Sitzungen bleiben ungültig. Bei geänderter Verbindung, abgelaufener Sitzung oder entzogenen Rechten wird keine Sitzung übernommen. Eine während des Aufrufs ungültig gewordene Sitzung wird vor dem Rendern erneut geprüft, damit keine falsche Nutzernavigation angezeigt wird.

Die SSO-Regressionstests decken zusätzlich den vollständigen HTTP-Einstieg über `/portal-login` ab: einmaliger Callback, feste Weiterleitung nach `/admin`, Weiterleitung regulärer Nutzer zur zugeordneten Karte, Rechteprüfung auf fremden Karten, Profilbild und Dienstemenü vor/nach einer eigenen Zuordnung. Bestätigter Freigabe- oder Rechteentzug macht die aktuelle Sitzung auch beim Hintergrundabgleich ungültig. Unveränderte Rechte übernehmen den privaten Profilbild-Cache bei einem Abgleich; fehlt dessen Datei nach der Abmeldung in einer zweiten Sitzung, wird sie erneut abgerufen.

Prüfungen lokal/CI: `php tests/portal_sso.php` und `python3 tests/team_http.py`. Im SSO-Repository prüft `php tests/connected-profile.php` die Konten-/Profildaten, Dienstfreigaben, Adminangaben und die bestätigte Kachel-Startadresse. Die Tests verwenden ausschließlich isolierte Testdaten und ersetzen keinen abschließenden Login gegen die tatsächlich bereitgestellten HTTPS-Instanzen.

### Schutz des letzten Administrators und Login-Einstieg

Bei aktivem SSO lehnt das CMS eine Team-Konfiguration ohne mindestens einen aktiven, freigegebenen Admin ab. Die Kopplung übermittelt außerdem `require_admin=1`. Das aktualisierte SSO aktiviert damit dauerhaft den Schutz für diesen Dienst: Seine Kontofreigaben dürfen nicht ohne mindestens einen aktiven zentralen SSO-Admin gespeichert werden. Die Datenbank ergänzt das Schutzmerkmal bei bestehenden Installationen automatisch; andere Dienste bleiben unverändert. Zum Aktivieren nach dem Update beider Anwendungen einmal die Team-Einstellungen speichern. Dafür muss im SSO bereits ein aktiver Admin für das CMS freigegeben sein. Der Schutz verhindert administrative Änderungen über die Anwendungen; direkte Datenbankeingriffe und ein Ausfall des SSO bleiben gesonderte Fälle.

Der normale Einstieg `/admin/login` führt bei aktiviertem SSO direkt zur Portalanmeldung. Bei einem SSO-Fehler erscheint eine Fehlermeldung mit Wiederholen-Link statt einer Weiterleitungsschleife oder einem zweiten Loginformular. Der lokale Administrator bleibt für Installation und deaktiviertes SSO erhalten. Bei aktivierter Kopplung ist auch `/admin/login?local=1` gesperrt.

### Automatischer Abgleich nach SSO-Änderungen

Nach Aktualisierung von SSO und CMS einmal die Team-Einstellungen speichern. Das CMS registriert dann `/portal-sync` mit einem eigenen privaten Benachrichtigungsschlüssel. Änderungen an Dienstfreigaben, Konten, Profilen und Design werden im SSO als Ereignis vorgemerkt und nach Abschluss der Änderung zugestellt. Das CMS bestätigt nur gültige Meldungen des gekoppelten Portals und liest Freigaben weiterhin selbst über die API; die Meldung übermittelt keine Rollen oder Profildaten. Doppelte Meldungen werden nicht erneut angewendet. Profilbild-, Dienste- und Design-Caches werden nach einer Meldung ebenfalls erneuert; vorhandene Mitarbeiterkarten werden weiterhin nicht überschrieben.

Unter PHP-FPM wird der Abgleich nach der HTTP-Bestätigung direkt ausgeführt. Bei anderen PHP-Serverarten bleibt die Meldung dauerhaft vorgemerkt und wird beim nächsten Admin-/SSO-Aufruf oder dem CMS-Cronjob verarbeitet. Nach einer Meldung prüft jede betroffene Sitzung die Freigabe erneut, auch innerhalb des bisherigen 60-Sekunden-Zeitfensters.

Fehlgeschlagene Zustellungen bleiben im SSO gespeichert. Weitere Portalaufrufe versuchen nach frühestens 60 Sekunden erneut zuzustellen (höchstens drei Meldungen je Aufruf). Für Zustellung auch ohne weitere Portalbesuche im SSO jede Minute `php /PFAD/ZU/sso/scripts/dispatch_notifications.php` ausführen. Für einen unabhängig laufenden Abgleich zusätzlich den vorhandenen CMS-Cronjob `scripts/sync_portal_accounts.php` verwenden. Beide Server benötigen für die Zustellung/Abfrage PHP-cURL; HTTPS-Zertifikate und öffentliche Zieladressen werden geprüft. Der automatische Status steht unten in der Team-Zuordnung.

Beim Speichern muss das SSO den `/admin`-Einstieg ausdrücklich bestätigen. Ein älteres SSO, das diese Angabe ignoriert, führt zu einer verständlichen Fehlermeldung statt einer irreführenden Erfolgsmeldung. Im SSO wird das registrierte Ziel als `portal_clients.launch_uri` separat von der öffentlichen Basisadresse gespeichert und für Dienstekacheln und Dienstemenü bevorzugt. Nach dem Update beider Anwendungen einmal die Team-Einstellungen speichern.

Bestehende vCard-CMS-Verbindungen werden vom SSO beim nächsten Seiten- oder API-Aufruf automatisch auf das `/admin`-Kachelziel migriert. Erkannt werden die Kennung `vcard-cms` sowie eindeutig als vCard benannte Dienste. Neue CMS-Kopplungen übermitteln die Kennung ausdrücklich. Basisadresse, Rücksprungadresse, Schlüssel, Freigaben und andere Anwendungen werden durch diese Migration nicht geändert; ein erneutes Verbinden oder manuelles Bearbeiten des Kachelziels ist dafür nicht nötig. Die Migration ist wiederholbar und ergänzt fehlende Datenbankspalten selbstständig. Bei individuell benannten Altverbindungen ohne gespeicherte Anwendungskennung die Verbindung einmal über die CMS-Oberfläche speichern; dadurch wird `application_id=vcard-cms` authentifiziert registriert. Die Erkennung hängt nicht von einer bestimmten Installationsdomain ab.

Beim ersten Speichern einer bestehenden Karte wird deren Hauptadresse auf die aktuellen Initialen abgeglichen. Der bisherige Link bleibt als Weiterleitung erhalten. Weitere Namensänderungen über Editor, API oder CSV aktualisieren die Hauptadresse ebenfalls. Entwürfe und gelöschte Karten sind auch über alte Adressen nicht öffentlich erreichbar. ZIP-Backups sichern die Linkhistorie; beim Wiederherstellen einer älteren Kopie derselben Karte bleiben zwischenzeitlich geteilte Adressen erhalten. CSV verwendet weiterhin die stabile interne ID; für vollständige Sicherungen einschließlich Linkhistorie ZIP-Backups verwenden.

Bei aktivierter SSO-Designübernahme sind Firmenname, Firmenfarbe, Firmenlogo (Upload/Löschen) und Farbmodus in den lokalen Einstellungen gesperrt. Die Oberfläche zeigt die wirksamen SSO-Werte; die Speicherung ignoriert auch manipulierte Formularwerte für diese Felder. Lokale Rückfallwerte bleiben erhalten und können nach Abschalten der Übernahme wieder bearbeitet werden. Logo-Link, öffentliche Startseiten-Weiterleitung und weitere lokale Einstellungen bleiben unabhängig bearbeitbar.

Der Karteneditor zeigt oben den gespeicherten Status **Entwurf · nicht öffentlich** oder **Öffentlich**. Öffentliche Karten lassen sich dort direkt öffnen. Daneben werden die aktuelle Hauptadresse und sämtliche alten Weiterleitungsadressen angezeigt. Im Entwurf erscheinen die reservierten Adressen als Text, da die öffentlichen Endpunkte nicht erreichbar sind. Änderungen am Veröffentlichungsstatus gelten erst nach Speichern; die Live-Vorschau wird nicht als gespeicherter Entwurfsstatus ausgegeben.

Unter **Team → SSO-Verbindung und Firmenauftritt → SSO-Farbe für Buttons, Links und Karten** kann zwischen der Primärfarbe (Hauptfarbe) und der zweiten SSO-Farbe (aktuell Headerfarbe) gewählt werden. Die Auswahl gilt bei aktiver Designübernahme für Akzente und öffentliche Karten. Der Header behält seine SSO-Headerfarbe. Bestehende Verbindungen verwenden weiterhin die Primärfarbe, bis die Auswahl geändert und gespeichert wird. Lokale Rückfallfarben bleiben erhalten.

## Einheitlicher Portal-Updater

Dieses Tool verwendet denselben lokal gebündelten Updater-Kern wie Produktionsportal, Stromplaner, Production Cloud, vCard CMS und Tourlabel Creator. Einmalig alle neuen Programmdateien hochladen; danach den Updater über **Updates** öffnen. Es werden ausschließlich veröffentlichte stabile GitHub-Releases aus dem eigenen festen Projekt-Repository verwendet. Ein Push auf `main` allein stellt kein installierbares Release bereit.

- **Auf Updates prüfen** lädt Release, stabile Versionsnummer, Hinweise und den zum Tag gehörenden Commit. Eine Installation lädt ausschließlich das ZIP dieses geprüften Commits. Hat sich das Release zwischen Prüfung und Installation geändert, ist eine erneute Prüfung nötig.
- **Release installieren** fragt im Portaldesign nach Bestätigung, prüft ZIP-Pfade, Größen, erforderliche Programmdateien, PHP-Mindestversion und Versionsdatei. Vor dem Austausch wird der betroffene alte Code privat gesichert. Konfiguration, Datenbanken, Uploads und lokale Backups werden nicht aus dem Release übernommen.
- Bei Schreibfehlern wird der alte Code automatisch wiederhergestellt. Ein abgebrochener Updatevorgang sperrt die normalen Seiten; Anmeldung und Updater bleiben für die Wiederherstellung erreichbar. **Vorherigen Code wiederherstellen** setzt nur den letzten beziehungsweise unterbrochenen Code-Schritt zurück, niemals Nutzdaten oder Datenbankänderungen. Code-Backups lassen sich herunterladen. Ältere Stromplaner-Backups im bisherigen Format bleiben im privaten Backup-Ordner zur manuellen Wiederherstellung erhalten.
- Versionsprüfung und Statusanzeigen funktionieren asynchron mit Meldungen und Fortschrittsanzeige. Nach Installation oder Wiederherstellung wird die Updateansicht neu geladen, damit sie den tatsächlich installierten Code verwendet. Keine Installation oder Hintergrundaktualisierung ohne ausdrückliche Bestätigung.

Voraussetzungen: PHP 8.2+, ZipArchive, HTTPS-Zugriff auf GitHub (cURL oder HTTPS-Streams) und Schreibrechte für Programmdateien und den privaten Update-Ordner. Zertifikatsprüfung bleibt aktiv. Vor produktiven Updates zusätzlich Datenbank und Nutzdaten mit dem eigenen Backup-Verfahren sichern. Beim vCard CMS wird weiterhin die vorhandene Datensicherung vor dem Codeaustausch erstellt. Neue Datenbankmigrationen werden durch eine Code-Rücksetzung nicht rückgängig gemacht.

Release-Erstellung: Die Versionsnummer im Manifest muss dem stabilen Tag entsprechen (`1.2`, `v1.2.0` und `1.2.0` werden zu `1.2.0` normalisiert). Produktionsportal, Stromplaner und Production Cloud verwenden `portal-version.json`; vCard CMS verwendet weiter `public/includes/version.json`. Ein Release muss den gemeinsamen Kern inklusive Browserdatei sowie alle app-spezifischen Einstiegspunkte enthalten. Private Laufzeitdateien gehören niemals in das Release. Die neuen Manifeste starten beim vorhandenen Stromplaner-Stand 2.0.0, bei SSO und Production Cloud als Updater-Basis bei 1.0.0; sie erklären keinen älteren, noch nicht gebündelten GitHub-Stand automatisch zum installierbaren Update.

Private Status- und Backup-Pfade liegen innerhalb des jeweiligen Projekts außerhalb von `public/`: Produktionsportal und Stromplaner standardmäßig `.portal-updater/`; Production Cloud im privaten projektinternen `storage` oder andernfalls `.portal-updater/` im Projektstamm; Tourlabel Creator und Rider Generator `storage/.portal-updater/`; vCard CMS im privaten `data/`-Ordner. Keine automatischen Geschwisterordner anlegen. Statusdateien und Backups nicht öffentlich ausliefern und bei manueller Aktualisierung erhalten.

Footer und Updates verwenden gemeinsame Vorlagen in `portal-updater/`: Copyright, GitHub und für Admins Updates. Der Footer führt keine Release-Abfragen durch und zeigt keine ungeprüfte „Aktuell“-Plakette. Die Versionsanzeige steht ausschließlich auf der Update-Seite. Der alte vCard-Updater wurde entfernt; beim ersten Update wird seine Datei ebenfalls mitgesichert und gelöscht.

## Lokale Anmeldung

Die lokale Admin-Anmeldung akzeptiert Benutzername oder die unter **Einstellungen → Benutzerverwaltung** hinterlegte optionale **Admin-E-Mail**. Diese Adresse ist unabhängig von der öffentlichen Kontakt-E-Mail. Bestehende Installationen können sich unverändert mit ihrem Benutzernamen anmelden. Neue Installationen können die Admin-E-Mail bereits bei der Einrichtung angeben. SSO-Anmeldungen bleiben im Produktionsportal verwaltet.

## Suchmaschinen und geschützte Bereiche

Login, Einrichtung, SSO-Einstiege und interne Verwaltungsbereiche senden `X-Robots-Tag: noindex, nofollow`, auch bei Weiterleitungen und Fehlerantworten. Dies ersetzt keine Zugriffskontrolle. Keine zusätzliche Crawl-Sperre per `robots.txt` setzen, damit Suchmaschinen den Header lesen können. Bereits indexierte URLs werden erst nach erneutem Crawlen entfernt.

Veröffentlichte vCard-Seiten und öffentliche vCard-/QR-Ressourcen sind davon ausgenommen. Karten enthalten kein `noindex`-Meta-Tag; die Admin-Vorschau behält Header und Meta-Tag. Die öffentliche Kontaktadresse wird dadurch nicht zum Adminbereich.

## Automatische Bereinigung nach Uploads

Nach einem vollständig übertragenen und zweimal geprüften Programmstand läuft eine gedrosselte Hintergrundbereinigung. Nachweislich veralteter, unveränderter Programmcode wird außerhalb des Webroots gesichert; Nutzdaten und Konfiguration bleiben geschützt. Unbekannte Dateien werden nur privat protokolliert. Beim ersten Durchlauf entsteht zunächst die Ausgangsbasis. Das mitgelieferte `public/includes/portal-updater/program-files.php` beim Upload mit übertragen. [Betrieb und Entwicklungsregeln](https://github.com/Wiwaltill/sso/blob/main/integrations/background-cleanup.md).

## Geführte Portal-Einrichtung

Unter **Portal verbinden – Schritt für Schritt** genügt die Portal-Adresse. Ein Portaladministrator bestätigt im neuen Tab die Verbindung und bei einem neuen Dienst die persönlichen Freigaben. Danach die Verbindung im Tool übernehmen, Kontozuordnungen und Adminrechte prüfen und SSO ausdrücklich aktivieren. Vorhandene Kopplungen, Dienst-IDs und Freigaben bleiben erhalten; die manuelle Einrichtung bleibt verfügbar. [Gemeinsamer Ablauf und Integrationsvertrag](https://github.com/Wiwaltill/sso/blob/main/integrations/guided-pairing.md).

Für Updater-Backups und Hintergrundbereinigung gelten die [gemeinsamen privaten Speicher- und Performance-Regeln](https://github.com/Wiwaltill/sso/blob/main/integrations/background-cleanup.md#privater-speicher-und-verzögerte-anlage). Lesende Zugriffe legen keine Backup-Ordner an; abgeschlossene unveränderte Programmstände werden nicht periodisch vollständig geprüft. Vorhandene Altarchive werden nicht automatisch verschoben oder gelöscht.
