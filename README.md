# Tesira Web

Bedienoberfläche für Biamp Tesira im Browser – als Ersatz für Biamp Canvas im lokalen Netz.
Reines PHP/HTML/JS, keine Frameworks, kein NPM, kein Composer.

**Getestet mit:** Biamp Tesira SERVER-IO, Firmware **5.7**, und Canvas-Dateien aus dem
zugehörigen Biamp Canvas.

**Stand:** Canvas-Dateien (`.bcv`) werden eingelesen, als bearbeitbares JSON-Layout abgelegt
und im Browser als Bedienoberfläche dargestellt, live verbunden mit dem Tesira, wahlweise
originalgetreu oder neu gestaltet (responsive, mit Designs). Eigene Oberflächen entstehen
im [Editor](#editor) direkt aus der Tesira-Datei (`.tmf`).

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
       image: ghcr.io/chmee-phreekz/biamp-canvas-web:0.9.0
       pull_policy: always
       container_name: tesira-web
       ports:
         - "8080:80"
       volumes:
         - ./data:/var/www/data
       restart: unless-stopped
   ```

   Statt `0.9.0` geht auch `latest` (immer der neueste Stand). Mit einer festen Version
   weißt du genau, was läuft, und das Update ist zuverlässig (siehe unten).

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

### Update auf eine neue Version

Der Container Manager verwendet beim *Erstellen* ein Image, das schon auf der Synology liegt,
und lädt `latest` dann **nicht** neu. Zuverlässig sind diese beiden Wege:

**A) Feste Version (empfohlen):** Die neue Versionsnummer steht oben auf jeder Seite und
unter [Releases/Tags](https://github.com/chmee-phreekz/biamp-canvas-web/tags).

1. Container Manager → *Projekt* → `tesira-web` → *Stoppen*.
2. *Aktion → Bearbeiten* (bzw. YAML bearbeiten): in der Zeile `image:` die Version ändern,
   z. B. `:0.7.4` → `:0.9.0`, speichern.
3. *Aktion → Erstellen*. Weil es diese Version noch nicht lokal gibt, wird sie geladen.

**B) Mit `latest`:**

1. *Projekt* → `tesira-web` → *Stoppen*, dann *Aktion → Bereinigen*
   (entfernt den Container, die Daten im Ordner `data` bleiben).
2. Container Manager → *Image* → `ghcr.io/chmee-phreekz/biamp-canvas-web` auswählen →
   *Löschen*.
3. *Projekt* → `tesira-web` → *Aktion → Erstellen*. Das Image fehlt jetzt und wird neu geladen.

Per SSH geht beides auch so: `cd /volume1/docker/tesira-web && sudo docker compose pull && sudo docker compose up -d`.

Welche Version läuft, steht oben auf jeder Seite (z. B. „Tesira Web v0.7.3“).
Einstellungen und Dateien im Ordner `data` bleiben bei jedem Update erhalten.

Am Tesira muss **Telnet (TTP)** erlaubt sein (Standard, Port 23).

### Alternativ mit docker compose (ohne Synology)

Die `docker-compose.yml` im Repository ist für einen Checkout des Quellcodes gedacht:

```
docker compose up -d          # nutzt das fertige Image
docker compose up -d --build  # baut lokal aus dem Quellcode
```

Auf der Synology reicht die YAML aus dem Abschnitt oben.

## Versionen

Die aktuelle Version steht in der Datei [`VERSION`](VERSION) und wird oben auf jeder Seite
angezeigt; Änderungen stehen in [`CHANGELOG.md`](CHANGELOG.md). Jede Änderung, die nach `main`
geht, erhöht die Version (`0.7.3` → `0.7.4`, größere Schritte `0.8.0`). GitHub Actions baut
dann die Image-Tags `latest`, `0.7.4` und `0.7` und legt den Git-Tag `v0.7.4` an.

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
Meter, Quellauswahl-Raster (Source Selector), Kreuzungspunkt-Raster auf Standard Mixer
(`crosspoint`), Matrix Mixer (`crosspointLevelState`) und Router (`input`), Beschriftungen,
Gruppen und Rahmen.

### Layout als JSON nachbessern

Beim Hochladen wird die .bcv in ein **Layout** übersetzt: `data/canvas/<name>.layout.json`.
Die Oberfläche liest nur dieses Layout. Es ist gut lesbar (ein Element pro Zeile) und lässt
sich nachbessern: unter *Canvas-Dateien* → *Layout (JSON)* herunterladen, im Texteditor
ändern (Positionen `x y w h`, Beschriftungen `cap`, Instance Tags `tag`, Seitennamen …) und
als `.json` wieder hochladen, oder direkt im Datenordner bearbeiten.

- Ein bearbeitetes Layout wird von einem neuen .bcv-Import **nicht überschrieben**. Die neue
  Fassung liegt dann als `<name>.layout.new.json` bereit und wird erst mit
  *Neuen Import übernehmen* aktiv.
- Vor jedem Ersetzen wird das alte Layout als `<name>.layout.bak.json` gesichert
  (*Sicherung zurück* tauscht beide).
- Erkannt wird „bearbeitet“ an einer Prüfsumme, die der Import ins Layout schreibt.
- Zurück nach .bcv (in den Biamp-Editor) geht es nicht. Neue Oberflächen baust du im
  [Editor](#editor).

Das Dateiformat ist nicht offiziell dokumentiert; der Leser (`web/lib/CanvasParser.php`)
wurde aus Beispieldateien abgeleitet. Was er findet, zeigt `/api/canvas.php` als JSON.

## Editor

Unter `/editor.php` baust du Oberflächen direkt aus der Tesira-Datei, ohne Biamp Canvas:

1. **.tmf laden**: Die Datei aus der Tesira-Software wird gelesen, alle Module mit Instance Tag
   erscheinen in der Liste. Ordnung wählbar: **A–Z**, **Namen** (gleiche Anfänge zusammengefasst)
   oder **Art** (Level, Quellwahl, Meter, Mixer …). Die Suche findet auch Kanal- und Quellnamen.
2. Modul auf die Seite ziehen (oder doppelklicken), oder eine Gruppe mit **Alle platzieren**
   anordnen. Felder rasten am Raster (64, 128 oder 192) und an ihren Nachbarn ein, zwischen
   zwei Feldern bleiben immer 16 px Abstand. An der Ecke unten rechts änderst du die Größe.
3. Feld antippen: Titel, Kanäle, Mute-Taste und Wertanzeige einstellen. Den Namen der aktuellen
   Seite noch einmal antippen: Seite umbenennen, verschieben oder löschen.
4. **Live bedienen** probiert die Seite aus; Änderungen wirken dann sofort am Gerät.
5. **Speichern**, danach **Aktivieren**, damit die Bedienoberfläche sie verwendet.

Bedienfelder gibt es für Level, Quellwahl, Meter, Standard/Matrix Mixer, Router und Presets.
Andere Module stehen grau in der Liste. Presets brauchen in den Einstellungen die Freigabe
für rohe TTP-Befehle (Standard: an). Eine neuere .tmf lädst du unter demselben Namen hoch;
Felder, deren Modul fehlt, sind dann rot umrandet. Abgelegt wird in `data/tesira/` und wie
bei importierten Dateien in `data/canvas/<name>.layout.json`.

Das .tmf-Format ist nicht dokumentiert, der Leser (`web/lib/TesiraFile.php`) wurde aus einer
Beispieldatei abgeleitet. Dateien anderer Tesira-Versionen können Lücken haben.

## Oberfläche optimieren

Unter **Einstellungen → Oberfläche optimieren** (Standard für alle Geräte) oder in der Kopfzeile
der Bedienoberfläche (pro Gerät) wird die Canvas-Oberfläche neu gestaltet, ohne das Layout zu
ändern (`assets/js/optimize.js`, Stile in `assets/css/canvas.css`):

- Zusammengehörige Elemente (Kanalzug, Gruppe, Rahmen) liegen auf **Karten** mit Titel und
  festem Abstand zueinander; leere Seiten und der große Seitenrahmen entfallen.
- Neu gestaltete Bedienelemente: Fader mit Pegel-Füllung und großem Griff, Mute in Warnfarbe,
  Werte als Chips, schlanke Meter, Quellauswahl als Schaltflächen. Farben kommen aus dem
  gewählten Design.
- Der Inhalt füllt den Bildschirm; im Hochformat und auf dem Handy brechen die Karten in
  Zeilen um (senkrecht scrollen), statt winzig zu werden.

Pro Gerät zum Vergleich: `/?optimize=0` bzw. `/?optimize=1`.

### Kopfzeile der Bedienoberfläche

Oben in der Oberfläche: Verbindungsstatus, Seite, *Optimiert* an/aus, *Größe*
(Einpassen, Bildschirm füllen, Breite füllen mit Scrollen), Design, Vollbild, Einstellungen.
Mit ▴ lässt sie sich ausblenden (▾ unten rechts holt sie zurück). Die Wahl gilt pro Gerät.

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

### Wie die Brücke Werte lädt

- **Gebündelt:** Fader- und Mute-Kanäle eines mehrkanaligen Blocks (Level, Eingänge …) laufen
  über ein einziges Abo `levels` bzw. `mutes` statt über eines je Kanal. Kennt ein Block das
  Sammel-Attribut nicht, abonniert die Brücke die Kanäle automatisch einzeln. Meter laufen
  immer je Kanal (Audio-Meter kennen `levels` am Tesira 5.7 nicht zuverlässig).
- **Vorrang:** Was der Browser gerade anzeigt, wird immer zuerst abgefragt. Die Befehle gehen
  einzeln an den Tesira (er braucht ca. 18 ms je Abo).
- **Vorab:** Gleich nach dem Start abonniert die Brücke alle bedienbaren Werte der aktiven
  Oberfläche (inkl. aller Kreuzungspunkte, ohne Meter) im Hintergrund und hält sie aktuell
  (bei rund 1400 Werten dauert das etwa eine halbe Minute nach dem Start). Jede Seite
  erscheint dadurch sofort mit Werten, auch die Matrix-Mixer. Für Kreuzungspunkte gibt es im
  TTP kein Sammel-Attribut, sie werden deshalb einmal im Hintergrund einzeln abonniert.
- **Nachlauf:** Abos, die kein Browser mehr braucht (z. B. Meter nach einem Seitenwechsel),
  bleiben 20 s bestehen, damit der Rückweg sofort Werte hat.
- **Sicherheitsmodus:** Kommt der Tesira damit nicht zurecht (keine Antwort, Verbindung
  getrennt), schaltet die Brücke bis zum nächsten Neustart des Containers selbst auf die
  vorsichtige Abfrage um: keine Vorab-Abos. Im Protokoll des
  Containers steht dann „Sicherheitsmodus“.
