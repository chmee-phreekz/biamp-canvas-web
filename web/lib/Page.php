<?php
/** Gemeinsamer Rahmen der Seiten: Sprache, Design, Kopfzeile, Skripte. */
class Page
{
    /** Hauptmenü: Datei => Beschriftung (Schlüssel für t()) */
    private static function menu()
    {
        return ['index.php' => t('Bedienung'), 'canvas.php' => t('Canvas-Dateien'), 'editor.php' => 'Editor',
            'settings.php' => t('Einstellungen'), 'test.php' => 'Test'];
    }

    /** ?theme= und ?lang= auswerten; vor jeder Ausgabe aufrufen. Liefert die Einstellungen. */
    public static function begin()
    {
        Themes::handleQuery();
        Lang::handleQuery();
        header('Content-Type: text/html; charset=utf-8');
        return Settings::load();
    }

    /** Anhang für Adressen, damit Browser nach einem Update nichts Altes zeigen */
    public static function v()
    {
        return '?v=' . rawurlencode(Version::get());
    }

    /**
     * Anfang bis einschließlich <head>.
     * $surface: Bedienoberfläche oder Editor (canvas.css) statt Verwaltungsseite (app.css)
     */
    public static function head($title, array $settings, $surface = false, $viewport = '')
    {
        ?><!DOCTYPE html>
<html lang="<?php echo Lang::current(); ?>"<?php echo Themes::htmlAttrs($settings); ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1<?php echo $viewport; ?>">
<title><?php echo h($title); ?></title>
<?php
        echo Themes::headTags($settings, self::v(), $surface ? ['canvas.css'] : ['tokens.css', 'app.css']);
    }

    /**
     * Kopfzeile der Verwaltungsseiten mit Menü und Verbindungsanzeige.
     * $ownConnection: Die Seite verbindet sich selbst und bedient die Anzeige mit (status.js)
     */
    public static function topbar($current, array $settings, $ownConnection = false)
    {
        ?>
<header class="topbar">
    <?php echo Themes::logoHtml(self::v(), 'index.php'); ?>

    <h1>Tesira Web <small class="version" title="Version"><?php echo h(Version::label()); ?></small></h1>
    <nav class="nav">
<?php foreach (self::menu() as $file => $label): ?>
        <a href="<?php echo $file; ?>"<?php echo $file === $current ? ' class="current"' : ''; ?>><?php echo $label; ?></a>
<?php endforeach; ?>
    </nav>
    <?php echo Themes::pickerHtml($settings); ?>
    <?php echo Lang::pickerHtml(); ?>
    <div id="status" class="status off"<?php echo $ownConnection ? ' data-own' : ''; ?>><?php echo t('Keine Verbindung'); ?></div>
</header>
<?php
    }

    /** Skripte aus assets/js (ohne .js) und Seitenende; i18n und tesira kommen immer zuerst */
    public static function end(array $scripts)
    {
        foreach (array_merge(['i18n', 'tesira'], $scripts) as $s) {
            echo '<script src="assets/js/' . $s . '.js' . self::v() . '"></script>' . "\n";
        }
        echo "</body>\n</html>\n";
    }
}
