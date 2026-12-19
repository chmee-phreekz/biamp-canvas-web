# Tesira Web

Bedienoberfläche für Biamp Tesira im Browser – als Ersatz für Biamp Canvas im lokalen Netz.
Reines PHP/HTML/JS, keine Frameworks, kein NPM, kein Composer.

**Stand: Schritt 1** – Verbindung zum Tesira und eine Testseite mit Fader, Mute und Meter.
Der Import von Canvas-Dateien (`.bcv`) folgt in Schritt 2.

## Aufbau

```
Browser ──WebSocket /ws──> web (Apache + PHP) ──> bridge (PHP-Dienst) ──TTP/Telnet:23──> Tesira
```

- **web**: liefert die Webseite aus und leitet `/ws` an die Brücke weiter. Port 8080.
- **bridge**: hält eine dauerhafte TTP-Verbindung zum Tesira, meldet Subscriptions an
  (Werte und Meter), verteilt Änderungen an alle offenen Browser und verbindet sich nach
  Abbrüchen selbst neu. Mehrere Browser teilen sich dieselben Subscriptions.
- **simulator** (optional): ein einfacher Tesira-Nachbau zum Testen ohne Gerät.

## Installation auf der Synology

1. Den Ordner auf die Synology kopieren, z. B. nach `/volume1/docker/tesira-web`.
2. `.env.example` nach `.env` kopieren und `TESIRA_HOST` auf die IP des Tesira setzen.
3. Im **Container Manager** → *Projekt* → *Erstellen*, Pfad auf den Ordner setzen,
   die vorhandene `docker-compose.yml` verwenden und starten.
   Alternativ per SSH: `docker compose up -d --build`
4. Im Browser `http://<synology-ip>:8080` öffnen.

Am Tesira muss **Telnet (TTP)** erlaubt sein (Standard). Die Brücke spricht Port 23 an.

## Einstellungen (`.env`)

| Variable      | Standard        | Bedeutung                                         |
|---------------|-----------------|---------------------------------------------------|
| `TESIRA_HOST` | `192.168.1.100` | IP oder Hostname des Tesira                       |
| `TESIRA_PORT` | `23`            | TTP-Port (Telnet)                                 |
| `WEB_PORT`    | `8080`          | Port der Webseite auf der Synology                |
| `METER_RATE`  | `100`           | Meter-Aktualisierung in ms                        |
| `ALLOW_RAW`   | `1`             | TTP-Konsole auf der Testseite erlauben (`0` = aus) |

## Testen ohne Tesira

```
TESIRA_HOST=simulator TESIRA_PORT=2323 docker compose --profile sim up -d --build
```

Ohne Docker geht es auch direkt mit PHP:

```
php tools/tesira-sim.php 127.0.0.1:2323
TESIRA_HOST=127.0.0.1 TESIRA_PORT=2323 php bridge/server.php
```

## Testseite

Die Startseite zeigt einen Fader mit Mute-Button für einen Level-Block (Standard:
`Pemb_BG_Lvl`, Kanal 1) und ein Meter (Standard: `AudioMeter11`, Kanal 1). Instance Tags
und Kanäle lassen sich oben ändern und werden im Browser gespeichert. Die TTP-Konsole
schickt beliebige Befehle, z. B. `Pemb_BG_Lvl get level 1`.

## Protokoll Browser ↔ Brücke

JSON über WebSocket, siehe Kopf von `bridge/server.php`.
