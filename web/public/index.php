<?php
// Bedienoberfläche: zeigt die aktive Canvas-Datei.
foreach ([__DIR__ . '/../bridge/src', __DIR__ . '/../../bridge/src'] as $lib) {
    if (is_file($lib . '/Settings.php')) {
        require_once $lib . '/Settings.php';
        require_once $lib . '/Version.php';
        require_once $lib . '/Themes.php';
        break;
    }
}
foreach ([__DIR__ . '/../lib', __DIR__ . '/../../lib'] as $lib) {
    if (is_file($lib . '/CanvasStore.php')) { require_once $lib . '/CanvasStore.php'; break; }
}
$themeSettings = Settings::load();
Themes::handleQuery();
Lang::handleQuery();
$theme = Themes::current($themeSettings);
// Optimierte Ansicht: Einstellung, für Vergleiche per ?optimize=0/1 übersteuerbar
$optimize = !empty($themeSettings['optimizeUi']);
if (isset($_GET['optimize'])) {
    $optimize = $_GET['optimize'] === '1';
}
$activeFile = class_exists('CanvasStore') ? (string)CanvasStore::getActive() : '';
header('Content-Type: text/html; charset=utf-8');
$v = '?v=' . rawurlencode(Version::get());
$h = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
?><!DOCTYPE html>
<html lang="<?php echo Lang::current(); ?>"<?php echo Themes::htmlAttrs($themeSettings); ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, user-scalable=no">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<title>Tesira Web</title>
<?php // Design: Einstellungen > Gerät (Cookie, auch per ?theme=<id>), siehe docs/themes.md ?>
<?php echo Themes::iconTags($v); ?>
<link rel="stylesheet" href="assets/fonts/fonts.css<?php echo $v; ?>">
<link rel="stylesheet" href="assets/css/canvas.css<?php echo $v; ?>">
<?php if ($theme): ?>
<link rel="stylesheet" id="theme-css" href="<?php echo htmlspecialchars($theme['url'], ENT_QUOTES, 'UTF-8'); ?>">
<?php endif; ?>
</head>
<body class="cv-body has-header">
<header class="cv-header" id="header">
    <?php echo Themes::logoHtml($v); ?>

    <span id="status" class="cv-status off" title="<?php echo t('Verbindung'); ?>">●</span>
    <strong class="cv-h-title" title="<?php echo t('Aktive Canvas-Datei'); ?>"><?php echo $h($activeFile !== '' ? $activeFile : 'Tesira Web'); ?></strong>
    <span class="cv-h-version" title="Tesira Web"><?php echo $h(Version::label()); ?></span>
    <label class="cv-h-item"><span><?php echo t('Seite'); ?></span><select id="hView" aria-label="<?php echo t('Seite'); ?>"></select></label>
    <label class="cv-h-item cv-h-check" title="<?php echo t('Aufgeräumte Ansicht mit größeren Bedienelementen'); ?>">
        <input type="checkbox" id="hOptimize"><span><?php echo t('Optimiert'); ?></span></label>
    <label class="cv-h-item" title="<?php echo t('Wie die Seite in das Fenster passt'); ?>"><span><?php echo t('Größe'); ?></span>
        <select id="hMode" aria-label="<?php echo t('Größe'); ?>">
            <option value="fit"><?php echo t('Einpassen'); ?></option>
            <option value="fill"><?php echo t('Bildschirm füllen'); ?></option>
            <option value="width"><?php echo t('Breite füllen (scrollen)'); ?></option>
        </select></label>
    <span class="cv-h-item cv-h-theme"><?php echo Themes::pickerHtml($themeSettings); ?></span>
    <?php echo Lang::pickerHtml(); ?>

    <span class="cv-h-spacer"></span>
    <button type="button" class="cv-h-btn" id="hFull" title="<?php echo t('Vollbild'); ?>">⛶</button>
    <a href="settings.php" class="cv-h-btn" title="<?php echo t('Einstellungen und Canvas-Dateien'); ?>">⚙</a>
    <button type="button" class="cv-h-btn" id="hHide" title="<?php echo t('Kopfzeile ausblenden'); ?>">▴</button>
</header>
<div id="app" class="cv-root">
    <div id="message" class="cv-message"><?php echo t('Lade Oberfläche …'); ?></div>
</div>
<div class="cv-toolbar">
    <span id="status2" class="cv-status off" title="<?php echo t('Verbindung'); ?>">●</span>
    <button type="button" class="cv-menu" id="hShow" title="<?php echo t('Kopfzeile einblenden'); ?>">▾</button>
</div>

<script src="assets/js/i18n.js<?php echo $v; ?>"></script>
<script src="assets/js/tesira.js<?php echo $v; ?>"></script>
<script src="assets/js/canvas.js<?php echo $v; ?>"></script>
<script src="assets/js/canvas-graph.js<?php echo $v; ?>"></script>
<script src="assets/js/optimize.js<?php echo $v; ?>"></script>
<script src="assets/js/header.js<?php echo $v; ?>"></script>
<script src="assets/js/theme.js<?php echo $v; ?>"></script>
<script>window.TESIRA_OPTIMIZE = <?php echo $optimize ? 'true' : 'false'; ?>;</script>
<script>
(function () {
    var conn = new TesiraConnection();
    var dots = [document.getElementById('status'), document.getElementById('status2')];
    var app = document.getElementById('app');
    conn.onStatus(function (open, ok, host, configured) {
        var cls = 'cv-status ' + (!open ? 'off' : (configured === false || !ok ? 'warn' : 'on'));
        var title = !open ? tr('Brücke nicht erreichbar') : (configured === false ? tr('Tesira-IP nicht eingestellt')
            : (ok ? tr('Verbunden mit {0}', host) : tr('Warte auf Tesira {0}', host || '')));
        for (var d = 0; d < dots.length; d++) { dots[d].className = cls; dots[d].title = title; }
        if (open && ok) { app.classList.remove('is-offline'); } else { app.classList.add('is-offline'); }
    });

    var ui = CanvasHeader({ app: app, conn: conn, optimizeDefault: !!window.TESIRA_OPTIMIZE,
        forceOptimize: <?php echo isset($_GET['optimize']) ? ($optimize ? 'true' : 'false') : 'null'; ?> });

    var xhr = new XMLHttpRequest();
    xhr.open('GET', 'api/canvas.php');
    xhr.onload = function () {
        var data = null;
        try { data = JSON.parse(xhr.responseText); } catch (e) {}
        var msg = document.getElementById('message');
        if (xhr.status !== 200 || !data || !data.views) {
            msg.innerHTML = '';
            msg.appendChild(document.createTextNode((data && data.error) || tr('Oberfläche konnte nicht geladen werden.')));
            msg.appendChild(document.createElement('br'));
            var a = document.createElement('a');
            a.href = 'canvas.php';
            a.textContent = tr('Canvas-Datei hochladen');
            msg.appendChild(a);
            return;
        }
        msg.parentNode.removeChild(msg);
        ui.start(data);
    };
    xhr.onerror = function () { document.getElementById('message').textContent = tr('Server nicht erreichbar'); };
    xhr.send();
})();
</script>
</body>
</html>
