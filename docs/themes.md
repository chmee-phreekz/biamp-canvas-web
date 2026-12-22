# Themes

The interface comes with five themes. Choose one under **Settings → Theme** (default for all
devices) or at the top right in the header (this device only, stored as a cookie).
“Theme: default” returns to the setting.

| ID | Name | Light/dark |
|---|---|---|
| `art-deco` | Art Deco | light |
| `ulm` | Ulm School | light |
| `clinical-futurism` | Clinical Futurism | dark |
| `dark-industrial` | Dark Industrial | dark |
| `canvas` | Original (like Biamp Canvas, colors from the file) | dark |

A theme applies to all pages: the control interface and the management pages. A device can also
set it by address, e.g. `/?theme=ulm` (`/?theme=` resets it).

All fonts are part of the image (`assets/fonts`, SIL Open Font License), so the site does not
need internet access.

## Adding your own theme

A theme is **one CSS file**. There are two ways:

1. **Without a new image:** put the file into the `themes/` subfolder of the data folder (the
   one mounted as `/var/www/data`), e.g. `themes/my-theme.css`. It appears in the list
   immediately.
2. **As part of the project:** put the file into `web/public/assets/css/themes/` and commit it.

The file name without `.css` is the ID (lowercase letters, digits, `-` and `_` only). A custom
file with the same ID replaces a built-in theme.

The file starts with a comment that describes it for the list:

```css
/* @theme
 * name: My theme
 * mode: dark
 * description: Short sentence for the list
 * swatches: #101010 #202020 #e0e0e0 #ff8800
 */
@import url("/assets/css/themes/_base.css");
:root {
    --bg: #101010;
    --fg: #e0e0e0;
    --accent: #ff8800;
    /* … more variables, see below … */
}
```

The easiest way is to copy an existing theme and change its values (for a file in the data
folder, write the `@import` as above with `/assets/css/themes/_base.css`). `_base.css` contains
the rules for the control interface and loads the defaults from `assets/css/tokens.css`;
anything a theme does not set comes from there. Additional rules (decorative lines etc.) are
allowed; use `html[data-theme="<id>"]` and `html[data-theme-mode="light|dark"]` for them. Fonts
from `/assets/fonts/` can be used by name (Barlow, IBM Plex Sans, IBM Plex Sans Condensed,
IBM Plex Mono, Jost, JetBrains Mono, Josefin Sans, Poiret One).

## Variables

**Base colors:** `--bg`, `--fg`, `--muted`, `--surface`, `--surface-2` (recessed areas),
`--edge`, `--edge-strong`, `--accent`, `--on-accent`, `--focus`, `--danger`, `--on-danger`,
`--ok`, `--warn`, `--err`, `--on-status`

**Type:** `--font`, `--font-display`, `--font-mono`, `--font-size`, `--value-font`,
`--title-size|weight|spacing|transform`, `--heading-size|weight|spacing|transform|color`,
`--label-size|spacing|transform`

**Shapes:** `--radius`, `--radius-lg`, `--border-w`, `--card-bg`, `--card-border`,
`--card-shadow`, `--page-texture` (background image/pattern)

**Header:** `--topbar-bg`, `--topbar-fg`, `--topbar-edge`, `--nav-fg`, `--nav-active-bg`,
`--nav-active-fg`

**Buttons/inputs:** `--btn-bg`, `--btn-fg`, `--btn-edge`, `--btn-bg-active`, `--btn-shadow`,
`--btn-transform`, `--btn-spacing`, `--btn-weight`, `--input-bg`, `--input-fg`, `--input-edge`

**Faders:** `--fader-width`, `--fader-track-bg`, `--fader-track-edge`, `--fader-track-radius`,
`--fader-ticks` (scale, gradient or `none`), `--fader-fill`, `--fader-fill-width`,
`--fader-knob-height`, `--fader-knob-bg`, `--fader-knob-edge`, `--fader-knob-radius`,
`--fader-knob-shadow`, `--fader-knob-line` (center line), `--fader-knob-active`

**Toggle/Mute:** `--toggle-bg`, `--toggle-fg`, `--toggle-edge`, `--toggle-on-bg`,
`--toggle-on-fg`, `--toggle-on-edge`, `--toggle-on-shadow`

**Meters:** `--meter-width`, `--meter-bg`, `--meter-edge`, `--meter-radius`, `--meter-low`,
`--meter-mid`, `--meter-high`, `--meter-peak`, `--meter-segments` (segment gaps or `none`)

**Tabs/frames:** `--frame-bg`, `--frame-edge`, `--frame-title-fg`, `--label-fg`,
`--tab-bg`, `--tab-fg`, `--tab-active-bg`, `--tab-active-fg`

**Control interface only** (from `_base.css`): `--cv-stage-bg`, `--cv-panel-bg`, `--cv-panel-edge`,
`--cv-panel-shadow`, `--cv-panel-radius`, `--cv-scale-fg`, `--cv-edit-bg`, `--cv-edit-fg`,
`--cv-edit-edge`, `--cv-led-off`, `--cv-led-on`, `--cv-led-on-glow`, `--cv-led-edge`,
`--cv-group-edge`, `--cv-frame-bg`, `--cv-pager-bg`, `--cv-pager-edge`, and the dimensions from
`canvas.css`: `--t-thumb-w`, `--t-thumb-h`, `--t-track-width`, `--t-led-size`

## Classes

The control interface (index.php) builds its elements with the classes from
`assets/css/canvas.css` (see the comment at the top of that file): `.cv-fader`, `.cv-toggle`,
`.cv-button`, `.cv-meter`, `.cv-grid`, `.cv-pager`/`.cv-page`, `.cv-static`, `.cv-group`,
`.cv-frame`, `.cv-edit`, `.cv-lamp`, `.cv-graph` etc., with the states `.is-on`, `.is-active`,
`.is-unknown` and `.is-na` (not available in the Tesira Text Protocol). The
management pages use `.fader`, `.toggle`, `.meter`, `.tabs`/`.tab`, `.frame` and `.card`.

The “Original” theme (`canvas.css`) stands alone and uses the colors from the Canvas file
(`--f-*`). The other themes ignore these colors on purpose.
