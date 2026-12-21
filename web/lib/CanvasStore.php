<?php
/**
 * Ablage der Canvas-Oberflächen im Datenordner (Volume):
 *   data/canvas/<name>.bcv              Originaldatei aus Biamp Canvas (optional)
 *   data/canvas/<name>.layout.json      transkodierte Oberfläche, von Hand bearbeitbar
 *   data/canvas/<name>.layout.new.json  neuer Import, falls das Layout bearbeitet war
 *   data/canvas/<name>.layout.bak.json  Sicherung vor dem Übernehmen eines neuen Imports
 *   data/canvas/active.txt              Name der aktiven Oberfläche
 *
 * Das Layout trägt eine Prüfsumme des erzeugten Inhalts. Weicht der Inhalt davon ab
 * (oder fehlt sie, z. B. bei einem hochgeladenen Layout), gilt es als bearbeitet und
 * wird von einem neuen .bcv-Import nicht überschrieben.
 */
require_once __DIR__ . '/CanvasParser.php';
foreach ([__DIR__ . '/../bridge/src', __DIR__ . '/../../bridge/src'] as $lib) {
    if (is_file($lib . '/Lang.php')) {
        require_once $lib . '/Lang.php';
        break;
    }
}

/** Der gespeicherte Stand ist neuer als der bearbeitete. */
class OutOfDateException extends RuntimeException
{
}

class CanvasStore
{
    const FORMAT = 'tesira-web-layout';
    const LAYOUT_VERSION = 1;
    const META = ['format', 'version', 'source', 'checksum', 'name', 'parser', 'edited'];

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
        $name = preg_replace('/(\.layout)?(\.new|\.bak)?\.json$/i', '', $name);
        $name = preg_replace('/\.bcv$/i', '', $name);
        // Umlaute usw. bleiben erhalten; bei ungültigem UTF-8 nur ASCII
        $clean = preg_replace('/[^\p{L}\p{M}\p{N}_\-. ]/u', '_', $name);
        if ($clean === null) {
            $clean = preg_replace('/[^A-Za-z0-9_\-. ]/', '_', $name);
        }
        $clean = trim(preg_replace('/^(.{0,80}).*$/us', '$1', $clean), '. ');
        return $clean === '' ? 'canvas' : $clean;
    }

    public static function path($name, $kind = 'layout')
    {
        $base = self::dir() . '/' . self::cleanName($name);
        switch ($kind) {
            case 'bcv': return $base . '.bcv';
            case 'new': return $base . '.layout.new.json';
            case 'bak': return $base . '.layout.bak.json';
            default:    return $base . '.layout.json';
        }
    }

    public static function listFiles()
    {
        $names = [];
        foreach (glob(self::dir() . '/*.bcv') ?: [] as $f) {
            $names[basename($f, '.bcv')] = true;
        }
        foreach (glob(self::dir() . '/*.layout.json') ?: [] as $f) {
            $names[basename($f, '.layout.json')] = true;
        }
        $out = [];
        foreach (array_keys($names) as $n) {
            $n = (string)$n;
            $layout = self::path($n);
            $bcv = self::path($n, 'bcv');
            $time = max(is_file($layout) ? filemtime($layout) : 0, is_file($bcv) ? filemtime($bcv) : 0);
            $out[] = [
                'name' => $n,
                'time' => $time,
                'bcv' => is_file($bcv),
                'layout' => is_file($layout),
                'pending' => is_file(self::path($n, 'new')),
                'backup' => is_file(self::path($n, 'bak')),
                'edited' => false,
                'editor' => false,
            ];
            if (is_file($layout)) {
                $data = self::readJson($layout);
                $k = count($out) - 1;
                $out[$k]['edited'] = self::isEdited($data);
                $out[$k]['editor'] = self::isEditorLayout($data);
            }
        }
        usort($out, function ($a, $b) {
            return strcasecmp($a['name'], $b['name']);
        });
        return $out;
    }

    public static function exists($name)
    {
        return is_file(self::path($name)) || is_file(self::path($name, 'bcv'));
    }

    /**
     * Speichert eine hochgeladene .bcv-Datei und erzeugt das Layout.
     * Gibt ['name' => ..., 'kept' => bool] zurück; kept = bearbeitetes Layout blieb erhalten.
     */
    public static function store($tmpPath, $origName)
    {
        if (!self::ensureDir()) {
            throw new RuntimeException(t('Datenordner nicht beschreibbar') . ': ' . self::dir());
        }
        $raw = file_get_contents($tmpPath);
        $parsed = (new CanvasParser())->parse($raw); // prüft das Format
        $name = self::cleanName($origName);
        if (file_put_contents(self::path($name, 'bcv'), $raw) === false) {
            throw new RuntimeException(t('Datei konnte nicht gespeichert werden'));
        }
        $layout = self::makeLayout($name, $parsed, $raw);
        $kept = false;
        $cur = is_file(self::path($name)) ? self::readJson(self::path($name)) : null;
        if ($cur && self::isEdited($cur)) {
            self::writeLayout(self::path($name, 'new'), $layout);   // Änderungen nicht überschreiben
            $kept = true;
        } else {
            self::writeLayout(self::path($name), $layout);
            @unlink(self::path($name, 'new'));
        }
        @unlink(self::dir() . '/' . $name . '.json');   // alter Cache bis Version 4
        if (self::getActive() === null) {
            self::setActive($name);
        }
        return ['name' => $name, 'kept' => $kept];
    }

    /** Speichert ein hochgeladenes (bearbeitetes) Layout. Es gilt danach als bearbeitet. */
    public static function storeLayout($tmpPath, $origName)
    {
        if (!self::ensureDir()) {
            throw new RuntimeException(t('Datenordner nicht beschreibbar') . ': ' . self::dir());
        }
        $data = json_decode((string)file_get_contents($tmpPath), true);
        self::validate($data);
        $name = self::cleanName($origName);
        if (is_file(self::path($name))) {
            @copy(self::path($name), self::path($name, 'bak'));
        }
        unset($data['checksum']);
        $data['format'] = self::FORMAT;
        $data['version'] = self::LAYOUT_VERSION;
        self::writeLayout(self::path($name), $data);
        if (self::getActive() === null) {
            self::setActive($name);
        }
        return $name;
    }

    /** Im Browser-Editor gebaute Oberfläche? (Bedienfelder als "panels" je View) */
    public static function isEditorLayout($data)
    {
        return is_array($data) && !empty($data['editor']);
    }

    /** Kennung des gespeicherten Standes, damit zwei Fenster sich nicht überschreiben. */
    public static function revision($name)
    {
        $f = self::path($name);
        return is_file($f) ? sha1_file($f) : '';
    }

    /**
     * Speichert eine Oberfläche aus dem Editor; die vorherige Fassung wird gesichert.
     * $base = Stand, auf dem die Änderung beruht ('' = neu). Liefert den neuen Stand.
     */
    public static function saveEditor($name, $data, $base)
    {
        if (!self::ensureDir()) {
            throw new RuntimeException(t('Datenordner nicht beschreibbar') . ': ' . self::dir());
        }
        self::validate($data);
        if (!self::isEditorLayout($data)) {
            throw new RuntimeException(t('Keine Oberfläche aus dem Editor'));
        }
        $name = self::cleanName($name);
        if (self::exists($name) && !self::isEditorLayout(self::readJson(self::path($name)))) {
            throw new RuntimeException(t('Der Name „%s“ gehört schon zu einer Canvas-Datei. Bitte anders benennen.', $name));
        }
        if (self::revision($name) !== $base) {
            throw new OutOfDateException($base === ''
                ? t('Eine Oberfläche „%s“ gibt es schon.', $name)
                : t('Die Oberfläche wurde inzwischen an anderer Stelle geändert.'));
        }
        if ($base !== '') {
            @copy(self::path($name), self::path($name, 'bak'));
        }
        foreach (['checksum', 'name', 'edited', 'source'] as $k) {
            unset($data[$k]);
        }
        $data = ['format' => self::FORMAT, 'version' => self::LAYOUT_VERSION] + $data;
        self::writeLayout(self::path($name), $data);
        if (self::getActive() === null) {
            self::setActive($name);
        }
        return ['name' => $name, 'rev' => self::revision($name)];
    }

    /** Neuen Import übernehmen bzw. Layout neu aus der .bcv erzeugen; das alte wird gesichert. */
    public static function regenerate($name)
    {
        $name = self::cleanName($name);
        if (is_file(self::path($name, 'new'))) {
            $layout = self::readJson(self::path($name, 'new'));
        } elseif (is_file(self::path($name, 'bcv'))) {
            $raw = file_get_contents(self::path($name, 'bcv'));
            $layout = self::makeLayout($name, (new CanvasParser())->parse($raw), $raw);
        } else {
            throw new RuntimeException(t('Keine .bcv-Datei vorhanden'));
        }
        if (is_file(self::path($name))) {
            @copy(self::path($name), self::path($name, 'bak'));
        }
        self::writeLayout(self::path($name), $layout);
        @unlink(self::path($name, 'new'));
    }

    /** Sicherung wiederherstellen (tauscht Layout und Sicherung). */
    public static function restoreBackup($name)
    {
        $l = self::path($name);
        $b = self::path($name, 'bak');
        if (!is_file($b)) {
            throw new RuntimeException(t('Keine Sicherung vorhanden'));
        }
        $tmp = $l . '.swap';
        @rename($l, $tmp);
        rename($b, $l);
        @rename($tmp, $b);
    }

    public static function delete($name)
    {
        $name = self::cleanName($name);
        foreach (['bcv', 'layout', 'new', 'bak'] as $k) {
            @unlink(self::path($name, $k));
        }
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

    /** Layout der Oberfläche; wird bei Bedarf aus der .bcv erzeugt. */
    public static function load($name)
    {
        $name = self::cleanName($name);
        $lp = self::path($name);
        $bcv = self::path($name, 'bcv');
        if (is_file($lp)) {
            $data = self::readJson($lp);
            if (!is_array($data) || !isset($data['views'])) {
                throw new RuntimeException(t('Layout-Datei ist kein gültiges JSON') . ': ' . basename($lp)
                    . (json_last_error() ? ' (' . json_last_error_msg() . ')' : ''));
            }
            // Unbearbeitetes Layout eines älteren Lesers: neu erzeugen
            $old = !isset($data['source']['parser']) || $data['source']['parser'] !== CanvasParser::VERSION;
            if (!($old && is_file($bcv) && !self::isEdited($data))) {
                $data['name'] = $name;
                $data['edited'] = self::isEdited($data);
                return $data;
            }
        }
        if (!is_file($bcv)) {
            return null;
        }
        $raw = file_get_contents($bcv);
        $data = self::makeLayout($name, (new CanvasParser())->parse($raw), $raw);
        self::ensureDir();
        self::writeLayout($lp, $data);
        $data['name'] = $name;
        $data['edited'] = false;
        return $data;
    }

    /** Bearbeitet = Inhalt passt nicht (mehr) zur Prüfsumme des Imports. */
    public static function isEdited($data)
    {
        if (!is_array($data)) {
            return false;
        }
        return !isset($data['checksum']) || $data['checksum'] !== self::checksum($data);
    }

    private static function checksum(array $data)
    {
        foreach (self::META as $k) {
            unset($data[$k]);
        }
        return sha1(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private static function makeLayout($name, array $parsed, $raw)
    {
        $content = [
            'width' => $parsed['width'],
            'height' => $parsed['height'],
            'background' => isset($parsed['background']) ? $parsed['background'] : null,
            'views' => $parsed['views'],
        ];
        if (!empty($parsed['warnings'])) {
            $content['warnings'] = $parsed['warnings'];
        }
        $meta = [
            'format' => self::FORMAT,
            'version' => self::LAYOUT_VERSION,
            'source' => [
                'file' => $name . '.bcv',
                'sha1' => sha1($raw),
                'parser' => CanvasParser::VERSION,
                'imported' => date('c'),
            ],
        ];
        $layout = $meta + $content;
        $layout['checksum'] = self::checksum($layout);
        return $layout;
    }

    private static function validate($data)
    {
        if (!is_array($data)) {
            throw new RuntimeException(t('Keine gültige JSON-Datei') . ' (' . json_last_error_msg() . ')');
        }
        if (!isset($data['width'], $data['height'], $data['views']) || !is_array($data['views'])) {
            throw new RuntimeException(t('Layout braucht width, height und views'));
        }
        foreach ($data['views'] as $i => $v) {
            if (!isset($v['id'], $v['name'], $v['objects']) || !is_array($v['objects'])) {
                throw new RuntimeException(t('View %d braucht id, name und objects', $i + 1));
            }
            foreach ($v['objects'] as $j => $o) {
                if (!isset($o['t'], $o['x'], $o['y'], $o['w'], $o['h'])) {
                    throw new RuntimeException(t('View „%s“, Objekt %d: t, x, y, w, h fehlen', $v['name'], $j + 1));
                }
            }
        }
    }

    private static function readJson($path)
    {
        return json_decode((string)@file_get_contents($path), true);
    }

    /**
     * Schreibt das Layout gut lesbar: oben eingerückt, jedes Objekt auf einer Zeile,
     * damit man es im Texteditor bearbeiten und vergleichen kann. Atomar.
     */
    private static function writeLayout($path, array $data)
    {
        $f = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
        $out = "{\n";
        $keys = array_keys($data);
        foreach ($keys as $i => $k) {
            $last = $i === count($keys) - 1;
            $out .= '  ' . json_encode((string)$k) . ': ';
            if ($k === 'views') {
                $out .= "[\n";
                foreach ($data['views'] as $vi => $v) {
                    $out .= "    {";
                    $parts = [];
                    foreach ($v as $vk => $vv) {
                        if ($vk === 'objects') {
                            continue;
                        }
                        $parts[] = json_encode((string)$vk) . ': ' . json_encode($vv, $f);
                    }
                    $out .= implode(', ', $parts) . ', "objects": [';
                    $objs = isset($v['objects']) ? $v['objects'] : [];
                    foreach ($objs as $oi => $o) {
                        $out .= "\n      " . json_encode($o, $f) . ($oi < count($objs) - 1 ? ',' : '');
                    }
                    $out .= ($objs ? "\n    " : '') . ']}' . ($vi < count($data['views']) - 1 ? ',' : '') . "\n";
                }
                $out .= '  ]';
            } else {
                $out .= str_replace("\n", "\n  ", json_encode($data[$k], $f | JSON_PRETTY_PRINT));
            }
            $out .= ($last ? '' : ',') . "\n";
        }
        $out .= "}\n";
        $tmp = $path . '.tmp';
        if (file_put_contents($tmp, $out) === false || !rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException(t('Layout konnte nicht gespeichert werden'));
        }
    }
}
