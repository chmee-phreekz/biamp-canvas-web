<?php
// Editor: Oberflächen aus den Modulen einer Tesira-Datei bauen.
require __DIR__ . '/../lib/bootstrap.php';
$settings = Page::begin();
Page::head('Editor – Tesira Web', $settings, true);
?>
<link rel="stylesheet" href="assets/css/editor.css<?php echo Page::v(); ?>">
</head>
<body data-name="<?php echo h(param($_GET, 'name')); ?>" data-canvas="<?php echo h(param($_GET, 'canvas')); ?>">
<header class="bar">
    <?php echo Themes::logoHtml(Page::v(), 'index.php'); ?>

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
<?php Page::end(['ui', 'canvas', 'canvas-graph', 'optimize', 'modules', 'editor']);
