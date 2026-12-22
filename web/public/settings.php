<?php
// Einstellungen im Browser: Tesira-IP, Port, Meter-Rate, TTP-Konsole.
// Gespeichert in data/settings.json (Volume), die Brücke übernimmt sie nach ca. 2 s.
foreach ([__DIR__ . '/../bridge/src', __DIR__ . '/../../bridge/src'] as $lib) {
    if (is_file($lib . '/Settings.php')) {
        require_once $lib . '/Settings.php';
        require_once $lib . '/Version.php';
        require_once $lib . '/Themes.php';
        break;
    }
}
Themes::handleQuery();
Lang::handleQuery();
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
<html lang="<?php echo Lang::current(); ?>"<?php echo Themes::htmlAttrs($themeSettings); ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Tesira Web – <?php echo t('Einstellungen'); ?></title>
<?php echo Themes::headTags($themeSettings, $v); ?>
</head>
<body>
<header class="topbar">
    <?php echo Themes::logoHtml($v, 'index.php'); ?>

    <h1>Tesira Web <small class="version" title="Version"><?php echo htmlspecialchars(Version::label(), ENT_QUOTES, 'UTF-8'); ?></small></h1>
    <nav class="nav">
        <a href="index.php"><?php echo t('Bedienung'); ?></a>
        <a href="canvas.php"><?php echo t('Canvas-Dateien'); ?></a>
        <a href="editor.php">Editor</a>
        <a href="settings.php" class="current"><?php echo t('Einstellungen'); ?></a>
        <a href="test.php">Test</a>
    </nav>
    <?php echo Themes::pickerHtml($themeSettings); ?>
    <?php echo Lang::pickerHtml(); ?>
    <div id="status" class="status off"><?php echo t('Keine Verbindung'); ?></div>
</header>

<main class="test">
    <section class="card">
        <h2><?php echo t('Bereiche'); ?></h2>
        <nav class="modules" aria-label="<?php echo t('Bereiche'); ?>">
            <a href="index.php"><strong><?php echo t('Bedienung'); ?></strong><span><?php echo t('Die aktive Oberfläche live bedienen'); ?></span></a>
            <a href="canvas.php"><strong><?php echo t('Canvas-Dateien'); ?></strong><span><?php echo t('Dateien hochladen, aktivieren und verwalten'); ?></span></a>
            <a href="editor.php"><strong>Editor</strong><span><?php echo t('Oberflächen aus einer Tesira-Datei bauen'); ?></span></a>
            <a href="test.php"><strong>Test</strong><span><?php echo t('Verbindung prüfen, TTP-Konsole'); ?></span></a>
        </nav>
    </section>

    <section class="card" id="disclaimer">
        <h2><?php echo t('Inoffizielles Projekt'); ?></h2>
        <p><?php echo t('Tesira Web ist ein privates Nebenprojekt. Es ist unabhängig entstanden und steht in keiner Verbindung zu Biamp; es wird von Biamp weder unterstützt noch geprüft oder empfohlen.'); ?></p>
        <p class="hint"><?php echo t('„Biamp“, „Tesira“, „Biamp Canvas“ und das Biamp-Logo sind Marken bzw. Eigentum ihrer jeweiligen Inhaber und dienen hier nur als Hinweis auf die Kompatibilität.'); ?></p>
    </section>

    <section class="card">
        <h2><?php echo t('Einstellungen'); ?></h2>
        <?php if ($saved): ?>
            <p class="notice ok"><?php echo t('Gespeichert. Die Brücke übernimmt die Werte in wenigen Sekunden, der Status oben rechts zeigt das Ergebnis.'); ?></p>
        <?php endif; ?>
        <?php if ($saveFailed): ?>
            <p class="notice err"><?php echo t('Speichern fehlgeschlagen: Der Datenordner %s ist nicht beschreibbar.', '<code>' . h(Settings::dataDir()) . '</code>'); ?></p>
        <?php endif; ?>

        <form method="post" class="settings">
            <label><?php echo t('Tesira IP-Adresse oder Hostname'); ?>

                <input name="tesiraHost" value="<?php echo h($values['tesiraHost']); ?>" placeholder="<?php echo t('z. B. 192.168.1.100'); ?>" autocomplete="off" autofocus>
                <?php if (isset($errors['tesiraHost'])): ?><span class="field-err"><?php echo h($errors['tesiraHost']); ?></span><?php endif; ?>
            </label>
            <label><?php echo t('TTP-Port (Telnet)'); ?>

                <input name="tesiraPort" value="<?php echo h($values['tesiraPort']); ?>" inputmode="numeric" size="6">
                <span class="hint"><?php echo t('Standard 23'); ?></span>
                <?php if (isset($errors['tesiraPort'])): ?><span class="field-err"><?php echo h($errors['tesiraPort']); ?></span><?php endif; ?>
            </label>
            <label><?php echo t('Meter-Aktualisierung (ms)'); ?>

                <input name="meterRate" value="<?php echo h($values['meterRate']); ?>" inputmode="numeric" size="6">
                <span class="hint"><?php echo t('Standard 100. Kleinere Werte = flüssiger, aber mehr Last.'); ?></span>
                <?php if (isset($errors['meterRate'])): ?><span class="field-err"><?php echo h($errors['meterRate']); ?></span><?php endif; ?>
            </label>
            <fieldset class="settings-themes">
                <legend><?php echo t('Design (Standard für alle Geräte)'); ?></legend>
                <div class="theme-list">
                    <?php foreach (Themes::all() as $t): ?>
                        <label class="theme-option">
                            <span class="theme-head">
                                <input type="radio" name="theme" value="<?php echo h($t['id']); ?>" <?php echo $values['theme'] === $t['id'] ? 'checked' : ''; ?>>
                                <?php echo h(t($t['name'])); ?>
                            </span>
                            <?php if ($t['swatches']): ?>
                                <span class="theme-swatches"><?php foreach ($t['swatches'] as $c): ?><span style="background:<?php echo h($c); ?>"></span><?php endforeach; ?></span>
                            <?php endif; ?>
                            <span class="theme-meta"><?php echo $t['mode'] === 'light' ? t('Hell') : t('Dunkel'); ?><?php echo $t['source'] === 'custom' ? ' · ' . t('eigenes Design') : ''; ?><?php echo $t['description'] !== '' ? ' · ' . h(t($t['description'])) : ''; ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <span class="hint"><?php echo t('Oben rechts lässt sich das Design zusätzlich pro Gerät wählen (z. B. dunkel am Tablet). Eigene Designs: CSS-Datei nach %s legen, siehe docs/themes.md.', '<code>' . h(Themes::customDir()) . '</code>'); ?></span>
                <?php if (isset($errors['theme'])): ?><span class="field-err"><?php echo h($errors['theme']); ?></span><?php endif; ?>
            </fieldset>
            <fieldset class="settings-optimize">
                <legend><?php echo t('Oberfläche'); ?></legend>
                <label class="check switch">
                    <input type="checkbox" name="optimizeUi" value="1" <?php echo !empty($values['optimizeUi']) ? 'checked' : ''; ?>>
                    <strong><?php echo t('Oberfläche optimieren'); ?></strong>
                </label>
                <span class="hint"><?php echo t('Standard für alle Geräte, in der Kopfzeile der Oberfläche pro Gerät umschaltbar. Zeigt Kanalzüge und Gruppen als Karten mit neuen Bedienelementen, füllt den Bildschirm und bricht auf Tablet und Handy um. Das Layout bleibt unverändert. Zum Vergleich:'); ?>
                    <a href="index.php?optimize=0"><?php echo t('Original'); ?></a> ·
                    <a href="index.php?optimize=1"><?php echo t('optimiert'); ?></a>.</span>
            </fieldset>
            <label><?php echo t('Sprache (Standard für alle Geräte)'); ?>

                <select name="language">
                    <option value="auto"><?php echo t('Automatisch (Sprache des Browsers)'); ?></option>
                    <?php foreach (Lang::ALL as $id => $name): ?>
                        <option value="<?php echo $id; ?>"<?php echo $values['language'] === $id ? ' selected' : ''; ?>><?php echo $name; ?></option>
                    <?php endforeach; ?>
                </select>
                <span class="hint"><?php echo t('Oben rechts (DE/EN) lässt sich die Sprache pro Gerät wählen.'); ?></span>
            </label>
            <label class="check">
                <input type="checkbox" name="allowRaw" value="1" <?php echo $values['allowRaw'] ? 'checked' : ''; ?>>
                <?php echo t('TTP-Konsole auf der Testseite erlauben'); ?>

            </label>
            <div><button type="submit"><?php echo t('Speichern'); ?></button></div>
        </form>
    </section>

    <section class="card preview">
        <h2><?php echo t('Vorschau'); ?></h2>
        <div class="tabs">
            <span class="tab active"><?php echo t('Saal'); ?></span><span class="tab"><?php echo t('Foyer'); ?></span><span class="tab"><?php echo t('Bühne'); ?></span>
        </div>
        <div class="frame preview-body">
            <div class="strip">
                <div class="strip-title"><?php echo t('Mikrofon 1'); ?></div>
                <div class="fader-box"><div class="fader"><div class="fader-value">-6.0 dB</div><div class="fader-track"><div class="fader-fill" style="height:68%"></div><div class="fader-knob" style="bottom:68%"></div></div></div></div>
                <button type="button" class="toggle">Mute</button>
            </div>
            <div class="strip">
                <div class="strip-title"><?php echo t('Hintergrund'); ?></div>
                <div class="fader-box"><div class="fader active"><div class="fader-value">-20.0 dB</div><div class="fader-track"><div class="fader-fill" style="height:42%"></div><div class="fader-knob" style="bottom:42%"></div></div></div></div>
                <button type="button" class="toggle on">Mute</button>
            </div>
            <div class="strip">
                <div class="strip-title"><?php echo t('Pegel'); ?></div>
                <div class="meter-box"><div class="meter-value">-9.4 dB</div><div class="meter"><div class="meter-bar" style="height:88%"></div><div class="meter-peak" style="bottom:93%"></div></div></div>
            </div>
            <div class="strip">
                <div class="strip-title"><?php echo t('Summe'); ?></div>
                <div class="meter-box"><div class="meter-value">-24.0 dB</div><div class="meter"><div class="meter-bar" style="height:55%"></div><div class="meter-peak" style="bottom:61%"></div></div></div>
            </div>
            <div class="label-text" style="align-self:center;max-width:180px"><?php echo t('Beschriftung aus dem Canvas, z. B. „Saalton“.'); ?></div>
        </div>
    </section>
</main>

<script src="assets/js/i18n.js<?php echo $v; ?>"></script>
<script src="assets/js/tesira.js<?php echo $v; ?>"></script>
<script src="assets/js/status.js<?php echo $v; ?>"></script>
<script src="assets/js/theme.js<?php echo $v; ?>"></script>
</body>
</html>
