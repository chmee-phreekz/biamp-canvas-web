<?php
/** Dateien so schreiben, dass nie ein halber Stand liegen bleibt oder gelesen wird. */
class Files
{
    /** Schreibt in eine eigene Nebendatei und benennt sie um; false bei Fehler. */
    public static function write($path, $content)
    {
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return false;
        }
        $tmp = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, $content) !== strlen($content) || !@rename($tmp, $path)) {
            @unlink($tmp);
            return false;
        }
        return true;
    }
}
