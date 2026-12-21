<?php
// Canvas-Dateien hochladen, auswählen und löschen.
require __DIR__ . '/../lib/CanvasStore.php';
foreach ([__DIR__ . '/../bridge/src', __DIR__ . '/../../bridge/src'] as $lib) {
    if (is_file($lib . '/Settings.php')) {
        require_once $lib . '/Settings.php';
        require_once $lib . '/Themes.php';
        break;
    }
}
$themeSettings = Settings::load();
Themes::handleQuery();
header('Content-Type: text/html; charset=utf-8');

function h($s)
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

$msg = null;
$err = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = isset($_POST['action']) ? $_POST['action'] : '';
    try {
        if ($action === 'upload') {
            if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
                throw new RuntimeException('Keine Datei empfangen');
            }
            $name = CanvasStore::store($_FILES['file']['tmp_name'], $_FILES['file']['name']);
            if (!empty($_POST['activate'])) {
                CanvasStore::setActive($name);
            }
            $msg = 'upload';
        } elseif ($action === 'activate' && CanvasStore::exists($_POST['name'])) {
            CanvasStore::setActive($_POST['name']);
            $msg = 'active';
        } elseif ($action === 'delete') {
            CanvasStore::delete($_POST['name']);
            $msg = 'deleted';
        }
        header('Location: canvas.php?ok=' . urlencode($msg), true, 303);
        exit;
    } catch (Exception $e) {
        $err = $e->getMessage();
    }
}
$ok = isset($_GET['ok']) ? $_GET['ok'] : null;
$files = CanvasStore::listFiles();
$active = CanvasStore::getActive();
$info = [];
foreach ($files as $f) {
    try {
        $data = CanvasStore::load($f['name']);
        $n = 0;
        foreach ($data['views'] as $v) {
            $n += count($v['objects']);
        }
        $info[$f['name']] = count($data['views']) . ' Views, ' . $n . ' Objekte'
            . ($data['warnings'] ? ', ' . count($data['warnings']) . ' Hinweise' : '');
    } catch (Exception $e) {
        $info[$f['name']] = 'Fehler: ' . $e->getMessage();
    }
}
$v = '?v=4';
?><!DOCTYPE html>
<html lang="de"<?php echo Themes::htmlAttrs($themeSettings); ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Tesira Web – Canvas-Dateien</title>
<?php echo Themes::headTags($themeSettings, $v); ?>
</head>
<body>
<header class="topbar">
    <h1>Tesira Web</h1>
    <nav class="nav">
        <a href="index.php">Bedienung</a>
        <a href="canvas.php" class="current">Canvas-Dateien</a>
        <a href="settings.php">Einstellungen</a>
        <a href="test.php">Test</a>
    </nav>
    <?php echo Themes::pickerHtml($themeSettings); ?>
    <div id="status" class="status off">Keine Verbindung</div>
</header>

<main class="test">
    <section class="card">
        <h2>Canvas-Datei hochladen</h2>
        <?php if ($err): ?><p class="notice err"><?php echo h($err); ?></p><?php endif; ?>
        <?php if ($ok === 'upload'): ?><p class="notice ok">Datei gespeichert.</p><?php endif; ?>
        <?php if ($ok === 'active'): ?><p class="notice ok">Aktive Datei geändert.</p><?php endif; ?>
        <?php if ($ok === 'deleted'): ?><p class="notice ok">Datei gelöscht.</p><?php endif; ?>
        <form method="post" enctype="multipart/form-data" class="settings">
            <input type="hidden" name="action" value="upload">
            <label>Datei aus Biamp Canvas (.bcv)
                <input type="file" name="file" accept=".bcv" required>
                <span class="hint">Eine Datei mit gleichem Namen wird ersetzt.</span>
            </label>
            <label class="check"><input type="checkbox" name="activate" value="1" checked> Danach als aktive Oberfläche verwenden</label>
            <div><button type="submit">Hochladen</button></div>
        </form>
    </section>

    <section class="card">
        <h2>Gespeicherte Dateien</h2>
        <?php if (!$files): ?>
            <p class="hint">Noch keine Datei hochgeladen.</p>
        <?php else: ?>
        <table class="files">
            <?php foreach ($files as $f): ?>
            <tr class="<?php echo $f['name'] === $active ? 'active' : ''; ?>">
                <td><strong><?php echo h($f['name']); ?></strong>
                    <?php if ($f['name'] === $active): ?><span class="badge">aktiv</span><?php endif; ?><br>
                    <span class="hint"><?php echo h($info[$f['name']]); ?> · <?php echo date('d.m.Y H:i', $f['time']); ?></span>
                </td>
                <td class="actions">
                    <?php if ($f['name'] !== $active): ?>
                    <form method="post"><input type="hidden" name="action" value="activate"><input type="hidden" name="name" value="<?php echo h($f['name']); ?>"><button type="submit">Aktivieren</button></form>
                    <?php endif; ?>
                    <form method="post"><input type="hidden" name="action" value="delete"><input type="hidden" name="name" value="<?php echo h($f['name']); ?>"><button type="submit" class="danger">Löschen</button></form>
                </td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php endif; ?>
    </section>
</main>
<script src="assets/js/tesira.js<?php echo $v; ?>"></script>
<script src="assets/js/status.js<?php echo $v; ?>"></script>
<script src="assets/js/theme.js<?php echo $v; ?>"></script>
</body>
</html>
