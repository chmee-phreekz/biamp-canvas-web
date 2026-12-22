<?php
// Bedienoberfläche: zeigt die aktive Canvas-Datei.
require __DIR__ . '/../lib/bootstrap.php';
$settings = Page::begin();
// Optimierte Ansicht: Einstellung, für Vergleiche per ?optimize=0/1 übersteuerbar
$force = param($_GET, 'optimize');
$activeFile = (string)CanvasStore::getActive();
Page::head('Tesira Web', $settings, true, ', user-scalable=no');
?>
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
</head>
<body class="cv-body has-header" data-optimize="<?php echo $settings['optimizeUi'] ? '1' : '0'; ?>" data-force-optimize="<?php echo $force === '0' || $force === '1' ? $force : ''; ?>">
<header class="cv-header" id="header">
    <?php echo Themes::logoHtml(Page::v()); ?>

    <span id="status" class="cv-status off" title="<?php echo t('Verbindung'); ?>">●</span>
    <strong class="cv-h-title" title="<?php echo t('Aktive Canvas-Datei'); ?>"><?php echo h($activeFile !== '' ? $activeFile : 'Tesira Web'); ?></strong>
    <span class="cv-h-version" title="Tesira Web"><?php echo h(Version::label()); ?></span>
    <label class="cv-h-item"><span><?php echo t('Seite'); ?></span><select id="hView" aria-label="<?php echo t('Seite'); ?>"></select></label>
    <label class="cv-h-item cv-h-check" title="<?php echo t('Aufgeräumte Ansicht mit größeren Bedienelementen'); ?>">
        <input type="checkbox" id="hOptimize"><span><?php echo t('Optimiert'); ?></span></label>
    <label class="cv-h-item" title="<?php echo t('Wie die Seite in das Fenster passt'); ?>"><span><?php echo t('Größe'); ?></span>
        <select id="hMode" aria-label="<?php echo t('Größe'); ?>">
            <option value="fit"><?php echo t('Einpassen'); ?></option>
            <option value="fill"><?php echo t('Bildschirm füllen'); ?></option>
            <option value="width"><?php echo t('Breite füllen (scrollen)'); ?></option>
        </select></label>
    <span class="cv-h-item cv-h-theme"><?php echo Themes::pickerHtml($settings); ?></span>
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

<?php Page::end(['ui', 'canvas', 'canvas-graph', 'optimize', 'header', 'theme', 'control']);
