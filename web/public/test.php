<?php
// Testseite: Fader, Mute und Meter per Instance Tag.
require __DIR__ . '/../lib/bootstrap.php';
$settings = Page::begin();
Page::head('Tesira Web – ' . t('Verbindungstest'), $settings, false, ', user-scalable=no');
?>
</head>
<body>
<?php Page::topbar('test.php', $settings, true); ?>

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

<?php Page::end(['status', 'ui', 'controls', 'test', 'theme']);
