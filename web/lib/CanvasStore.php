<?php
/**
 * Ablage der Canvas-Dateien im Datenordner (Volume):
 *   data/canvas/<name>.bcv    Originaldatei
 *   data/canvas/<name>.json   gelesene Views (Cache)
 *   data/canvas/active.txt    Name der aktiven Datei
 */
require_once __DIR__ . '/CanvasParser.php';

class CanvasStore
{
    public static function dir()
    {
        $d = getenv('DATA_DIR');
        $base = $d ? rtrim($d, '/') : dirname(__DIR__, 2) . '/data';
        // Im Image liegt lib unter /var/www/lib, Daten unter /var/www/data
        if (!$d && is_dir(dirname(__DIR__) . '/data')) {
            $base = dirname(__DIR__) . '/data';
        }
        return $base . '/canvas';
    }

    public static function ensureDir()
    {
        $dir = self::dir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        return is_dir($dir) && is_writable($dir);
    }

    /** Erlaubte Dateinamen: Buchstaben, Ziffern, _ - . und Leerzeichen */
    public static function cleanName($name)
    {
        $name = basename((string)$name);
        $name = preg_replace('/\.bcv$/i', '', $name);
        $name = preg_replace('/[^A-Za-z0-9_\-. ]/', '_', $name);
        $name = trim($name, ". ");
        return $name === '' ? 'canvas' : substr($name, 0, 80);
    }

    public static function listFiles()
    {
        $out = [];
        foreach (glob(self::dir() . '/*.bcv') ?: [] as $f) {
            $out[] = [
                'name' => basename($f, '.bcv'),
                'size' => filesize($f),
                'time' => filemtime($f),
            ];
        }
        usort($out, function ($a, $b) {
            return strcasecmp($a['name'], $b['name']);
        });
        return $out;
    }

    public static function exists($name)
    {
        return is_file(self::dir() . '/' . self::cleanName($name) . '.bcv');
    }

    /** Speichert eine hochgeladene Datei. Gibt den Namen zurück oder wirft. */
    public static function store($tmpPath, $origName)
    {
        if (!self::ensureDir()) {
            throw new RuntimeException('Datenordner nicht beschreibbar: ' . self::dir());
        }
        $raw = file_get_contents($tmpPath);
        $parsed = (new CanvasParser())->parse($raw); // prüft das Format
        $name = self::cleanName($origName);
        $target = self::dir() . '/' . $name . '.bcv';
        if (file_put_contents($target, $raw) === false) {
            throw new RuntimeException('Datei konnte nicht gespeichert werden');
        }
        self::writeCache($name, $parsed);
        if (self::getActive() === null) {
            self::setActive($name);
        }
        return $name;
    }

    public static function delete($name)
    {
        $name = self::cleanName($name);
        @unlink(self::dir() . '/' . $name . '.bcv');
        @unlink(self::dir() . '/' . $name . '.json');
        if (self::getActive() === $name) {
            $files = self::listFiles();
            self::setActive($files ? $files[0]['name'] : null);
        }
    }

    public static function getActive()
    {
        $f = self::dir() . '/active.txt';
        $name = is_file($f) ? trim((string)file_get_contents($f)) : '';
        if ($name !== '' && self::exists($name)) {
            return $name;
        }
        $files = self::listFiles();
        return $files ? $files[0]['name'] : null;
    }

    public static function setActive($name)
    {
        self::ensureDir();
        $f = self::dir() . '/active.txt';
        if ($name === null) {
            @unlink($f);
            return;
        }
        file_put_contents($f, self::cleanName($name));
    }

    /** Gelesene Views, aus dem Cache oder neu gelesen. */
    public static function load($name)
    {
        $name = self::cleanName($name);
        $bcv = self::dir() . '/' . $name . '.bcv';
        if (!is_file($bcv)) {
            return null;
        }
        $json = self::dir() . '/' . $name . '.json';
        if (is_file($json) && filemtime($json) >= filemtime($bcv)) {
            $data = json_decode((string)file_get_contents($json), true);
            if (is_array($data) && isset($data['parser']) && $data['parser'] === CanvasParser::VERSION) {
                return $data;
            }
        }
        $data = CanvasParser::parseFile($bcv);
        self::writeCache($name, $data);
        return $data + ['parser' => CanvasParser::VERSION, 'name' => $name];
    }

    private static function writeCache($name, array $data)
    {
        $data['parser'] = CanvasParser::VERSION;
        $data['name'] = $name;
        @file_put_contents(self::dir() . '/' . $name . '.json',
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
