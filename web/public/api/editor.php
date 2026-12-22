<?php
/**
 * Schnittstelle des Editors.
 *   GET  ?list=1          Tesira-Dateien, Oberflächen aus dem Editor, aktive Oberfläche
 *   GET  ?tesira=<name>   Module einer Tesira-Datei
 *   GET  ?layout=<name>   Oberfläche samt Stand (rev)
 *   GET  ?canvas=<name>   Oberfläche aus einer Canvas-Datei, zum Übernehmen in den Editor
 *   POST Datei "file"     Tesira-Datei (.tmf) ablegen
 *   POST JSON             {name, base, layout, activate} speichern
 */
require __DIR__ . '/../../lib/TesiraStore.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function out($data, $status = 200)
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (isset($_FILES['file'])) {
            $e = $_FILES['file']['error'];
            if ($e !== UPLOAD_ERR_OK) {
                throw new RuntimeException($e === UPLOAD_ERR_INI_SIZE ? t('Die Datei ist zu groß') : t('Keine Datei empfangen'));
            }
            out(['name' => TesiraStore::store($_FILES['file']['tmp_name'], $_FILES['file']['name'])]);
        }
        $in = json_decode((string)file_get_contents('php://input'), true);
        if (!is_array($in) || !isset($in['name'], $in['layout'])) {
            out(['error' => t('Keine Daten empfangen')], 400);
        }
        $res = CanvasStore::saveEditor($in['name'], $in['layout'], isset($in['base']) ? (string)$in['base'] : '');
        if (!empty($in['activate'])) {
            CanvasStore::setActive($res['name']);
        }
        out($res + ['active' => CanvasStore::getActive()]);
    }
    if (isset($_GET['tesira'])) {
        $data = TesiraStore::load($_GET['tesira']);
        $data ? out($data) : out(['error' => t('Tesira-Datei nicht gefunden')], 404);
    }
    if (isset($_GET['layout'])) {
        $name = CanvasStore::cleanName($_GET['layout']);
        $data = CanvasStore::exists($name) ? CanvasStore::load($name) : null;
        if (!CanvasStore::isEditorLayout($data)) {
            out(['error' => t('Oberfläche nicht gefunden oder nicht aus dem Editor')], 404);
        }
        out(['name' => $name, 'rev' => CanvasStore::revision($name), 'layout' => $data]);
    }
    if (isset($_GET['canvas'])) {
        $name = CanvasStore::cleanName($_GET['canvas']);
        $data = CanvasStore::exists($name) ? CanvasStore::load($name) : null;
        if (!$data || CanvasStore::isEditorLayout($data)) {
            out(['error' => t('Keine Canvas-Datei vorhanden')], 404);
        }
        out(['name' => $name, 'layout' => $data]);
    }
    $layouts = $canvas = [];
    foreach (CanvasStore::listFiles() as $f) {
        if ($f['editor']) {
            $layouts[] = $f['name'];
        } else {
            $canvas[] = $f['name'];
        }
    }
    out(['tesira' => TesiraStore::listFiles(), 'layouts' => $layouts, 'canvas' => $canvas, 'active' => CanvasStore::getActive()]);
} catch (OutOfDateException $e) {
    out(['error' => $e->getMessage(), 'conflict' => true], 409);
} catch (Exception $e) {
    out(['error' => $e->getMessage()], 400);
}
