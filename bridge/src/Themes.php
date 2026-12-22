<?php
/**
 * Design-Themes (CSS-Templates).
 *
 * Ein Theme ist eine einzelne CSS-Datei, die die Variablen aus app.css
 * überschreibt. Es gibt zwei Orte:
 *   - mitgelieferte Themes: web/public/assets/css/themes/<id>.css
 *   - eigene Themes:        <Datenordner>/themes/<id>.css (Volume, überlebt Updates)
 * Eigene Themes mit gleicher ID ersetzen ein mitgeliefertes.
 *
 * Kopf jeder Datei (erster Kommentar):
 *   /* @theme
 *    * name: Art Deco
 *    * mode: light
 *    * description: Kurzbeschreibung
 *    * swatches: #ded6c2 #203b3e #2c5654 #b67d50
 *    *\/
 *
 * Auswahl: Standard in settings.json ("theme"), pro Gerät per Cookie überschreibbar.
 */
require_once __DIR__ . '/Lang.php';

class Themes
{
    const COOKIE = 'tw_theme';
    const FALLBACK = 'canvas';

    private static $cache = null;

    public static function builtinDir()
    {
        $candidates = [];
        if (!empty($_SERVER['DOCUMENT_ROOT'])) {
            $candidates[] = rtrim($_SERVER['DOCUMENT_ROOT'], '/') . '/assets/css/themes';
        }
        $candidates[] = dirname(__DIR__, 2) . '/html/assets/css/themes';       // Image
        $candidates[] = dirname(__DIR__, 2) . '/web/public/assets/css/themes'; // Repo
        foreach ($candidates as $d) {
            if (is_dir($d)) {
                return $d;
            }
        }
        return end($candidates);
    }

    public static function customDir()
    {
        return Settings::dataDir() . '/themes';
    }

    public static function validId($id)
    {
        return is_string($id) && preg_match('/^[a-z0-9][a-z0-9_-]{0,39}$/', $id);
    }

    /** Alle Themes, sortiert: hell, dann dunkel, dann Name. */
    public static function all()
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        $list = [];
        foreach (['builtin' => self::builtinDir(), 'custom' => self::customDir()] as $source => $dir) {
            foreach ((array)glob($dir . '/*.css') as $file) {
                $id = basename($file, '.css');
                if (!self::validId($id)) {
                    continue;
                }
                $meta = self::readMeta($file);
                $meta['id'] = $id;
                $meta['source'] = $source;
                $meta['file'] = $file;
                $meta['url'] = $source === 'builtin'
                    ? 'assets/css/themes/' . rawurlencode($id) . '.css?v=' . filemtime($file)
                    : 'theme.php?id=' . rawurlencode($id) . '&v=' . filemtime($file);
                $list[$id] = $meta;
            }
        }
        uasort($list, function ($a, $b) {
            $order = ['light' => 0, 'dark' => 1];
            $ma = isset($order[$a['mode']]) ? $order[$a['mode']] : 2;
            $mb = isset($order[$b['mode']]) ? $order[$b['mode']] : 2;
            if ($a['id'] === self::FALLBACK) { return 1; }
            if ($b['id'] === self::FALLBACK) { return -1; }
            return $ma === $mb ? strcasecmp($a['name'], $b['name']) : $ma - $mb;
        });
        return self::$cache = $list;
    }

    public static function get($id)
    {
        $all = self::all();
        return isset($all[$id]) ? $all[$id] : null;
    }

    private static function readMeta($file)
    {
        $meta = ['name' => basename($file, '.css'), 'mode' => 'dark', 'description' => '', 'swatches' => []];
        $head = (string)@file_get_contents($file, false, null, 0, 2048);
        if (preg_match('#/\*\s*@theme(.*?)\*/#s', $head, $m)) {
            foreach (preg_split('/\R/', $m[1]) as $line) {
                if (preg_match('/^\s*\*?\s*(name|mode|description|swatches)\s*:\s*(.+?)\s*$/i', $line, $kv)) {
                    $key = strtolower($kv[1]);
                    if ($key === 'swatches') {
                        preg_match_all('/#[0-9a-fA-F]{3,8}\b/', $kv[2], $sw);
                        $meta['swatches'] = $sw[0];
                    } elseif ($key === 'mode') {
                        $meta['mode'] = strtolower($kv[2]) === 'light' ? 'light' : 'dark';
                    } else {
                        $meta[$key] = $kv[2];
                    }
                }
            }
        }
        return $meta;
    }

    /**
     * ?theme=<id> in der Adresse wählt das Design für dieses Gerät (wie die
     * Auswahl oben rechts), ?theme= ohne Wert setzt es zurück. Vor jeder Ausgabe aufrufen.
     */
    public static function handleQuery()
    {
        if (!isset($_GET['theme']) || !is_string($_GET['theme']) || headers_sent()) {
            return;
        }
        $id = $_GET['theme'];
        if ($id === '' || $id === 'default') {
            setcookie(self::COOKIE, '', ['expires' => time() - 3600, 'path' => '/', 'samesite' => 'Lax']);
            unset($_COOKIE[self::COOKIE]);
        } elseif (self::validId($id) && self::get($id)) {
            setcookie(self::COOKIE, $id, ['expires' => time() + 31536000, 'path' => '/', 'samesite' => 'Lax']);
            $_COOKIE[self::COOKIE] = $id;
        }
    }

    /** Aktives Theme: Cookie des Geräts > Einstellung > Fallback. */
    public static function current(array $settings, $ignoreCookie = false)
    {
        $cookie = !$ignoreCookie && isset($_COOKIE[self::COOKIE]) ? $_COOKIE[self::COOKIE] : '';
        if (self::validId($cookie) && self::get($cookie)) {
            return self::get($cookie);
        }
        $id = isset($settings['theme']) ? (string)$settings['theme'] : '';
        if (self::validId($id) && self::get($id)) {
            return self::get($id);
        }
        $fb = self::get(self::FALLBACK);
        if ($fb) {
            return $fb;
        }
        $all = self::all();
        return $all ? reset($all) : null;
    }

    private static function h($s)
    {
        return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    }

    /** Web-Icons: rund für den Browser-Tab, eckig für den Startbildschirm (iOS/Android). */
    public static function iconTags($v)
    {
        $v = self::h($v);
        return '<link rel="icon" type="image/png" sizes="32x32" href="assets/img/favicon-32.png' . $v . '">' . "\n"
             . '<link rel="icon" type="image/png" sizes="192x192" href="assets/img/icon-192.png' . $v . '">' . "\n"
             . '<link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png' . $v . '">' . "\n";
    }

    /** Logo oben links; mit $href als Link. */
    public static function logoHtml($v, $href = '')
    {
        $img = '<img src="assets/img/logo.png' . self::h($v) . '" width="28" height="28" alt="">';
        return $href === ''
            ? '<span class="logo">' . $img . '</span>'
            : '<a class="logo" href="' . self::h($href) . '" title="' . t('Bedienung') . '" aria-label="' . t('Bedienung') . '">' . $img . '</a>';
    }

    /** <link>-Tags für den <head>. $v = Cache-Version, $css = Dateien aus assets/css. */
    public static function headTags(array $settings, $v, array $css)
    {
        $t = self::current($settings);
        $out = self::iconTags($v)
             . '<link rel="stylesheet" href="assets/fonts/fonts.css' . self::h($v) . '">' . "\n";
        foreach ($css as $file) {
            $out .= '<link rel="stylesheet" href="assets/css/' . $file . self::h($v) . '">' . "\n";
        }
        if ($t) {
            $out .= '<meta name="color-scheme" content="' . ($t['mode'] === 'light' ? 'light' : 'dark') . '">' . "\n"
                  . '<link rel="stylesheet" id="theme-css" href="' . self::h($t['url']) . '">' . "\n";
        }
        return $out;
    }

    /** Attribute für <html>, damit Themes gezielt Regeln setzen können. */
    public static function htmlAttrs(array $settings)
    {
        $t = self::current($settings);
        if (!$t) {
            return '';
        }
        return ' data-theme="' . self::h($t['id']) . '" data-theme-mode="' . self::h($t['mode']) . '"';
    }

    /** Kleine Auswahl in der Kopfzeile (pro Gerät, per Cookie). */
    public static function pickerHtml(array $settings)
    {
        $cur = self::current($settings);
        $cookie = isset($_COOKIE[self::COOKIE]) && self::validId($_COOKIE[self::COOKIE]) && self::get($_COOKIE[self::COOKIE]);
        $def = self::current($settings, true);
        $out = '<label class="theme-pick" title="' . self::h(t('Design für dieses Gerät')) . '"><select id="themePick" aria-label="' . self::h(t('Design')) . '"'
             . ($def ? ' data-default-url="' . self::h($def['url']) . '" data-default-mode="' . self::h($def['mode']) . '" data-default-id="' . self::h($def['id']) . '"' : '') . '>';
        $out .= '<option value=""' . ($cookie ? '' : ' selected') . '>' . self::h(t('Design: Standard')) . '</option>';
        foreach (self::all() as $t) {
            $sel = ($cookie && $cur && $cur['id'] === $t['id']) ? ' selected' : '';
            $out .= '<option value="' . self::h($t['id']) . '" data-url="' . self::h($t['url']) . '" data-mode="' . self::h($t['mode']) . '"' . $sel . '>'
                  . self::h(t($t['name'])) . ' (' . ($t['mode'] === 'light' ? t('hell') : t('dunkel')) . ')</option>';
        }
        $out .= '</select></label>';
        return $out;
    }
}
