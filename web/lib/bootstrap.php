<?php
/**
 * Gemeinsamer Start aller Seiten und Schnittstellen: lädt die Klassen und lehnt
 * Änderungen ab, die von einer fremden Webseite kommen (siehe RequestGuard).
 * Im Image liegt bridge/ neben lib/ (/var/www), im Repo eine Ebene höher.
 */
$bridgeSrc = is_dir(__DIR__ . '/../bridge/src') ? __DIR__ . '/../bridge/src' : __DIR__ . '/../../bridge/src';
foreach (['Settings', 'Lang', 'Version', 'Themes', 'RequestGuard'] as $class) {
    require_once "$bridgeSrc/$class.php";
}
require_once __DIR__ . '/CanvasStore.php';
require_once __DIR__ . '/TesiraStore.php';
require_once __DIR__ . '/Page.php';

if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST' && !RequestGuard::allowsWrite()) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit(t('Anfrage von einer fremden Webseite abgelehnt'));
}

function h($s)
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

/** Textfeld aus $_GET oder $_POST; fehlt es oder ist es eine Liste, der Vorgabewert */
function param(array $source, $name, $default = '')
{
    return isset($source[$name]) && is_string($source[$name]) ? $source[$name] : $default;
}

/** Antwort einer Schnittstelle, beendet die Anfrage */
function sendJson($data, $status = 200)
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

/** Hochgeladene Datei "file" prüfen; liefert [Pfad, Originalname] */
function uploadedFile()
{
    $f = isset($_FILES['file']) && is_string($_FILES['file']['name']) ? $_FILES['file'] : null;
    // Über post_max_size verwirft PHP die ganze Anfrage und meldet keinen Fehler
    if ((!$f && !$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 1048576)
        || ($f && in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true))) {
        throw new RuntimeException(t('Die Datei ist zu groß'));
    }
    if (!$f || $f['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException(t('Keine Datei empfangen'));
    }
    return [$f['tmp_name'], $f['name']];
}
