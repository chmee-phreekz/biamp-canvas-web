<?php
// Testseite für Schritt 1: Fader, Mute und Meter per Instance Tag.
foreach ([__DIR__ . '/../bridge/src', __DIR__ . '/../../bridge/src'] as $lib) {
    if (is_file($lib . '/Settings.php')) {
        require_once $lib . '/Settings.php';
        require_once $lib . '/Version.php';
        require_once $lib . '/Themes.php';
        break;
    }
}
$themeSettings = Settings::load();
Themes::handleQuery();
Lang::handleQuery();
header('Content-Type: text/html; charset=utf-8');
$v = '?v=' . rawurlencode(Version::get());
?><!DOCTYPE html>
<html lang="<?php echo Lang::current(); ?>"<?php echo Themes::htmlAttrs($themeSettings); ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, user-scalable=no">
<title>Tesira Web – <?php echo t('Verbindungstest'); ?></title>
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
        <a href="settings.php"><?php echo t('Einstellungen'); ?></a>
        <a href="test.php" class="current">Test</a>
    </nav>
    <?php echo Themes::pickerHtml($themeSettings); ?>
    <?php echo Lang::pickerHtml(); ?>
    <div id="status" class="status off"><?php echo t('Keine Verbindung'); ?></div>
</header>

<main class="test">
    <section class="card">
        <h2><?php echo t('Einstellungen'); ?></h2>
        <form id="config" class="config">
            <label><?php echo t('Level-Block (Instance Tag)'); ?>

                <input name="levelTag" value="Stage_Lvl" autocomplete="off">
            </label>
            <label><?php echo t('Kanal'); ?>

                <input name="levelIndex" value="1" inputmode="numeric" size="3">
            </label>
            <label><?php echo t('Meter-Block (Instance Tag)'); ?>

                <input name="meterTag" value="AudioMeter11" autocomplete="off">
            </label>
            <label><?php echo t('Kanal'); ?>

                <input name="meterIndex" value="1" inputmode="numeric" size="3">
            </label>
            <button type="submit"><?php echo t('Übernehmen'); ?></button>
        </form>
    </section>

    <section class="card controls">
        <div class="strip">
            <div class="strip-title" id="levelTitle"></div>
            <div id="faderBox" class="fader-box"></div>
            <div id="muteBox"></div>
        </div>
        <div class="strip">
            <div class="strip-title" id="meterTitle"></div>
            <div id="meterBox" class="meter-box"></div>
        </div>
    </section>

    <section class="card">
        <h2><?php echo t('TTP-Konsole'); ?></h2>
        <form id="console" class="console-form">
            <input name="cmd" placeholder="<?php echo t('z. B. Stage_Lvl get level 1'); ?>" autocomplete="off">
            <button type="submit"><?php echo t('Senden'); ?></button>
        </form>
        <pre id="log" class="log"></pre>
    </section>
</main>

<script src="assets/js/i18n.js<?php echo $v; ?>"></script>
<script src="assets/js/tesira.js<?php echo $v; ?>"></script>
<script src="assets/js/controls.js<?php echo $v; ?>"></script>
<script>window.TESIRA_PAGE_HAS_CONNECTION = true;</script>
<script src="assets/js/status.js<?php echo $v; ?>"></script>
<script src="assets/js/test.js<?php echo $v; ?>"></script>
<script src="assets/js/theme.js<?php echo $v; ?>"></script>
</body>
</html>
