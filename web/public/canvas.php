<?php
// Canvas-Dateien hochladen, auswählen und löschen.
require __DIR__ . '/../lib/bootstrap.php';
$settings = Page::begin();
// Layout als JSON herunterladen (zum Nachbessern im Texteditor)
if (isset($_GET['download'])) {
    $dl = CanvasStore::cleanName(param($_GET, 'download'));
    try {
        CanvasStore::load($dl);   // erzeugt das Layout, falls es noch fehlt
    } catch (RuntimeException $e) {
        // kaputtes Layout trotzdem herunterladen, um es zu reparieren
    }
    $path = CanvasStore::path($dl);
    if (!is_file($path)) {
        http_response_code(404);
        exit(t('Nicht gefunden'));
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . basename($path) . '"');
    readfile($path);
    exit;
}
/** Meldungen nach einer Aktion (Kürzel aus der Adresse) */
$notices = [
    'upload' => t('Datei gespeichert, Layout erzeugt.'),
    'kept' => t('Datei gespeichert. Dein bearbeitetes Layout wurde behalten; die neue Version aus der .bcv liegt unten zum Übernehmen bereit.'),
    'layout' => t('Layout gespeichert (vorherige Fassung gesichert).'),
    'regenerated' => t('Layout neu aus der .bcv erzeugt, das vorherige ist gesichert.'),
    'restored' => t('Sicherung wiederhergestellt.'),
    'active' => t('Aktive Datei geändert.'),
    'deleted' => t('Datei gelöscht.'),
];

$err = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $action = param($_POST, 'action');
        $name = param($_POST, 'name');
        if ($action === 'upload' || !$_POST) {      // ohne Felder: Datei über post_max_size
            list($tmp, $orig) = uploadedFile();
            if (preg_match('/\.json$/i', $orig)) {
                $name = CanvasStore::storeLayout($tmp, $orig);
                $msg = 'layout';
            } else {
                $res = CanvasStore::store($tmp, $orig);
                $name = $res['name'];
                $msg = $res['kept'] ? 'kept' : 'upload';
            }
            if (!empty($_POST['activate'])) {
                CanvasStore::setActive($name);
            }
        } elseif ($name === '' || !CanvasStore::exists($name)) {
            throw new RuntimeException(t('Nicht gefunden'));
        } elseif ($action === 'activate') {
            CanvasStore::setActive($name);
            $msg = 'active';
        } elseif ($action === 'regenerate') {
            CanvasStore::regenerate($name);
            $msg = 'regenerated';
        } elseif ($action === 'restore') {
            CanvasStore::restoreBackup($name);
            $msg = 'restored';
        } elseif ($action === 'delete') {
            CanvasStore::delete($name);
            $msg = 'deleted';
        } else {
            throw new RuntimeException(t('Keine Daten empfangen'));
        }
        header('Location: canvas.php?ok=' . $msg, true, 303);
        exit;
    } catch (Exception $e) {
        $err = $e->getMessage();
    }
}
$ok = param($_GET, 'ok');
$files = CanvasStore::listFiles();
$active = CanvasStore::getActive();
$info = [];
foreach ($files as $f) {
    try {
        $data = CanvasStore::load($f['name']) ?: ['views' => []];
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

/** Knopf, der eine Aktion für eine Datei auslöst */
function actionButton($action, $name, $label, $title = '', $attrs = '')
{
    return '<form method="post"' . ($attrs !== '' ? " $attrs" : '') . '><input type="hidden" name="action" value="' . $action . '">'
        . '<input type="hidden" name="name" value="' . h($name) . '"><button type="submit"'
        . ($title !== '' ? ' title="' . h($title) . '"' : '') . ($action === 'delete' ? ' class="danger"' : '') . '>' . h($label) . '</button></form>';
}

Page::head('Tesira Web – ' . t('Canvas-Dateien'), $settings);
?>
</head>
<body>
<?php Page::topbar('canvas.php', $settings); ?>

<main class="test">
    <section class="card">
        <h2><?php echo t('Canvas-Datei hochladen'); ?></h2>
        <?php if ($err): ?><p class="notice err"><?php echo h($err); ?></p><?php endif; ?>
        <?php if (!$err && isset($notices[$ok])): ?><p class="notice ok"><?php echo $notices[$ok]; ?></p><?php endif; ?>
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
                    <?php echo actionButton('activate', $f['name'], t('Aktivieren')); ?>

                    <?php endif; ?>
                    <?php if ($f['editor']): ?>
                    <a class="button" href="editor.php?name=<?php echo urlencode($f['name']); ?>"><?php echo t('Bearbeiten'); ?></a>
                    <?php else: ?>
                    <a class="button" href="editor.php?canvas=<?php echo urlencode($f['name']); ?>" title="<?php echo t('Als neue Oberfläche in den Editor übernehmen; diese Datei bleibt unverändert'); ?>"><?php echo t('Im Editor bearbeiten'); ?></a>
                    <?php endif; ?>
                    <a class="button" href="canvas.php?download=<?php echo urlencode($f['name']); ?>">Layout (JSON)</a>
                    <?php if ($f['pending']): ?>
                    <?php echo actionButton('regenerate', $f['name'], t('Neuen Import übernehmen'), t('Neues Layout übernehmen, das bearbeitete wird gesichert')); ?>

                    <?php elseif ($f['bcv'] && $f['edited']): ?>
                    <?php echo actionButton('regenerate', $f['name'], t('Neu aus .bcv'), t('Layout neu aus der .bcv erzeugen, das bearbeitete wird gesichert')); ?>

                    <?php endif; ?>
                    <?php if ($f['backup']): ?>
                    <?php echo actionButton('restore', $f['name'], t('Sicherung zurück'), t('Layout und Sicherung tauschen')); ?>

                    <?php endif; ?>
                    <?php echo actionButton('delete', $f['name'], t('Löschen'), '', 'data-confirm="' . h(t('Datei und Layout löschen?')) . '"'); ?>

                </td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php endif; ?>
    </section>
</main>
<?php Page::end(['status', 'files', 'theme']);
