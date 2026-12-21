<?php
// Canvas-Dateien hochladen, auswählen und löschen.
require __DIR__ . '/../lib/CanvasStore.php';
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
// Layout als JSON herunterladen (zum Nachbessern im Texteditor)
if (isset($_GET['download'])) {
    $dl = CanvasStore::cleanName($_GET['download']);
    $kind = isset($_GET['kind']) && in_array($_GET['kind'], ['new', 'bak'], true) ? $_GET['kind'] : 'layout';
    if (CanvasStore::exists($dl) && $kind === 'layout') {
        CanvasStore::load($dl);   // erzeugt das Layout, falls es noch fehlt
    }
    $path = CanvasStore::path($dl, $kind);
    if (!is_file($path)) {
        http_response_code(404);
        exit('Nicht gefunden');
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . basename($path) . '"');
    readfile($path);
    exit;
}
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
            if (preg_match('/\.json$/i', $_FILES['file']['name'])) {
                $name = CanvasStore::storeLayout($_FILES['file']['tmp_name'], $_FILES['file']['name']);
                $msg = 'layout';
            } else {
                $res = CanvasStore::store($_FILES['file']['tmp_name'], $_FILES['file']['name']);
                $name = $res['name'];
                $msg = $res['kept'] ? 'kept' : 'upload';
            }
            if (!empty($_POST['activate'])) {
                CanvasStore::setActive($name);
            }
        } elseif ($action === 'activate' && CanvasStore::exists($_POST['name'])) {
            CanvasStore::setActive($_POST['name']);
            $msg = 'active';
        } elseif ($action === 'regenerate' && CanvasStore::exists($_POST['name'])) {
            CanvasStore::regenerate($_POST['name']);
            $msg = 'regenerated';
        } elseif ($action === 'restore' && CanvasStore::exists($_POST['name'])) {
            CanvasStore::restoreBackup($_POST['name']);
            $msg = 'restored';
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
            . (!empty($data['warnings']) ? ', ' . count($data['warnings']) . ' Hinweise' : '');
    } catch (Exception $e) {
        $info[$f['name']] = 'Fehler: ' . $e->getMessage();
    }
}
$v = '?v=' . rawurlencode(Version::get());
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
    <h1>Tesira Web <small class="version" title="Version"><?php echo htmlspecialchars(Version::label(), ENT_QUOTES, 'UTF-8'); ?></small></h1>
    <nav class="nav">
        <a href="index.php">Bedienung</a>
        <a href="canvas.php" class="current">Canvas-Dateien</a>
        <a href="editor.php">Editor</a>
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
        <?php if ($ok === 'upload'): ?><p class="notice ok">Datei gespeichert, Layout erzeugt.</p><?php endif; ?>
        <?php if ($ok === 'kept'): ?><p class="notice ok">Datei gespeichert. Dein bearbeitetes Layout wurde behalten; die neue Version aus der .bcv liegt unten zum Übernehmen bereit.</p><?php endif; ?>
        <?php if ($ok === 'layout'): ?><p class="notice ok">Layout gespeichert (vorherige Fassung gesichert).</p><?php endif; ?>
        <?php if ($ok === 'regenerated'): ?><p class="notice ok">Layout neu aus der .bcv erzeugt, das vorherige ist gesichert.</p><?php endif; ?>
        <?php if ($ok === 'restored'): ?><p class="notice ok">Sicherung wiederhergestellt.</p><?php endif; ?>
        <?php if ($ok === 'active'): ?><p class="notice ok">Aktive Datei geändert.</p><?php endif; ?>
        <?php if ($ok === 'deleted'): ?><p class="notice ok">Datei gelöscht.</p><?php endif; ?>
        <form method="post" enctype="multipart/form-data" class="settings">
            <input type="hidden" name="action" value="upload">
            <label>Datei aus Biamp Canvas (.bcv) oder bearbeitetes Layout (.layout.json)
                <input type="file" name="file" accept=".bcv,.json" required>
                <span class="hint">Aus der .bcv wird ein Layout (JSON) erzeugt, das du herunterladen, im
                    Texteditor nachbessern und wieder hochladen kannst. Ein neuer .bcv-Import überschreibt
                    ein bearbeitetes Layout nicht, die neue Version wartet dann auf deine Freigabe.</span>
            </label>
            <label class="check"><input type="checkbox" name="activate" value="1" checked> Danach als aktive Oberfläche verwenden</label>
            <div><button type="submit">Hochladen</button></div>
        </form>
    </section>

    <section class="card">
        <h2>Gespeicherte Dateien</h2>
        <p class="hint">Eine neue Oberfläche aus einer Tesira-Datei (.tmf) baust du im <a href="editor.php">Editor</a>.</p>
        <?php if (!$files): ?>
            <p class="hint">Noch keine Datei hochgeladen.</p>
        <?php else: ?>
        <table class="files">
            <?php foreach ($files as $f): ?>
            <tr class="<?php echo $f['name'] === $active ? 'active' : ''; ?>">
                <td><strong><?php echo h($f['name']); ?></strong>
                    <?php if ($f['name'] === $active): ?><span class="badge">aktiv</span><?php endif; ?><br>
                    <span class="hint"><?php echo h($info[$f['name']]); ?> · <?php echo date('d.m.Y H:i', $f['time']); ?>
                        · <?php echo $f['editor'] ? 'aus dem Editor' : ($f['bcv'] ? '.bcv' : 'ohne .bcv'); ?>
                        <?php if ($f['edited'] && !$f['editor']): ?> · <strong>Layout bearbeitet</strong><?php endif; ?></span>
                    <?php if ($f['pending']): ?>
                    <br><span class="notice ok">Neuer Import liegt bereit (dein bearbeitetes Layout ist noch aktiv).</span>
                    <?php endif; ?>
                </td>
                <td class="actions">
                    <?php if ($f['name'] !== $active): ?>
                    <form method="post"><input type="hidden" name="action" value="activate"><input type="hidden" name="name" value="<?php echo h($f['name']); ?>"><button type="submit">Aktivieren</button></form>
                    <?php endif; ?>
                    <?php if ($f['editor']): ?>
                    <a class="button" href="editor.php?name=<?php echo urlencode($f['name']); ?>">Bearbeiten</a>
                    <?php endif; ?>
                    <a class="button" href="canvas.php?download=<?php echo urlencode($f['name']); ?>">Layout (JSON)</a>
                    <?php if ($f['pending']): ?>
                    <form method="post"><input type="hidden" name="action" value="regenerate"><input type="hidden" name="name" value="<?php echo h($f['name']); ?>"><button type="submit" title="Neues Layout übernehmen, das bearbeitete wird gesichert">Neuen Import übernehmen</button></form>
                    <?php elseif ($f['bcv'] && $f['edited']): ?>
                    <form method="post"><input type="hidden" name="action" value="regenerate"><input type="hidden" name="name" value="<?php echo h($f['name']); ?>"><button type="submit" title="Layout neu aus der .bcv erzeugen, das bearbeitete wird gesichert">Neu aus .bcv</button></form>
                    <?php endif; ?>
                    <?php if ($f['backup']): ?>
                    <form method="post"><input type="hidden" name="action" value="restore"><input type="hidden" name="name" value="<?php echo h($f['name']); ?>"><button type="submit" title="Layout und Sicherung tauschen">Sicherung zurück</button></form>
                    <?php endif; ?>
                    <form method="post" onsubmit="return confirm('Datei und Layout löschen?');"><input type="hidden" name="action" value="delete"><input type="hidden" name="name" value="<?php echo h($f['name']); ?>"><button type="submit" class="danger">Löschen</button></form>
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
