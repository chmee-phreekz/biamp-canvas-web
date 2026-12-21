# Tesira Web

Bedienoberfläche für Biamp Tesira im Browser – als Ersatz für Biamp Canvas im lokalen Netz.
Reines PHP/HTML/JS, keine Frameworks, kein NPM, kein Composer.

**Stand: Schritt 2** – Canvas-Dateien (`.bcv`) werden eingelesen und im Browser als
Bedienoberfläche dargestellt, live verbunden mit dem Tesira.

## Aufbau

```
Browser ──WebSocket /ws──> Apache + PHP ──> Tesira-Brücke (PHP-Dienst) ──TTP/Telnet:23──> Tesira
                           └──────────── ein Container ────────────┘
```

- **Webseite** (Apache + PHP) liefert die Oberfläche aus und leitet `/ws` an die Brücke weiter.
- **Brücke** hält eine dauerhafte TTP-Verbindung zum Tesira, meldet Subscriptions an
  (Werte und Meter), verteilt Änderungen an alle offenen Browser und verbindet sich nach
  Abbrüchen selbst neu. Mehrere Browser teilen sich dieselben Subscriptions.
- **Einstellungen** (Tesira-IP, Port, Meter-Rate) werden im Browser unter `/settings.php`
  gesetzt und in `/var/www/data/settings.json` gespeichert. Die Brücke übernimmt sie nach
  ca. 2 Sekunden, ohne Neustart.

## Installation auf der Synology (Container Manager → Projekt)

Das Image wird bei jedem Push auf `main` automatisch gebaut (amd64 und arm64):

```
ghcr.io/chmee-phreekz/biamp-canvas-web:latest
```

Am zuverlässigsten lädt man es über ein **Projekt** im Container Manager. Die Suche unter
*Registrierung* funktioniert mit ghcr.io oft nicht („Registry returned bad results“), ein
Projekt holt das Image dagegen direkt per Compose.

1. Voraussetzung: Das Paket steht auf GitHub auf **Public**
   (*GitHub → Packages → biamp-canvas-web → Package settings*). Sonst einmal per SSH
   `docker login ghcr.io` mit einem Token (Recht `read:packages`) ausführen.
2. **Container Manager → Projekt → Erstellen**
   - Projektname: z. B. `tesira-web`
   - Pfad: z. B. `/docker/tesira-web`
   - Quelle: *docker-compose.yml erstellen* und Folgendes einfügen:

   ```yaml
   services:
     tesira-web:
       image: ghcr.io/chmee-phreekz/biamp-canvas-web:latest
       container_name: tesira-web
       ports:
         - "8080:80"
       volumes:
         - ./data:/var/www/data
       restart: unless-stopped
   ```

   Den Port links (`8080`) kannst du frei wählen. Der Ordner `data` wird im Projektpfad
   angelegt; dort liegen Einstellungen, Canvas-Dateien und eigene Designs. Sie bleiben bei
   jedem Update erhalten.
3. *Weiter* → *Fertig*. Das Projekt lädt das Image und startet den Container.
4. Im Browser `http://<synology-ip>:8080/settings.php` öffnen:
   - **Tesira**: IP des Tesira eintragen (Port 23), speichern. Der Status wird nach ca.
     2 Sekunden grün, sobald die Verbindung steht.
   - **Design**: Standard-Design für alle Geräte wählen.
   - **Oberfläche optimieren**: aufgeräumte, größere Darstellung als Standard einschalten.
5. Unter `http://<synology-ip>:8080/canvas.php` die `.bcv`-Datei aus Biamp Canvas hochladen.
   Die Bedienoberfläche liegt dann unter `http://<synology-ip>:8080/`.

**Update auf eine neue Version:** Container Manager → *Projekt* → `tesira-web` →
*Stoppen*, dann *Aktion → Erstellen* (holt das neue `latest`) und wieder *Starten*.
Einstellungen und Dateien im Ordner `data` bleiben erhalten.

Am Tesira muss **Telnet (TTP)** erlaubt sein (Standard, Port 23).

### Alternativ mit docker compose (ohne Synology)

Die `docker-compose.yml` im Repository ist für einen Checkout des Quellcodes gedacht:

```
docker compose up -d          # nutzt das fertige Image
docker compose up -d --build  # baut lokal aus dem Quellcode
```

Auf der Synology reicht die YAML aus dem Abschnitt oben.

## Designs

Fünf wählbare Designs (Art Deco, Ulmer Schule, Clinical Futurism, Dark Industrial und
Original wie in Biamp Canvas): unter **Einstellungen** als Standard, oben rechts auf den
Verwaltungsseiten oder per `/?theme=<id>` pro Gerät. Eigene Designs
als CSS-Datei in `<Datenordner>/themes/` ablegen. Details: [docs/themes.md](docs/themes.md).

## Testen ohne Tesira

```
docker compose --profile sim up -d
```

Danach in den Einstellungen Host `simulator`, Port `2323` eintragen.

Ohne Docker geht es auch direkt mit PHP:

```
php tools/tesira-sim.php 127.0.0.1:2323
TESIRA_HOST=127.0.0.1 TESIRA_PORT=2323 BRIDGE_LISTEN=127.0.0.1:8081 php bridge/server.php
```

## Canvas-Dateien

Unter `/canvas.php` lädst du eine Datei aus Biamp Canvas hoch (z. B. `Projekt.bcv`). Sie wird
im Datenordner abgelegt und ist danach unter `/` als Bedienoberfläche zu sehen. Mehrere Dateien
sind möglich, eine davon ist aktiv.

Unterstützt: Seitenwahl (Pager), Fader, Mute/Toggle-Buttons, Zahlenfelder, Edit-Spin,
Meter, Quellauswahl-Raster (Source Selector), Beschriftungen, Gruppen und Rahmen.
Noch nicht: Kreuzungspunkt-Raster auf Mixern/Routern (werden als Platzhalter angezeigt).

Das Dateiformat ist nicht offiziell dokumentiert; der Leser (`web/lib/CanvasParser.php`)
wurde aus Beispieldateien abgeleitet. Was er findet, zeigt `/api/canvas.php` als JSON.

## Oberfläche optimieren

Unter **Einstellungen → Oberfläche optimieren** lässt sich die Canvas-Datei bedienfreundlicher
anzeigen, ohne die Datei zu ändern (`assets/js/optimize.js`): leere Seiten ausblenden, fast
bündige Elemente (bis 4 px) ausrichten, Inhalt auf die ganze Fläche unter der Seitenwahl
vergrößern (max. 1,6-fach), Schrift mindestens 11 px, größere Fader-Knöpfe, LEDs und Tasten,
Wertanzeige beim Ziehen. Pro Gerät zum Vergleich: `/?optimize=0` bzw. `/?optimize=1`.

## Themes

Die Oberfläche nutzt semantische Klassen (`.cv-fader`, `.cv-meter`, …) und CSS-Variablen.
Themes liegen in `web/public/assets/css/themes/<name>.css` und werden mit `?theme=<name>`
gewählt (wird im Browser gemerkt). Standard ist `canvas` (nah am Original, nutzt die Farben
aus der Datei). Die verfügbaren Klassen und Variablen stehen im Kopf von `assets/css/canvas.css`.

## Testseite

Die Seite `/test.php` zeigt einen Fader mit Mute-Button für einen Level-Block (Standard:
`Pemb_BG_Lvl`, Kanal 1) und ein Meter (Standard: `AudioMeter11`, Kanal 1). Instance Tags
und Kanäle lassen sich oben ändern und werden im Browser gespeichert. Die TTP-Konsole
schickt beliebige Befehle, z. B. `Pemb_BG_Lvl get level 1`.

## Protokoll Browser ↔ Brücke

JSON über WebSocket, siehe Kopf von `bridge/server.php`.
