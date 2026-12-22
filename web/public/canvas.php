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
Lang::handleQuery();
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
        exit(t('Nicht gefunden'));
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
                throw new RuntimeException(t('Keine Datei empfangen'));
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
        $info[$f['name']] = t('%d Seiten, %d Objekte', count($data['views']), $n)
            . (!empty($data['warnings']) ? ', ' . t('%d Hinweise', count($data['warnings'])) : '');
    } catch (Exception $e) {
        $info[$f['name']] = t('Fehler') . ': ' . $e->getMessage();
    }
}
$v = '?v=' . rawurlencode(Version::get());
?><!DOCTYPE html>
<html lang="<?php echo Lang::current(); ?>"<?php echo Themes::htmlAttrs($themeSettings); ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Tesira Web – <?php echo t('Canvas-Dateien'); ?></title>
<?php echo Themes::headTags($themeSettings, $v); ?>
</head>
<body>
<header class="topbar">
    <?php echo Themes::logoHtml($v, 'index.php'); ?>

    <h1>Tesira Web <small class="version" title="Version"><?php echo htmlspecialchars(Version::label(), ENT_QUOTES, 'UTF-8'); ?></small></h1>
    <nav class="nav">
        <a href="index.php"><?php echo t('Bedienung'); ?></a>
        <a href="canvas.php" class="current"><?php echo t('Canvas-Dateien'); ?></a>
        <a href="editor.php">Editor</a>
        <a href="settings.php"><?php echo t('Einstellungen'); ?></a>
        <a href="test.php">Test</a>
    </nav>
    <?php echo Themes::pickerHtml($themeSettings); ?>
    <?php echo Lang::pickerHtml(); ?>
    <div id="status" class="status off"><?php echo t('Keine Verbindung'); ?></div>
</header>

<main class="test">
    <section class="card">
        <h2><?php echo t('Canvas-Datei hochladen'); ?></h2>
        <?php if ($err): ?><p class="notice err"><?php echo h($err); ?></p><?php endif; ?>
        <?php if ($ok === 'upload'): ?><p class="notice ok"><?php echo t('Datei gespeichert, Layout erzeugt.'); ?></p><?php endif; ?>
        <?php if ($ok === 'kept'): ?><p class="notice ok"><?php echo t('Datei gespeichert. Dein bearbeitetes Layout wurde behalten; die neue Version aus der .bcv liegt unten zum Übernehmen bereit.'); ?></p><?php endif; ?>
        <?php if ($ok === 'layout'): ?><p class="notice ok"><?php echo t('Layout gespeichert (vorherige Fassung gesichert).'); ?></p><?php endif; ?>
        <?php if ($ok === 'regenerated'): ?><p class="notice ok"><?php echo t('Layout neu aus der .bcv erzeugt, das vorherige ist gesichert.'); ?></p><?php endif; ?>
        <?php if ($ok === 'restored'): ?><p class="notice ok"><?php echo t('Sicherung wiederhergestellt.'); ?></p><?php endif; ?>
        <?php if ($ok === 'active'): ?><p class="notice ok"><?php echo t('Aktive Datei geändert.'); ?></p><?php endif; ?>
        <?php if ($ok === 'deleted'): ?><p class="notice ok"><?php echo t('Datei gelöscht.'); ?></p><?php endif; ?>
        <form method="post" enctype="multipart/form-data" class="settings">
            <input type="hidden" name="action" value="upload">
            <label><?php echo t('Datei aus Biamp Canvas (.bcv) oder bearbeitetes Layout (.layout.json)'); ?>

                <input type="file" name="file" accept=".bcv,.json" required>
                <span class="hint"><?php echo t('Aus der .bcv wird ein Layout (JSON) erzeugt, das du herunterladen, im Texteditor nachbessern und wieder hochladen kannst. Ein neuer .bcv-Import überschreibt ein bearbeitetes Layout nicht, die neue Version wartet dann auf deine Freigabe.'); ?></span>
            </label>
            <label class="check"><input type="checkbox" name="activate" value="1" checked> <?php echo t('Danach als aktive Oberfläche verwenden'); ?></label>
            <div><button type="submit"><?php echo t('Hochladen'); ?></button></div>
        </form>
    </section>

    <section class="card">
        <h2><?php echo t('Gespeicherte Dateien'); ?></h2>
        <p class="hint"><?php echo t('Eine neue Oberfläche aus einer Tesira-Datei (.tmf) baust du im %s.', '<a href="editor.php">Editor</a>'); ?></p>
        <?php if (!$files): ?>
            <p class="hint"><?php echo t('Noch keine Datei hochgeladen.'); ?></p>
        <?php else: ?>
        <table class="files">
            <?php foreach ($files as $f): ?>
            <tr class="<?php echo $f['name'] === $active ? 'active' : ''; ?>">
                <td><strong><?php echo h($f['name']); ?></strong>
                    <?php if ($f['name'] === $active): ?><span class="badge"><?php echo t('aktiv'); ?></span><?php endif; ?><br>
                    <span class="hint"><?php echo h($info[$f['name']]); ?> · <?php echo date(Lang::current() === 'de' ? 'd.m.Y H:i' : 'Y-m-d H:i', $f['time']); ?>
                        · <?php echo $f['editor'] ? t('aus dem Editor') : ($f['bcv'] ? '.bcv' : t('ohne .bcv')); ?>
                        <?php if ($f['edited'] && !$f['editor']): ?> · <strong><?php echo t('Layout bearbeitet'); ?></strong><?php endif; ?></span>
                    <?php if ($f['pending']): ?>
                    <br><span class="notice ok"><?php echo t('Neuer Import liegt bereit (dein bearbeitetes Layout ist noch aktiv).'); ?></span>
                    <?php endif; ?>
                </td>
                <td class="actions">
                    <?php if ($f['name'] !== $active): ?>
                    <form method="post"><input type="hidden" name="action" value="activate"><input type="hidden" name="name" value="<?php echo h($f['name']); ?>"><button type="submit"><?php echo t('Aktivieren'); ?></button></form>
                    <?php endif; ?>
                    <?php if ($f['editor']): ?>
                    <a class="button" href="editor.php?name=<?php echo urlencode($f['name']); ?>"><?php echo t('Bearbeiten'); ?></a>
                    <?php else: ?>
                    <a class="button" href="editor.php?canvas=<?php echo urlencode($f['name']); ?>" title="<?php echo t('Als neue Oberfläche in den Editor übernehmen; diese Datei bleibt unverändert'); ?>"><?php echo t('Im Editor bearbeiten'); ?></a>
                    <?php endif; ?>
                    <a class="button" href="canvas.php?download=<?php echo urlencode($f['name']); ?>">Layout (JSON)</a>
                    <?php if ($f['pending']): ?>
                    <form method="post"><input type="hidden" name="action" value="regenerate"><input type="hidden" name="name" value="<?php echo h($f['name']); ?>"><button type="submit" title="<?php echo t('Neues Layout übernehmen, das bearbeitete wird gesichert'); ?>"><?php echo t('Neuen Import übernehmen'); ?></button></form>
                    <?php elseif ($f['bcv'] && $f['edited']): ?>
                    <form method="post"><input type="hidden" name="action" value="regenerate"><input type="hidden" name="name" value="<?php echo h($f['name']); ?>"><button type="submit" title="<?php echo t('Layout neu aus der .bcv erzeugen, das bearbeitete wird gesichert'); ?>"><?php echo t('Neu aus .bcv'); ?></button></form>
                    <?php endif; ?>
                    <?php if ($f['backup']): ?>
                    <form method="post"><input type="hidden" name="action" value="restore"><input type="hidden" name="name" value="<?php echo h($f['name']); ?>"><button type="submit" title="<?php echo t('Layout und Sicherung tauschen'); ?>"><?php echo t('Sicherung zurück'); ?></button></form>
                    <?php endif; ?>
                    <form method="post" onsubmit="return confirm(<?php echo h(json_encode(t('Datei und Layout löschen?'), JSON_UNESCAPED_UNICODE)); ?>);"><input type="hidden" name="action" value="delete"><input type="hidden" name="name" value="<?php echo h($f['name']); ?>"><button type="submit" class="danger"><?php echo t('Löschen'); ?></button></form>
                </td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php endif; ?>
    </section>
</main>
<script src="assets/js/i18n.js<?php echo $v; ?>"></script>
<script src="assets/js/tesira.js<?php echo $v; ?>"></script>
<script src="assets/js/status.js<?php echo $v; ?>"></script>
<script src="assets/js/theme.js<?php echo $v; ?>"></script>
</body>
</html>
