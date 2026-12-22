<?php
/**
 * Einstellungen, gespeichert als JSON im Datenordner (Volume),
 * damit sie Container-Updates überleben. Wird von der Brücke und
 * von settings.php gemeinsam benutzt.
 *
 * Reihenfolge: Datei > Umgebungsvariable > Standardwert
 */
class Settings
{
    public static function file()
    {
        $f = getenv('SETTINGS_FILE');
        if ($f) {
            return $f;
        }
        return self::dataDir() . '/settings.json';
    }

    public static function dataDir()
    {
        $d = getenv('DATA_DIR');
        if ($d) {
            return rtrim($d, '/');
        }
        // Image: /var/www/bridge/src -> /var/www/data, Repo: bridge/src -> data
        return dirname(__DIR__, 2) . '/data';
    }

    public static function defaults()
    {
        $env = function ($name, $default) {
            $v = getenv($name);
            return ($v === false || $v === '') ? $default : $v;
        };
        return [
            'tesiraHost' => (string)$env('TESIRA_HOST', ''),
            'tesiraPort' => (int)$env('TESIRA_PORT', 23),
            'meterRate'  => (int)$env('METER_RATE', 100),
            'allowRaw'   => $env('ALLOW_RAW', '1') === '1',
            'theme'      => (string)$env('THEME', 'canvas'),
            'optimizeUi' => $env('OPTIMIZE_UI', '0') === '1',
            'language'   => (string)$env('UI_LANGUAGE', 'auto'),
        ];
    }

    public static function load()
    {
        $s = self::defaults();
        $f = self::file();
        if (is_file($f)) {
            $data = json_decode((string)@file_get_contents($f), true);
            if (is_array($data)) {
                foreach ($s as $k => $v) {
                    if (array_key_exists($k, $data)) {
                        $s[$k] = $data[$k];
                    }
                }
            }
        }
        return self::normalize($s);
    }

    public static function mtime()
    {
        clearstatcache(true, self::file());
        $t = @filemtime(self::file());
        return $t === false ? 0 : $t;
    }

    /** Prüft Eingaben. Gibt [bereinigte Werte, Fehlerliste] zurück. */
    public static function validate(array $in)
    {
        $errors = [];
        $host = trim((string)(isset($in['tesiraHost']) ? $in['tesiraHost'] : ''));
        if ($host !== '' && !filter_var($host, FILTER_VALIDATE_IP)
            && !preg_match('/^(?=.{1,253}$)[A-Za-z0-9]([A-Za-z0-9-]{0,62})(\.[A-Za-z0-9]([A-Za-z0-9-]{0,62}))*$/', $host)) {
            $errors['tesiraHost'] = t('Bitte eine gültige IP-Adresse oder einen Hostnamen eingeben.');
        }
        $port = isset($in['tesiraPort']) ? $in['tesiraPort'] : 23;
        if (!ctype_digit((string)$port) || (int)$port < 1 || (int)$port > 65535) {
            $errors['tesiraPort'] = t('Port muss zwischen 1 und 65535 liegen.');
        }
        $rate = isset($in['meterRate']) ? $in['meterRate'] : 100;
        if (!ctype_digit((string)$rate) || (int)$rate < 20 || (int)$rate > 5000) {
            $errors['meterRate'] = t('Meter-Rate muss zwischen 20 und 5000 ms liegen.');
        }
        $theme = trim((string)(isset($in['theme']) ? $in['theme'] : 'canvas'));
        if (!preg_match('/^[a-z0-9][a-z0-9_-]{0,39}$/', $theme)) {
            $errors['theme'] = t('Ungültiges Design.');
            $theme = 'canvas';
        }
        $clean = [
            'tesiraHost' => $host,
            'tesiraPort' => (int)$port,
            'meterRate'  => (int)$rate,
            'allowRaw'   => !empty($in['allowRaw']),
            'theme'      => $theme,
            'optimizeUi' => !empty($in['optimizeUi']),
            'language'   => isset($in['language']) && in_array($in['language'], ['de', 'en'], true) ? $in['language'] : 'auto',
        ];
        return [$clean, $errors];
    }

    public static function save(array $s)
    {
        $s = self::normalize($s);
        $dir = dirname(self::file());
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            return false;
        }
        $tmp = self::file() . '.tmp';
        $json = json_encode($s, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (@file_put_contents($tmp, $json . "\n") === false) {
            return false;
        }
        return @rename($tmp, self::file());
    }

    private static function normalize(array $s)
    {
        $s['tesiraHost'] = trim((string)$s['tesiraHost']);
        $s['tesiraPort'] = max(1, min(65535, (int)$s['tesiraPort']));
        $s['meterRate'] = max(20, min(5000, (int)$s['meterRate']));
        $s['allowRaw'] = (bool)$s['allowRaw'];
        $s['optimizeUi'] = !empty($s['optimizeUi']);
        $s['language'] = in_array($s['language'], ['de', 'en'], true) ? $s['language'] : 'auto';
        $s['theme'] = preg_match('/^[a-z0-9][a-z0-9_-]{0,39}$/', (string)$s['theme']) ? (string)$s['theme'] : 'canvas';
        return $s;
    }
}
