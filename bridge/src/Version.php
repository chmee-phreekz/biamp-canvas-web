<?php
/**
 * Versionsnummer von Tesira Web. Quelle ist die Datei VERSION im Hauptordner
 * (im Image /var/www/VERSION). GitHub Actions baut daraus die Image-Tags.
 */
class Version
{
    public static function get()
    {
        static $v = null;
        if ($v === null) {
            $v = 'dev';
            foreach ([dirname(__DIR__, 2) . '/VERSION', '/var/www/VERSION'] as $f) {
                if (is_file($f)) {
                    $v = trim((string)file_get_contents($f));
                    break;
                }
            }
        }
        return $v;
    }

    /** "v0.7.3" für die Anzeige */
    public static function label()
    {
        $v = self::get();
        return preg_match('/^\d/', $v) ? 'v' . $v : $v;
    }
}
