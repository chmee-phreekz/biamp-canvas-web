<?php
/**
 * Sprache der Weboberfläche (Deutsch, Englisch).
 *
 * Die deutschen Texte stehen im Code und sind zugleich die Schlüssel, die
 * englischen in lang/en.php (für JavaScript in assets/js/i18n.js). Fehlt eine
 * Übersetzung, erscheint der deutsche Text.
 *
 * Auswahl: Cookie des Geräts > Einstellung ("language") > Sprache des Browsers > Englisch.
 */
require_once __DIR__ . '/Settings.php';

class Lang
{
    const COOKIE = 'tw_lang';
    const ALL = ['de' => 'Deutsch', 'en' => 'English'];

    private static $dict = null;

    /** ?lang=de|en merkt die Sprache für dieses Gerät, ?lang= setzt sie zurück. Vor jeder Ausgabe aufrufen. */
    public static function handleQuery()
    {
        if (!isset($_GET['lang']) || !is_string($_GET['lang']) || headers_sent()) {
            return;
        }
        $id = $_GET['lang'];
        if (isset(self::ALL[$id])) {
            setcookie(self::COOKIE, $id, ['expires' => time() + 31536000, 'path' => '/', 'samesite' => 'Lax']);
        } elseif ($id === '') {
            setcookie(self::COOKIE, '', ['expires' => time() - 3600, 'path' => '/', 'samesite' => 'Lax']);
        }
        // Ohne den Parameter neu laden, damit er nicht in der Adresse stehen bleibt
        $rest = $_GET;
        unset($rest['lang']);
        header('Location: ' . basename($_SERVER['SCRIPT_NAME']) . ($rest ? '?' . http_build_query($rest) : ''), true, 303);
        exit;
    }

    public static function current()
    {
        $cookie = isset($_COOKIE[self::COOKIE]) && is_string($_COOKIE[self::COOKIE]) ? $_COOKIE[self::COOKIE] : '';
        if (isset(self::ALL[$cookie])) {
            return $cookie;
        }
        $set = Settings::load()['language'];
        return isset(self::ALL[$set]) ? $set : self::fromBrowser();
    }

    /** Erste unterstützte Sprache aus Accept-Language (Browser senden sie nach Vorliebe sortiert). */
    private static function fromBrowser()
    {
        $accept = isset($_SERVER['HTTP_ACCEPT_LANGUAGE']) ? strtolower($_SERVER['HTTP_ACCEPT_LANGUAGE']) : '';
        foreach (explode(',', $accept) as $part) {
            $id = substr(trim($part), 0, 2);
            if (isset(self::ALL[$id])) {
                return $id;
            }
        }
        return 'en';
    }

    public static function text($key, array $args = [])
    {
        if (self::$dict === null) {
            self::$dict = self::current() === 'en' ? require __DIR__ . '/lang/en.php' : [];
        }
        $s = isset(self::$dict[$key]) ? self::$dict[$key] : $key;
        return $args ? vsprintf($s, $args) : $s;
    }

    /** Umschalter für die Kopfzeile (pro Gerät). */
    public static function pickerHtml()
    {
        $cur = self::current();
        $rest = $_GET;
        $out = '<span class="lang-pick" role="group" aria-label="' . htmlspecialchars(t('Sprache'), ENT_QUOTES, 'UTF-8') . '">';
        foreach (self::ALL as $id => $name) {
            $rest['lang'] = $id;
            $out .= '<a href="?' . htmlspecialchars(http_build_query($rest), ENT_QUOTES, 'UTF-8') . '" lang="' . $id . '" title="' . $name . '"'
                  . ($id === $cur ? ' class="on" aria-current="true"' : '') . '>' . strtoupper($id) . '</a>';
        }
        return $out . '</span>';
    }
}

/** Text in der gewählten Sprache; weitere Werte ersetzen %s, %d … */
function t($key, ...$args)
{
    return Lang::text($key, $args);
}
