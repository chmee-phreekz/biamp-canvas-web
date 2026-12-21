<?php
/**
 * Ablage der Tesira-Dateien im Datenordner (Volume):
 *   data/tesira/<name>.tmf           Originaldatei
 *   data/tesira/<name>.modules.json  ausgelesene Module (wird bei neuem Leser neu erzeugt)
 */
require_once __DIR__ . '/CanvasStore.php';
require_once __DIR__ . '/TesiraFile.php';

class TesiraStore
{
    public static function dir()
    {
        return dirname(CanvasStore::dir()) . '/tesira';
    }

    public static function cleanName($name)
    {
        return CanvasStore::cleanName(preg_replace('/\.tmf$/i', '', basename((string)$name)));
    }

    private static function path($name, $ext = '.tmf')
    {
        return self::dir() . '/' . self::cleanName($name) . $ext;
    }

    /** Neueste Datei zuerst */
    public static function listFiles()
    {
        $out = [];
        foreach (glob(self::dir() . '/*.tmf') ?: [] as $f) {
            $out[] = ['name' => basename($f, '.tmf'), 'time' => filemtime($f)];
        }
        usort($out, function ($a, $b) {
            return $b['time'] - $a['time'] ?: strnatcasecmp($b['name'], $a['name']);
        });
        return $out;
    }

    public static function store($tmpPath, $origName)
    {
        if (!is_dir(self::dir())) {
            @mkdir(self::dir(), 0775, true);
        }
        if (!is_writable(self::dir())) {
            throw new RuntimeException(t('Datenordner nicht beschreibbar') . ': ' . self::dir());
        }
        $raw = (string)file_get_contents($tmpPath);
        $data = (new TesiraFile())->parse($raw);   // prüft das Format
        if (!$data['modules']) {
            throw new RuntimeException(t('In der Tesira-Datei wurden keine Module gefunden'));
        }
        $name = self::cleanName($origName);
        self::write(self::path($name), $raw);
        self::write(self::path($name, '.modules.json'), self::json($data));
        return $name;
    }

    public static function load($name)
    {
        $file = self::path($name);
        if (!is_file($file)) {
            return null;
        }
        $cache = self::path($name, '.modules.json');
        $data = json_decode((string)@file_get_contents($cache), true);
        if (!is_array($data) || !isset($data['parser'], $data['modules']) || $data['parser'] !== TesiraFile::VERSION
            || filemtime($cache) < filemtime($file)) {
            $data = TesiraFile::parseFile($file);
            @file_put_contents($cache, self::json($data));
        }
        $data['name'] = self::cleanName($name);
        return $data;
    }

    private static function json(array $data)
    {
        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    private static function write($path, $content)
    {
        $tmp = $path . '.tmp';
        if (file_put_contents($tmp, $content) === false || !rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException(t('Datei konnte nicht gespeichert werden'));
        }
    }
}
