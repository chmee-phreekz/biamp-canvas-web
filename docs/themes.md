# Designs (Themes)

Die Oberfläche bringt fünf Designs mit. Gewählt wird unter **Einstellungen → Design**
(Standard für alle Geräte) oder oben rechts in der Kopfzeile (nur für dieses Gerät,
gespeichert als Cookie). „Design: Standard“ nimmt wieder die Einstellung.

| ID | Name | Hell/Dunkel |
|---|---|---|
| `art-deco` | Art Deco | hell |
| `ulm` | Ulmer Schule | hell |
| `clinical-futurism` | Clinical Futurism | dunkel |
| `dark-industrial` | Dark Industrial | dunkel |
| `canvas` | Original (wie Biamp Canvas, Farben aus der Datei) | dunkel |

Ein Design gilt für alle Seiten: die Bedienoberfläche und die Verwaltungsseiten.
Für ein Gerät lässt es sich auch per Adresse setzen, z. B. `/?theme=ulm`
(`/?theme=` setzt zurück).

Alle Schriften liegen im Image (`assets/fonts`, SIL Open Font License), die Seite braucht
also kein Internet.

## Eigenes Design hinzufügen

Ein Design ist **eine CSS-Datei**. Es gibt zwei Wege:

1. **Ohne neues Image:** Datei in den Datenordner legen, auf der Synology also in den
   Ordner, der als `/var/www/data` eingebunden ist, Unterordner `themes/`, z. B.
   `themes/mein-design.css`. Es erscheint sofort in der Auswahl.
2. **Fest im Projekt:** Datei nach `web/public/assets/css/themes/` legen und committen.

Der Dateiname ohne `.css` ist die ID (nur Kleinbuchstaben, Ziffern, `-` und `_`).
Eine eigene Datei mit derselben ID ersetzt ein mitgeliefertes Design.

Am Anfang steht ein Kommentar mit den Angaben für die Auswahl:

```css
/* @theme
 * name: Mein Design
 * mode: dark
 * description: Kurzer Satz für die Auswahl
 * swatches: #101010 #202020 #e0e0e0 #ff8800
 */
@import url("/assets/css/themes/_base.css");
:root {
    --bg: #101010;
    --fg: #e0e0e0;
    --accent: #ff8800;
    /* … weitere Variablen, siehe unten … */
}
```

Am einfachsten kopiert man ein vorhandenes Design und ändert die Werte (bei einer Datei
im Datenordner den `@import` wie oben mit `/assets/css/themes/_base.css` schreiben).
`_base.css` enthält die Regeln für die Bedienoberfläche und lädt die Standardwerte aus
`assets/css/tokens.css`; was ein Design nicht setzt, kommt von dort. Zusätzliche Regeln
(Zierlinien usw.) sind erlaubt; `html[data-theme="<id>"]` und
`html[data-theme-mode="light|dark"]` stehen dafür bereit. Schriften aus `/assets/fonts/`
können per Namen benutzt werden (Barlow, IBM Plex Sans, IBM Plex Sans Condensed,
IBM Plex Mono, Jost, JetBrains Mono, Josefin Sans, Poiret One).

## Variablen

**Grundfarben:** `--bg`, `--fg`, `--muted`, `--surface`, `--surface-2` (vertiefte Flächen),
`--edge`, `--edge-strong`, `--accent`, `--on-accent`, `--focus`, `--danger`, `--on-danger`,
`--ok`, `--warn`, `--err`, `--on-status`

**Schrift:** `--font`, `--font-display`, `--font-mono`, `--font-size`, `--value-font`,
`--title-size|weight|spacing|transform`, `--heading-size|weight|spacing|transform|color`,
`--label-size|spacing|transform`

**Formen:** `--radius`, `--radius-lg`, `--border-w`, `--card-bg`, `--card-border`,
`--card-shadow`, `--page-texture` (Hintergrundbild/-muster)

**Kopfzeile:** `--topbar-bg`, `--topbar-fg`, `--topbar-edge`, `--nav-fg`, `--nav-active-bg`,
`--nav-active-fg`

**Buttons/Felder:** `--btn-bg`, `--btn-fg`, `--btn-edge`, `--btn-bg-active`, `--btn-shadow`,
`--btn-transform`, `--btn-spacing`, `--btn-weight`, `--input-bg`, `--input-fg`, `--input-edge`

**Fader:** `--fader-width`, `--fader-track-bg`, `--fader-track-edge`, `--fader-track-radius`,
`--fader-ticks` (Skala, Gradient oder `none`), `--fader-fill`, `--fader-fill-width`,
`--fader-knob-height`, `--fader-knob-bg`, `--fader-knob-edge`, `--fader-knob-radius`,
`--fader-knob-shadow`, `--fader-knob-line` (Mittellinie), `--fader-knob-active`

**Toggle/Mute:** `--toggle-bg`, `--toggle-fg`, `--toggle-edge`, `--toggle-on-bg`,
`--toggle-on-fg`, `--toggle-on-edge`, `--toggle-on-shadow`

**Meter:** `--meter-width`, `--meter-bg`, `--meter-edge`, `--meter-radius`, `--meter-low`,
`--meter-mid`, `--meter-high`, `--meter-peak`, `--meter-segments` (Segmentlücken oder `none`)

**Reiter/Rahmen:** `--frame-bg`, `--frame-edge`, `--frame-title-fg`, `--label-fg`,
`--tab-bg`, `--tab-fg`, `--tab-active-bg`, `--tab-active-fg`

**Nur Bedienoberfläche** (aus `_base.css`): `--cv-stage-bg`, `--cv-panel-bg`, `--cv-panel-edge`,
`--cv-panel-shadow`, `--cv-panel-radius`, `--cv-scale-fg`, `--cv-edit-bg`, `--cv-edit-fg`,
`--cv-edit-edge`, `--cv-led-off`, `--cv-led-on`, `--cv-led-on-glow`, `--cv-led-edge`,
`--cv-group-edge`, `--cv-frame-bg`, `--cv-pager-bg`, `--cv-pager-edge`, sowie die Maße aus
`canvas.css`: `--t-thumb-w`, `--t-thumb-h`, `--t-track-width`, `--t-led-size`

## Klassen

Die Bedienoberfläche (index.php) baut ihre Elemente mit den Klassen aus
`assets/css/canvas.css` (Kopfkommentar dort): `.cv-fader`, `.cv-toggle`, `.cv-button`,
`.cv-meter`, `.cv-grid`, `.cv-pager`/`.cv-page`, `.cv-static`, `.cv-group`, `.cv-frame`,
`.cv-edit` usw., Zustände `.is-on`, `.is-active`, `.is-unknown`. Die Verwaltungsseiten
nutzen `.fader`, `.toggle`, `.meter`, `.tabs`/`.tab`, `.frame`, `.card`.

Das Design „Original“ (`canvas.css`) ist eigenständig und nutzt die Farben aus der
Canvas-Datei (`--f-*`). Die übrigen Designs ignorieren diese Farben bewusst.
