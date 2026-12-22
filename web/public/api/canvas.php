<?php
// Liefert die gelesenen Views der aktiven (oder ?name=) Oberfläche als JSON.
require __DIR__ . '/../../lib/bootstrap.php';

try {
    $name = param($_GET, 'name', (string)CanvasStore::getActive());
    $data = $name !== '' ? CanvasStore::load($name) : null;
    $data ? sendJson($data) : sendJson(['error' => t('Keine Canvas-Datei vorhanden')], 404);
} catch (Throwable $e) {
    sendJson(['error' => $e->getMessage()], 500);
}
