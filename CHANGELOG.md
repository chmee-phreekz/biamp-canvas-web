# Änderungen

Versionen nach dem Schema Major.Minor.Patch. Die aktuelle Version steht in `VERSION`.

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
