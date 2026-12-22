# Changelog

Versions follow Major.Minor.Patch. The current version is in `VERSION`.

## 0.9.7 – 2026-12-22

Review and hardening before 1.0. No new features, the pages look the same.
The project is now released under the MIT License.

Fixed:

- Two faders can be moved at the same time with two fingers. Before, both followed the first finger.
- If the Tesira rejects a change or the connection is down, faders, mutes and other controls go
  back to the actual value. Before, a mute button could show "muted" although the channel was open.
- Commands sent while the Tesira is disconnected fail immediately. Before, they could be carried
  out later, when the connection was back.
- Preset buttons work when the TTP console is switched off in the settings.
- One malformed message could end the bridge for all devices.
- After network or VPN drops the bridge could permanently stop sending single commands. The safe
  mode now only reacts to real overload and ends when the Tesira restarts or the network drops.
- The meter rate from the settings applies immediately, not only to newly opened pages.
- Tablets notice a dead connection (Wi-Fi gone, server off) within about 25 seconds and reconnect.
- One faulty element in a hand-edited layout no longer leaves the page incomplete.
- Files that are too large are reported as such.

Hardened:

- Other websites can no longer control the Tesira or change settings through a browser on the same
  network. Scripts from other sources are blocked, the pages cannot be embedded elsewhere.
- Operating the controls goes before queries and subscriptions; while dragging, only the latest
  fader value is sent if the Tesira is busy. Commands are still sent one at a time.
- The bridge runs without root rights, drops devices that no longer respond and limits message sizes.
- Uploads are checked more strictly, all files are written completely or not at all.
- Much less container log: only failed page requests, only the first failed connection attempt.
- The container stops at once instead of waiting for open connections.

Internal: shared page frame, start-up and control building blocks instead of copies; automatic
tests that run before every image build.

## 0.9.6 – 2026-12-22

- Logo at the top left of all pages; on every page except the control page it links to the
  control page.
- Notice in the README and on the settings page: private side project, not affiliated with Biamp.
- Icons for the browser tab and for the home screen of phones and tablets.

## 0.9.5 – 2026-12-22

- Canvas import reads all control types: signal-present LEDs, response curves, crossovers, EQs and
  filters, dynamics, delays, AEC inputs, gating and gain-sharing auto mixers, inverts. Layouts
  that were not edited by hand are re-created automatically.
- Preset buttons from Canvas files now recall their preset (by name). They had no function before.
- Editor panels for all modules that can be controlled over the Tesira Text Protocol, including
  ducker and AGC, which Biamp Canvas does not offer.
- Editor: imported canvas files can be taken over and edited (move, resize, rename). The original
  file stays unchanged.
- Editor: every single name in a panel can be changed (inputs, outputs, channels, presets), in the
  properties or by double-click. New text fields.
- Response curves for EQs, filters, crossovers and feedback suppressors, calculated from the
  parameters on the device.
- Attributes without subscription (bypass, threshold, frequency etc.) are queried every few
  seconds with low priority, and right after a change.
- Controls the protocol does not offer (compressor threshold and ratio, sending command strings)
  are shown greyed out.
- Optimized view: labels shrink instead of being cut off, buttons and fields no longer overlap in
  narrow channels, very wide pages wrap instead of becoming tiny.

## 0.9.4 – 2026-12-21

- The app is available in German and English. It follows the browser language; the default can
  be set in the settings, and each device can switch with DE/EN in the header.
- The settings page links to all other pages (control, canvas files, editor, test).
- The header of the settings, files and test pages wraps on phones instead of being cut off.
- The test page starts with `Stage_Lvl` as its example fader.
- Shorter README in English with screenshots; changelog and theme guide in English.

## 0.9.3 – 2026-12-21

Adjusted after a log from a real Tesira (5.7):
- Advance subscriptions only run in the background, one at a time and with low priority. What
  the browser is showing is always queried first. Previously, the requests of a page waited
  behind more than 1000 advance subscriptions and arrived after about 20 s.
- One command after the other instead of up to 8 at once (the Tesira needs about 18 ms per
  subscription; sending in parallel gains nothing on a LAN and made it stall).
- Meters are subscribed per channel again. Audio meters reject the group attribute `levels` or
  do not answer at all. Only faders and mutes are still grouped.

## 0.9.2 – 2026-12-21

- The bridge log is limited to 60 lines per minute (with constant reconnects, 0.9.0 wrote so
  many lines that Synology Container Manager struggled).

## 0.9.1 – 2026-12-21

- Safe mode for the Tesira connection: if the Tesira stops answering or closes the connection,
  the bridge switches to one command at a time and no advance subscriptions until it is
  restarted. If a single subscription still gets no answer, only that one is skipped instead of
  reconnecting again and again. The log shows this as “Sicherheitsmodus”.
- A lost connection is no longer mistaken for “group subscription not supported”.
- Timeout only after the Tesira has not answered at all for 5 s (a busy device working through a
  long queue is no longer disconnected).
- After reconnecting, only subscriptions still in use are renewed.

## 0.9.0 – 2026-12-21

- Editor (`/editor.php`): upload a Tesira file (.tmf); all modules with an instance tag are
  listed (A–Z, grouped by common name prefix, or by type) and can be dragged onto pages. Grid of
  64/128/192 with snapping to grid and neighbors, always with a gap between panels. “Place all”
  arranges a whole group.
- Panels for levels (fader, mute, value), source selection, meters, standard/matrix mixers,
  routers and presets. “Operate live” tries the page directly on the device.
- Panels of an editor page reflow in portrait and on phones.
- Preset buttons recall the preset on the device (`DEVICE recallPreset`).
- Faster loading: the bridge groups subscriptions of multi-channel blocks (levels/mutes instead
  of one per channel), sends several TTP commands at once, keeps all values of the active
  interface (including crosspoints) up to date in advance, and holds subscriptions for a while
  after a page change so that pages appear with values immediately.
- Umlauts in file names are kept. The original theme uses the background color from the file.

## 0.7.4 – 2026-12-21

- Matrix mixers: crosspoint grids on standard mixers, matrix mixers and routers are now read
  (row/column names, “CH”/“Bus” titles) and operated live: a tap switches a point, and changes
  from other devices appear immediately. In original and optimized mode, in all themes.
- Existing unedited layouts are recreated automatically on first use.

## 0.7.3 – 2026-12-21

First numbered version:

- Docker image (Apache + PHP + Tesira bridge) for Synology, settings in the browser.
- Import of Biamp Canvas files (.bcv) as an editable JSON layout; a new import does not
  overwrite edited layouts.
- Live control over TTP: faders, mutes, number fields, meters, source selection, pages.
- Five themes (Original, Art Deco, Ulm School, Clinical Futurism, Dark Industrial).
- Optimized view: cards, redesigned controls, reflow on tablets and phones.
- Header in the interface: page, optimized, size, theme, full screen.
- Version shown on all pages, image tags per version, reliable update instructions.
- Tested with Biamp Tesira SERVER-IO, firmware 5.7.
