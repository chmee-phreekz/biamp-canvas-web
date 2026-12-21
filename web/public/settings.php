<?php
// Einstellungen im Browser: Tesira-IP, Port, Meter-Rate, TTP-Konsole.
// Gespeichert in data/settings.json (Volume), die Brücke übernimmt sie nach ca. 2 s.
foreach ([__DIR__ . '/../bridge/src/Settings.php', __DIR__ . '/../../bridge/src/Settings.php'] as $lib) {
    if (is_file($lib)) {
        require $lib;
        break;
    }
}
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
$v = '?v=2';
?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Tesira Web – Einstellungen</title>
<link rel="stylesheet" href="assets/css/app.css<?php echo $v; ?>">
</head>
<body>
<header class="topbar">
    <h1>Tesira Web</h1>
    <nav class="nav">
        <a href="index.php">Bedienung</a>
        <a href="canvas.php">Canvas-Dateien</a>
        <a href="settings.php" class="current">Einstellungen</a>
        <a href="test.php">Test</a>
    </nav>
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
            <label class="check">
                <input type="checkbox" name="allowRaw" value="1" <?php echo $values['allowRaw'] ? 'checked' : ''; ?>>
                TTP-Konsole auf der Testseite erlauben
            </label>
            <div><button type="submit">Speichern</button></div>
        </form>
    </section>
</main>

<script src="assets/js/tesira.js<?php echo $v; ?>"></script>
<script src="assets/js/status.js<?php echo $v; ?>"></script>
</body>
</html>
