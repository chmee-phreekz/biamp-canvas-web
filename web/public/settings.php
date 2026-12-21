<?php
// Einstellungen im Browser: Tesira-IP, Port, Meter-Rate, TTP-Konsole.
// Gespeichert in data/settings.json (Volume), die Brücke übernimmt sie nach ca. 2 s.
foreach ([__DIR__ . '/../bridge/src', __DIR__ . '/../../bridge/src'] as $lib) {
    if (is_file($lib . '/Settings.php')) {
        require $lib . '/Settings.php';
        require $lib . '/Version.php';
        require $lib . '/Themes.php';
        break;
    }
}
Themes::handleQuery();
header('Content-Type: text/html; charset=utf-8');

function h($s)
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

$values = Settings::load();
$errors = [];
$saved = false;
$saveFailed = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    list($clean, $errors) = Settings::validate($_POST);
    $values = $clean;
    if (!$errors) {
        if (Settings::save($clean)) {
            header('Location: settings.php?saved=1', true, 303);
            exit;
        }
        $saveFailed = true;
    }
}
$saved = isset($_GET['saved']);
$v = '?v=' . rawurlencode(Version::get());
$themeSettings = $saved || !$_POST ? Settings::load() : $values;
?><!DOCTYPE html>
<html lang="de"<?php echo Themes::htmlAttrs($themeSettings); ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Tesira Web – Einstellungen</title>
<?php echo Themes::headTags($themeSettings, $v); ?>
</head>
<body>
<header class="topbar">
    <h1>Tesira Web <small class="version" title="Version"><?php echo htmlspecialchars(Version::label(), ENT_QUOTES, 'UTF-8'); ?></small></h1>
    <nav class="nav">
        <a href="index.php">Bedienung</a>
        <a href="canvas.php">Canvas-Dateien</a>
        <a href="editor.php">Editor</a>
        <a href="settings.php" class="current">Einstellungen</a>
        <a href="test.php">Test</a>
    </nav>
    <?php echo Themes::pickerHtml($themeSettings); ?>
    <div id="status" class="status off">Keine Verbindung</div>
</header>

<main class="test">
    <section class="card">
        <h2>Einstellungen</h2>
        <?php if ($saved): ?>
            <p class="notice ok">Gespeichert. Die Brücke übernimmt die Werte in wenigen Sekunden, der Status oben rechts zeigt das Ergebnis.</p>
        <?php endif; ?>
        <?php if ($saveFailed): ?>
            <p class="notice err">Speichern fehlgeschlagen: Der Datenordner <code><?php echo h(Settings::dataDir()); ?></code> ist nicht beschreibbar.</p>
        <?php endif; ?>

        <form method="post" class="settings">
            <label>Tesira IP-Adresse oder Hostname
                <input name="tesiraHost" value="<?php echo h($values['tesiraHost']); ?>" placeholder="z. B. 192.168.1.100" autocomplete="off" autofocus>
                <?php if (isset($errors['tesiraHost'])): ?><span class="field-err"><?php echo h($errors['tesiraHost']); ?></span><?php endif; ?>
            </label>
            <label>TTP-Port (Telnet)
                <input name="tesiraPort" value="<?php echo h($values['tesiraPort']); ?>" inputmode="numeric" size="6">
                <span class="hint">Standard 23</span>
                <?php if (isset($errors['tesiraPort'])): ?><span class="field-err"><?php echo h($errors['tesiraPort']); ?></span><?php endif; ?>
            </label>
            <label>Meter-Aktualisierung (ms)
                <input name="meterRate" value="<?php echo h($values['meterRate']); ?>" inputmode="numeric" size="6">
                <span class="hint">Standard 100. Kleinere Werte = flüssiger, aber mehr Last.</span>
                <?php if (isset($errors['meterRate'])): ?><span class="field-err"><?php echo h($errors['meterRate']); ?></span><?php endif; ?>
            </label>
            <fieldset class="settings-themes">
                <legend>Design (Standard für alle Geräte)</legend>
                <div class="theme-list">
                    <?php foreach (Themes::all() as $t): ?>
                        <label class="theme-option">
                            <span class="theme-head">
                                <input type="radio" name="theme" value="<?php echo h($t['id']); ?>" <?php echo $values['theme'] === $t['id'] ? 'checked' : ''; ?>>
                                <?php echo h($t['name']); ?>
                            </span>
                            <?php if ($t['swatches']): ?>
                                <span class="theme-swatches"><?php foreach ($t['swatches'] as $c): ?><span style="background:<?php echo h($c); ?>"></span><?php endforeach; ?></span>
                            <?php endif; ?>
                            <span class="theme-meta"><?php echo $t['mode'] === 'light' ? 'Hell' : 'Dunkel'; ?><?php echo $t['source'] === 'custom' ? ' · eigenes Theme' : ''; ?><?php echo $t['description'] !== '' ? ' · ' . h($t['description']) : ''; ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <span class="hint">Oben rechts lässt sich das Design zusätzlich pro Gerät wählen (z. B. dunkel am Tablet). Eigene Themes: CSS-Datei nach <code><?php echo h(Themes::customDir()); ?></code> legen, siehe docs/themes.md.</span>
                <?php if (isset($errors['theme'])): ?><span class="field-err"><?php echo h($errors['theme']); ?></span><?php endif; ?>
            </fieldset>
            <fieldset class="settings-optimize">
                <legend>Oberfläche</legend>
                <label class="check switch">
                    <input type="checkbox" name="optimizeUi" value="1" <?php echo !empty($values['optimizeUi']) ? 'checked' : ''; ?>>
                    <strong>Oberfläche optimieren</strong>
                </label>
                <span class="hint">Standard für alle Geräte; jedes Gerät kann es in der Kopfzeile der Oberfläche
                    selbst umschalten. Gestaltet die Canvas-Oberfläche neu, das Layout bleibt unverändert:
                    Kanalzüge und Gruppen als Karten mit festen Abständen, neue Fader, Taster, Meter und
                    Quellauswahl in den Farben des Designs, füllt den Bildschirm und bricht auf Tablet
                    und Handy in Zeilen um.
                    Zum Vergleich auf einem Gerät: <a href="index.php?optimize=0">Original</a> ·
                    <a href="index.php?optimize=1">optimiert</a>.</span>
            </fieldset>
            <label class="check">
                <input type="checkbox" name="allowRaw" value="1" <?php echo $values['allowRaw'] ? 'checked' : ''; ?>>
                TTP-Konsole auf der Testseite erlauben
            </label>
            <div><button type="submit">Speichern</button></div>
        </form>
    </section>

    <section class="card preview">
        <h2>Vorschau</h2>
        <div class="tabs">
            <span class="tab active">Saal</span><span class="tab">Foyer</span><span class="tab">Bühne</span>
        </div>
        <div class="frame preview-body">
            <div class="strip">
                <div class="strip-title">Mikrofon 1</div>
                <div class="fader-box"><div class="fader"><div class="fader-value">-6.0 dB</div><div class="fader-track"><div class="fader-fill" style="height:68%"></div><div class="fader-knob" style="bottom:68%"></div></div></div></div>
                <button type="button" class="toggle">Mute</button>
            </div>
            <div class="strip">
                <div class="strip-title">Hintergrund</div>
                <div class="fader-box"><div class="fader active"><div class="fader-value">-20.0 dB</div><div class="fader-track"><div class="fader-fill" style="height:42%"></div><div class="fader-knob" style="bottom:42%"></div></div></div></div>
                <button type="button" class="toggle on">Mute</button>
            </div>
            <div class="strip">
                <div class="strip-title">Pegel</div>
                <div class="meter-box"><div class="meter-value">-9.4 dB</div><div class="meter"><div class="meter-bar" style="height:88%"></div><div class="meter-peak" style="bottom:93%"></div></div></div>
            </div>
            <div class="strip">
                <div class="strip-title">Summe</div>
                <div class="meter-box"><div class="meter-value">-24.0 dB</div><div class="meter"><div class="meter-bar" style="height:55%"></div><div class="meter-peak" style="bottom:61%"></div></div></div>
            </div>
            <div class="label-text" style="align-self:center;max-width:180px">Beschriftung aus dem Canvas, z. B. „Saalton“.</div>
        </div>
    </section>
</main>

<script src="assets/js/tesira.js<?php echo $v; ?>"></script>
<script src="assets/js/status.js<?php echo $v; ?>"></script>
<script src="assets/js/theme.js<?php echo $v; ?>"></script>
</body>
</html>
