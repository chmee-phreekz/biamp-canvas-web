<?php
// Liefert die gelesenen Views der aktiven (oder ?name=) Canvas-Datei als JSON.
require __DIR__ . '/../../lib/CanvasStore.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$name = isset($_GET['name']) && $_GET['name'] !== '' ? $_GET['name'] : CanvasStore::getActive();
if ($name === null || !CanvasStore::exists($name)) {
    http_response_code(404);
    echo json_encode(['error' => t('Keine Canvas-Datei vorhanden')]);
    exit;
}
try {
    echo json_encode(CanvasStore::load($name), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
