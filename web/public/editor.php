<?php
// Editor: Oberflächen aus den Modulen einer Tesira-Datei bauen.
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
$theme = Themes::current($themeSettings);
header('Content-Type: text/html; charset=utf-8');
$h = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
$v = '?v=' . rawurlencode(Version::get());
$name = isset($_GET['name']) && is_string($_GET['name']) ? $_GET['name'] : '';
$canvas = isset($_GET['canvas']) && is_string($_GET['canvas']) ? $_GET['canvas'] : '';
?><!DOCTYPE html>
<html lang="<?php echo Lang::current(); ?>"<?php echo Themes::htmlAttrs($themeSettings); ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Editor – Tesira Web</title>
<?php echo Themes::iconTags($v); ?>
<link rel="stylesheet" href="assets/fonts/fonts.css<?php echo $v; ?>">
<link rel="stylesheet" href="assets/css/canvas.css<?php echo $v; ?>">
<?php if ($theme): ?>
<meta name="color-scheme" content="<?php echo $theme['mode'] === 'light' ? 'light' : 'dark'; ?>">
<link rel="stylesheet" id="theme-css" href="<?php echo $h($theme['url']); ?>">
<?php endif; ?>
<link rel="stylesheet" href="assets/css/editor.css<?php echo $v; ?>">
</head>
<body data-name="<?php echo $h($name); ?>" data-canvas="<?php echo $h($canvas); ?>">
<header class="bar">
    <?php echo Themes::logoHtml($v, 'index.php'); ?>

    <a class="back" href="canvas.php" title="<?php echo t('Zurück zu den Dateien'); ?>" aria-label="<?php echo t('Zurück zu den Dateien'); ?>">‹</a>
    <h1>Editor</h1>
    <select id="layout" aria-label="<?php echo t('Oberfläche'); ?>"></select>
    <span class="seg" id="pages" aria-label="<?php echo t('Seiten'); ?>"></span>
    <span class="lab"><span><?php echo t('Raster'); ?></span><span class="seg"><button type="button" data-grid="64">64</button><button type="button" data-grid="128">128</button><button type="button" data-grid="192">192</button></span></span>
    <label class="chk"><input type="checkbox" id="snap" checked><?php echo t('Einrasten'); ?></label>
    <span class="sp"></span>
    <span class="state" id="state" role="status"></span>
    <span class="seg"><button type="button" data-run="0"><?php echo t('Bearbeiten'); ?></button><button type="button" data-run="1" title="<?php echo t('Mit dem Tesira verbunden, Änderungen wirken sofort'); ?>"><?php echo t('Live bedienen'); ?></button></span>
    <button type="button" class="btn" id="undo"><?php echo t('Rückgängig'); ?></button>
    <button type="button" class="btn pri" id="save"><?php echo t('Speichern'); ?></button>
    <button type="button" class="btn" id="show" title="<?php echo t('Als Bedienoberfläche verwenden und öffnen'); ?>"><?php echo t('Aktivieren'); ?></button>
</header>
<aside class="pal">
    <div class="top">
        <div class="file"><select id="tesira" aria-label="<?php echo t('Tesira-Datei'); ?>"></select>
            <button type="button" class="btn" id="upload"><?php echo t('.tmf laden'); ?></button>
            <input type="file" id="file" accept=".tmf" hidden></div>
        <input type="search" id="q" placeholder="<?php echo t('Tag, Name oder Kanal suchen'); ?>" aria-label="<?php echo t('Module suchen'); ?>">
        <span class="seg" aria-label="<?php echo t('Modulliste ordnen'); ?>"><button type="button" data-view="az">A–Z</button><button type="button" data-view="name"><?php echo t('Namen'); ?></button><button type="button" data-view="type"><?php echo t('Art'); ?></button></span>
        <label class="chk"><input type="checkbox" id="new"><?php echo t('Nur noch nicht platzierte'); ?></label>
    </div>
    <div class="list" id="list"></div>
    <div class="insp" id="insp"></div>
</aside>
<main class="work" id="work">
    <div id="root" class="cv-root"></div>
    <div id="over" class="over" style="width:1920px;height:1080px">
        <div class="lines" id="lines"></div>
        <div class="empty" id="empty"><?php echo t('Modul aus der Liste hierher ziehen'); ?><br><?php echo t('oder eine Gruppe mit „Alle platzieren“ anordnen'); ?></div>
        <div class="ghost" id="ghost"></div><div class="guide" id="gx"></div><div class="guide" id="gy"></div>
    </div>
    <div class="toast" id="toast" role="status"></div>
</main>
<div class="fly" id="fly"></div>
<dialog class="dlg" id="dlg"><form></form></dialog>
<script src="assets/js/i18n.js<?php echo $v; ?>"></script>
<script src="assets/js/tesira.js<?php echo $v; ?>"></script>
<script src="assets/js/canvas.js<?php echo $v; ?>"></script>
<script src="assets/js/canvas-graph.js<?php echo $v; ?>"></script>
<script src="assets/js/optimize.js<?php echo $v; ?>"></script>
<script src="assets/js/modules.js<?php echo $v; ?>"></script>
<script src="assets/js/editor.js<?php echo $v; ?>"></script>
</body>
</html>
