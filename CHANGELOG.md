# Änderungen

Versionen nach dem Schema Major.Minor.Patch. Die aktuelle Version steht in `VERSION`.

## 0.9.3 – 2026-12-21

Nach dem Protokoll vom echten Tesira (5.7) angepasst:
- Vorab-Abos laufen nur noch im Hintergrund, einzeln und mit niedriger Priorität. Was der
  Browser gerade anzeigt, wird immer zuerst abgefragt. Bisher standen die Anfragen einer
  Seite hinter über 1000 Vorab-Abos und kamen erst nach rund 20 s.
- Ein Befehl nach dem anderen statt bis zu 8 gleichzeitig (der Tesira braucht ca. 18 ms je
  Abo, gleichzeitiges Senden bringt im LAN nichts und hat ihn zum Stocken gebracht).
- Meter werden wieder je Kanal abonniert. Audio-Meter lehnen das Sammel-Attribut `levels`
  ab oder antworten gar nicht. Gebündelt werden nur noch Fader und Mutes.

## 0.9.2 – 2026-12-21

- Protokoll der Brücke höchstens 60 Zeilen pro Minute (bei ständigen Neuverbindungen schrieb
  0.9.0 sehr viele Zeilen, damit kommt der Container Manager der Synology schlecht zurecht).

## 0.9.1 – 2026-12-21

- Sicherheitsmodus für die Tesira-Verbindung: Antwortet der Tesira nicht mehr oder trennt er
  die Verbindung, schaltet die Brücke bis zum Neustart auf einen Befehl nach dem anderen und
  ohne Vorab-Abos um. Bleibt danach ein einzelnes Abo ohne Antwort, wird nur dieses ausgelassen,
  statt die Verbindung immer wieder neu aufzubauen. Steht im Protokoll als „Sicherheitsmodus“.
- Ein Verbindungsabbruch gilt nicht mehr fälschlich als „Sammel-Abo nicht unterstützt“.
- Zeitüberschreitung erst, wenn der Tesira 5 s lang gar nicht antwortet (ein beschäftigtes
  Gerät, das eine lange Schlange abarbeitet, wird nicht mehr getrennt).
- Nach dem Wiederverbinden werden nur noch gebrauchte Abos neu angemeldet.

## 0.9.0 – 2026-12-21

- Editor (`/editor.php`): Tesira-Datei (.tmf) hochladen, alle Module mit Instance Tag
  erscheinen als Liste (A–Z, nach gleichen Namensanfängen oder nach Art gruppiert) und
  lassen sich auf Seiten ziehen. Raster 64/128/192 mit Einrasten an Raster und Nachbarn,
  zwischen Bedienfeldern bleibt immer Abstand. „Alle platzieren“ ordnet eine ganze Gruppe an.
- Bedienfelder für Level (Fader, Mute, Wert), Quellwahl, Meter, Standard/Matrix Mixer,
  Router und Presets. „Live bedienen“ probiert die Seite direkt am Gerät aus.
- Im Hochformat und auf dem Handy brechen die Bedienfelder einer Editor-Seite um.
- Preset-Taster rufen das Preset am Gerät auf (`DEVICE recallPreset`).
- Schnelleres Laden: Die Brücke abonniert mehrkanalige Blöcke gebündelt (levels/mutes statt
  je Kanal), schickt mehrere TTP-Befehle gleichzeitig, hält alle Werte der aktiven
  Oberfläche (inkl. Kreuzungspunkte) im Voraus aktuell und behält Abos nach einem
  Seitenwechsel eine Weile, damit Seiten sofort mit Werten erscheinen.
- Umlaute in Dateinamen bleiben erhalten. Original-Design nutzt die Hintergrundfarbe der Datei.

## 0.7.4 – 2026-12-21

- Matrix-Mixer: Kreuzungspunkt-Raster auf Standard Mixer, Matrix Mixer und Router werden
  jetzt gelesen (Zeilen-/Spaltennamen, Titel „CH“/„Bus“) und live bedient: Tippen schaltet
  einen Punkt, Änderungen von anderen Geräten erscheinen sofort. Im Original- und im
  optimierten Modus, in allen Designs.
- Vorhandene, unbearbeitete Layouts werden beim ersten Aufruf automatisch neu erzeugt.

## 0.7.3 – 2026-12-21

Erste Version mit Nummer. Stand:

- Docker-Image (Apache + PHP + Tesira-Brücke) für die Synology, Einstellungen im Browser.
- Import von Biamp-Canvas-Dateien (.bcv) als bearbeitbares JSON-Layout; ein neuer Import
  überschreibt bearbeitete Layouts nicht.
- Live-Bedienung über TTP: Fader, Mute, Zahlenfelder, Meter, Quellauswahl, Seitenwahl.
- Fünf Designs (Original, Art Deco, Ulmer Schule, Clinical Futurism, Dark Industrial).
- Optimierte Ansicht: Karten, neu gestaltete Bedienelemente, Umbruch auf Tablet und Handy.
- Kopfzeile in der Oberfläche: Seite, Optimiert, Größe, Design, Vollbild.
- Versionsanzeige auf allen Seiten, Image-Tags pro Version, verlässliche Update-Anleitung.
- Getestet mit Biamp Tesira SERVER-IO, Firmware 5.7.
