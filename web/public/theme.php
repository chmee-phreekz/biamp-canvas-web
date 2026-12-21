<?php
// Liefert ein eigenes Theme aus dem Datenordner (<Datenordner>/themes/<id>.css).
foreach ([__DIR__ . '/../bridge/src', __DIR__ . '/../../bridge/src'] as $lib) {
    if (is_file($lib . '/Settings.php')) {
        require $lib . '/Settings.php';
        require $lib . '/Themes.php';
        break;
    }
}
$id = isset($_GET['id']) ? (string)$_GET['id'] : '';
$file = Themes::validId($id) ? Themes::customDir() . '/' . $id . '.css' : '';
if ($file === '' || !is_file($file)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Theme nicht gefunden';
    exit;
}
header('Content-Type: text/css; charset=utf-8');
header('Cache-Control: public, max-age=86400');
readfile($file);
