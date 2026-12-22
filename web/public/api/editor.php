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
require __DIR__ . '/../../lib/bootstrap.php';

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (strpos((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data') === 0) {
            list($tmp, $orig) = uploadedFile();
            sendJson(['name' => TesiraStore::store($tmp, $orig)]);
        }
        $in = json_decode((string)file_get_contents('php://input'), true);
        if (!is_array($in) || !isset($in['layout']) || param($in, 'name') === '') {
            sendJson(['error' => t('Keine Daten empfangen')], 400);
        }
        $res = CanvasStore::saveEditor($in['name'], $in['layout'], param($in, 'base'));
        if (!empty($in['activate'])) {
            CanvasStore::setActive($res['name']);
        }
        sendJson($res + ['active' => CanvasStore::getActive()]);
    }
    if (isset($_GET['tesira'])) {
        $data = TesiraStore::load(param($_GET, 'tesira'));
        $data ? sendJson($data) : sendJson(['error' => t('Tesira-Datei nicht gefunden')], 404);
    }
    if (isset($_GET['layout'])) {
        $name = CanvasStore::cleanName(param($_GET, 'layout'));
        $data = CanvasStore::load($name);
        if (!CanvasStore::isEditorLayout($data)) {
            sendJson(['error' => t('Oberfläche nicht gefunden oder nicht aus dem Editor')], 404);
        }
        sendJson(['name' => $name, 'rev' => CanvasStore::revision($name), 'layout' => $data]);
    }
    if (isset($_GET['canvas'])) {
        $name = CanvasStore::cleanName(param($_GET, 'canvas'));
        $data = CanvasStore::load($name);
        if (!$data || CanvasStore::isEditorLayout($data)) {
            sendJson(['error' => t('Keine Canvas-Datei vorhanden')], 404);
        }
        sendJson(['name' => $name, 'layout' => $data]);
    }
    $layouts = $canvas = [];
    foreach (CanvasStore::listFiles() as $f) {
        if ($f['editor']) {
            $layouts[] = $f['name'];
        } else {
            $canvas[] = $f['name'];
        }
    }
    sendJson(['tesira' => TesiraStore::listFiles(), 'layouts' => $layouts, 'canvas' => $canvas, 'active' => CanvasStore::getActive()]);
} catch (OutOfDateException $e) {
    sendJson(['error' => $e->getMessage(), 'conflict' => true], 409);
} catch (RuntimeException $e) {
    sendJson(['error' => $e->getMessage()], 400);      // Eingabe nicht brauchbar
} catch (Throwable $e) {
    error_log($e);
    sendJson(['error' => t('Fehler') . ': ' . $e->getMessage()], 500);
}
