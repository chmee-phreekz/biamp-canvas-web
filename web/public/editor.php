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
$theme = Themes::current($themeSettings);
header('Content-Type: text/html; charset=utf-8');
$h = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
$v = '?v=' . rawurlencode(Version::get());
$name = isset($_GET['name']) && is_string($_GET['name']) ? $_GET['name'] : '';
?><!DOCTYPE html>
<html lang="de"<?php echo Themes::htmlAttrs($themeSettings); ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Editor – Tesira Web</title>
<link rel="stylesheet" href="assets/fonts/fonts.css<?php echo $v; ?>">
<link rel="stylesheet" href="assets/css/canvas.css<?php echo $v; ?>">
<?php if ($theme): ?>
<meta name="color-scheme" content="<?php echo $theme['mode'] === 'light' ? 'light' : 'dark'; ?>">
<link rel="stylesheet" id="theme-css" href="<?php echo $h($theme['url']); ?>">
<?php endif; ?>
<link rel="stylesheet" href="assets/css/editor.css<?php echo $v; ?>">
</head>
<body data-name="<?php echo $h($name); ?>">
<header class="bar">
    <a class="back" href="canvas.php" title="Zurück zu den Dateien" aria-label="Zurück zu den Dateien">‹</a>
    <h1>Editor</h1>
    <select id="layout" aria-label="Oberfläche"></select>
    <span class="seg" id="pages" aria-label="Seiten"></span>
    <span class="lab"><span>Raster</span><span class="seg"><button type="button" data-grid="64">64</button><button type="button" data-grid="128">128</button><button type="button" data-grid="192">192</button></span></span>
    <label class="chk"><input type="checkbox" id="snap" checked>Einrasten</label>
    <span class="sp"></span>
    <span class="state" id="state" role="status"></span>
    <span class="seg"><button type="button" data-run="0">Bearbeiten</button><button type="button" data-run="1" title="Mit dem Tesira verbunden, Änderungen wirken sofort">Live bedienen</button></span>
    <button type="button" class="btn" id="undo">Rückgängig</button>
    <button type="button" class="btn pri" id="save">Speichern</button>
    <button type="button" class="btn" id="show" title="Als Bedienoberfläche verwenden und öffnen">Aktivieren</button>
</header>
<aside class="pal">
    <div class="top">
        <div class="file"><select id="tesira" aria-label="Tesira-Datei"></select>
            <button type="button" class="btn" id="upload">.tmf laden</button>
            <input type="file" id="file" accept=".tmf" hidden></div>
        <input type="search" id="q" placeholder="Tag, Name oder Kanal suchen" aria-label="Module suchen">
        <span class="seg" aria-label="Modulliste ordnen"><button type="button" data-view="az">A–Z</button><button type="button" data-view="name">Namen</button><button type="button" data-view="type">Art</button></span>
        <label class="chk"><input type="checkbox" id="new">Nur noch nicht platzierte</label>
    </div>
    <div class="list" id="list"></div>
    <div class="insp" id="insp"></div>
</aside>
<main class="work" id="work">
    <div id="root" class="cv-root"></div>
    <div id="over" class="over" style="width:1920px;height:1080px">
        <div class="lines" id="lines"></div>
        <div class="empty" id="empty">Modul aus der Liste hierher ziehen<br>oder eine Gruppe mit „Alle platzieren“ anordnen</div>
        <div class="ghost" id="ghost"></div><div class="guide" id="gx"></div><div class="guide" id="gy"></div>
    </div>
    <div class="toast" id="toast" role="status"></div>
</main>
<div class="fly" id="fly"></div>
<dialog class="dlg" id="dlg"><form></form></dialog>
<script src="assets/js/tesira.js<?php echo $v; ?>"></script>
<script src="assets/js/canvas.js<?php echo $v; ?>"></script>
<script src="assets/js/modules.js<?php echo $v; ?>"></script>
<script src="assets/js/editor.js<?php echo $v; ?>"></script>
</body>
</html>
