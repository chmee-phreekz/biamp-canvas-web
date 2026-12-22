# Tesira Web

Browser-based control interface for Biamp Tesira, as a replacement for Biamp Canvas on the
local network. It imports Canvas files (`.bcv`), has its own editor based on the Tesira file
(`.tmf`), and shows faders, mutes, sources, mixers and meters live. Plain PHP/HTML/JS in a
single Docker container, no frameworks.

Tested with Tesira SERVER-IO, firmware 5.7.

> **Unofficial project.** Tesira Web is a private side project. It is independent and is not
> affiliated with, endorsed, sponsored or supported by Biamp. "Biamp", "Tesira", "Biamp Canvas"
> and the Biamp logo are trademarks or property of their respective owners and are used here
> only to indicate compatibility.

> There is no login. Anyone who can reach the page can control the Tesira, so run it on a
> trusted local network only. Requests from other websites are rejected; a reverse proxy in front
> must therefore pass on the original `Host` header.

## Pages

All pages are linked from **Settings**. The app is available in English and German: it follows
the browser language, and each device can switch with **DE/EN** in the header.

### Control – `/`

The active interface, connected live to the Tesira. The header offers page, size, theme,
language and full screen; for imported Canvas files it also switches between the original and
an optimized view. On phones and tablets in portrait, the panels reflow.

![Control page with faders, meters, source selection, matrix mixer and presets](docs/screenshots/control.png)

### Settings – `/settings.php`

Tesira address, meter rate, default theme and language, and links to all other pages. Changes
apply after about 2 seconds, without a restart.

![Settings page](docs/screenshots/settings.png)

### Canvas files – `/canvas.php`

Upload `.bcv` files from Biamp Canvas, choose the active interface, and download or restore
layouts. Each file is converted into an editable JSON layout. A later import never overwrites
a layout you have edited. Exporting back to `.bcv` is not possible.

![Canvas files page](docs/screenshots/files.png)

### Editor – `/editor.php`

Build interfaces directly from a Tesira file, without Biamp Canvas:

1. Load the `.tmf` file. All modules with an instance tag are listed by A–Z, name or type.
2. Drag modules onto the page, or use **Place all** for a whole group. Panels snap to the grid
   (64, 128 or 192) and to each other. **Text field** adds free text.
3. Select a panel to change its title, single names (inputs, outputs, channels), channels, mute
   button and value display. Double-click a name to rename it directly.
4. **Save**, then **Activate** to use it on the control page. **Operate live** tests it on the
   device first.

Imported canvas files can be edited too: **Edit in the editor** on the files page takes the pages
over as a new interface, the original file stays unchanged.

Supported: levels, mutes, inverts, source selectors, meters, signal present, all mixers, routers,
presets, AEC and AEC inputs, delays, crossovers, EQs and filters (with response curve), feedback
suppressors, levelers, compressors, limiters, noise gates, duckers and AGC. Only what the Tesira
Text Protocol offers can be controlled; compressor threshold and ratio, for example, cannot.

![Editor with module list and grid](docs/screenshots/editor.png)

### Test – `/test.php`

Checks the connection with one fader, mute and meter (for example `Stage_Lvl`, channel 1) and
has a console for raw TTP commands such as `Stage_Lvl get level 1`.

![Test page with fader, meter and TTP console](docs/screenshots/test.png)

## Installation

Telnet (TTP, port 23) must be enabled on the Tesira. Create a `docker-compose.yml`:

```yaml
services:
  tesira-web:
    image: ghcr.io/chmee-phreekz/biamp-canvas-web:0.9.7
    container_name: tesira-web
    ports:
      - "8080:80"
    volumes:
      - ./data:/var/www/data
    restart: unless-stopped
```

- **Synology:** Container Manager → *Project* → *Create*, choose a folder and paste the YAML.
  (Searching for the image under *Registry* is unreliable with ghcr.io.)
- **Other systems:** `docker compose up -d`

Then open `http://<server-ip>:8080/settings.php` and enter the Tesira address.

**Update:** change the version number in the `image:` line and create the project again
(or run `docker compose up -d`). Container Manager does not reload `latest` if it already has a
local copy, so use a fixed version. Settings, files and custom themes stay in `data`. Versions
are listed in the [changelog](CHANGELOG.md).

## Themes

Art Deco, Ulm School, Clinical Futurism, Dark Industrial and Original (like Biamp Canvas). You
can add your own as a CSS file, see [docs/themes.md](docs/themes.md).

## Development

```
Browser ──WebSocket /ws──> Apache + PHP ──> bridge (PHP service) ──TTP/Telnet:23──> Tesira
```

The bridge keeps one connection to the Tesira and shares its subscriptions between all
browsers. The protocol is described at the top of `bridge/server.php`.

From a checkout, `docker compose up -d --build` builds the image locally. To try it without a
device, run `docker compose --profile sim up -d --build` and set the host to `simulator` and
the port to `2323`.

- Tests need only PHP: `php tests/web.php` (files, pages) and `php tests/bridge.php` (bridge
  against the simulator, about 30 seconds). GitHub Actions runs both before it builds the image.
- Every change on `main` raises `VERSION`; GitHub Actions then builds the image and the tag.
- UI texts are written in German in the code. English translations are in
  `bridge/src/lang/en.php` and `web/public/assets/js/i18n.js`.
- The `.bcv` and `.tmf` formats are undocumented. The readers in `web/lib/` were derived from
  sample files, so files from other Tesira versions may be read incompletely.

## License

Released under the [MIT License](LICENSE), Copyright (c) 2026 chmee-phreekz. You may use, change,
distribute and sell the software as long as the copyright and license notice is kept. It is
provided "as is", without warranty or liability.

The MIT License does not cover:

- **Biamp names, trademarks and logo**, including the logo and icon images in
  `web/public/assets/img/` and `web/public/favicon.ico`. They belong to their respective owners,
  and this project grants no rights to them.
- **Fonts** in `web/public/assets/fonts/`. They stay under the SIL Open Font License 1.1; the
  license text is in each font folder.
