<?php
/**
 * Dateiablage und Seiten: php tests/web.php
 * Eigene .bcv- und .tmf-Dateien lassen sich mitprüfen: php tests/web.php <Datei> …
 */
require __DIR__ . '/lib.php';

$root = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/tesira-web-test-' . getmypid();
mkdir($tmp);
putenv("DATA_DIR=$tmp");
require "$root/web/lib/bootstrap.php";

$layout = ['width' => 1920, 'height' => 1080, 'views' => [['id' => 1, 'name' => 'Main', 'objects' => [
    ['t' => 'fader', 'x' => 10, 'y' => 10, 'w' => 60, 'h' => 300, 'tag' => 'Stage_Lvl', 'attr' => 'level', 'ch' => 1]]]]];
$file = function ($content) use ($tmp) {
    file_put_contents("$tmp/upload", $content);
    return "$tmp/upload";
};
$put = function (array $l, $name) use ($file) {
    return CanvasStore::storeLayout($file(json_encode($l)), $name);
};

echo "Dateinamen\n";
foreach (['Übung ä.bcv' => 'Übung ä', '../../etc/passwd' => 'passwd', '..' => 'canvas', 'a.json.json' => 'a', 'x.bcv.layout.json' => 'x',
    'a"<b>.bcv' => 'a__b_'] as $in => $want) {
    $got = CanvasStore::cleanName($in);
    check("$in", $got === $want && CanvasStore::cleanName($got) === $got, $got);
}
$long = CanvasStore::cleanName(str_repeat('漢', 200));
check('langer Name passt ins Dateisystem', strlen($long . '.layout.new.json') < 240 && preg_match('//u', $long) === 1);

echo "Layouts\n";
$name = $put($layout, 'Halle.layout.json');
check('hochladen und lesen', CanvasStore::load($name)['views'][0]['objects'][0]['tag'] === 'Stage_Lvl' && CanvasStore::getActive() === 'Halle');
foreach (['kein JSON' => 'x', 'ohne Seiten' => ['views' => []] + $layout, 'Breite 0' => ['width' => 0] + $layout,
    'Text statt Zahl' => ['views' => [['id' => 1, 'name' => 'x', 'objects' => [['t' => 'fader', 'x' => 'a', 'y' => 0, 'w' => 1, 'h' => 1]]]]] + $layout] as $what => $bad) {
    check("abgelehnt: $what", throws(function () use ($bad, $file) {
        CanvasStore::storeLayout($file(is_string($bad) ? $bad : json_encode($bad)), 'schlecht.json');
    }));
}
$ed = ['editor' => 1] + $layout;
$a = CanvasStore::saveEditor('Neu', $ed, '');
check('Editor: veralteter Stand wird abgelehnt', throws(function () use ($ed) { CanvasStore::saveEditor('Neu', $ed, 'alt'); }));
check('Editor: aktueller Stand geht', CanvasStore::saveEditor('Neu', $ed, $a['rev'])['name'] === 'Neu');
check('Editor überschreibt keine Canvas-Datei', throws(function () use ($ed) { CanvasStore::saveEditor('Halle', $ed, ''); }));
$put(['width' => 1000] + $layout, 'Halle.json');
CanvasStore::restoreBackup('Halle');
check('Sicherung zurück', CanvasStore::load('Halle')['width'] === 1920);
check('keine Reste im Datenordner', !glob("$tmp/canvas/*.tmp"));

echo "Kaputte Dateien\n";
$bomb = "\xA1" . pack('V', 100000000) . gzcompress(str_repeat("\0", 100000000), 9);
foreach (['leer' => '', 'falsches Format' => 'PK', 'Zip-Bombe' => $bomb] as $what => $raw) {
    check("bcv: $what", throws(function () use ($raw) { (new CanvasParser())->parse($raw); }));
}
unset($bomb);
foreach (['leer' => '', 'abgeschnitten' => 'BSF' . str_repeat("\0", 300)] as $what => $raw) {
    check("tmf: $what", throws(function () use ($raw) { (new TesiraFile())->parse($raw); }));
}
foreach (array_slice($argv, 1) as $path) {
    $raw = file_get_contents($path);
    $isTmf = strncmp($raw, 'BSF', 3) === 0;
    $res = $isTmf ? (new TesiraFile())->parse($raw) : (new CanvasParser())->parse($raw);
    echo '  ', basename($path), ': ', $isTmf ? count($res['modules']) . ' Module' : count($res['views']) . ' Seiten', ', ', sha1(json_encode($res)), "\n";
}

echo "Seiten\n";
$port = freePort();
$errors = "$tmp/server.log";
startProc(['-d', 'display_errors=1', '-S', "127.0.0.1:$port", '-t', "$root/web/public"], ['DATA_DIR' => $tmp], $errors);
waitPort($port);
$request = function ($path, $post = null, array $headers = []) use ($port) {
    $ctx = stream_context_create(['http' => ['ignore_errors' => true, 'follow_location' => 0, 'method' => $post === null ? 'GET' : 'POST',
        'content' => $post, 'header' => array_merge(['Accept-Language: de'], $headers)]]);
    $body = file_get_contents("http://127.0.0.1:$port/$path", false, $ctx);
    $head = $http_response_header;
    return [(int)substr($head[0], 9, 3), $body, implode("\n", $head)];
};
$form = ['Content-Type: application/x-www-form-urlencoded'];
foreach (['index.php', 'canvas.php', 'editor.php', 'settings.php', 'test.php', 'api/canvas.php', 'api/editor.php?list=1', 'api/editor.php?layout=Neu',
    'canvas.php?download=Halle', 'index.php?theme[]=x&lang[]=y&optimize[]=1', 'canvas.php?ok[]=1', 'editor.php?name[]=1'] as $p) {
    list($status, $body) = $request($p);
    check($p, $status === 200 && !preg_match('/(Warning|Notice|Deprecated|Fatal error)<?/', $body) && !preg_match('/<script>|\son[a-z]+="/', $body), "Status $status");
}
foreach (['api/canvas.php?name=fehlt', 'api/editor.php?layout[]=x', 'theme.php?id=../settings', 'canvas.php?download=fehlt'] as $p) {
    check("404: $p", $request($p)[0] === 404);
}
$evil = array_merge($form, ['Origin: https://evil.example']);
check('fremde Seite darf nichts ändern', $request('settings.php', 'tesiraHost=6.6.6.6&tesiraPort=23&meterRate=100&theme=canvas', $evil)[0] === 403
    && $request('canvas.php', 'action=delete&name=Halle', $evil)[0] === 403 && CanvasStore::exists('Halle'));
$own = array_merge($form, ["Origin: http://127.0.0.1:$port"]);
check('Einstellungen speichern', $request('settings.php', 'tesiraHost=10.0.0.5&tesiraPort=23&meterRate=100&theme=canvas', $own)[0] === 303
    && Settings::load()['tesiraHost'] === '10.0.0.5');
check('Eingabefehler wird gezeigt', strpos($request('settings.php', 'tesiraHost=a b&tesiraPort[]=1&meterRate=5', $own)[1], 'field-err') !== false);
check('Löschen ohne Name löscht nichts', $request('canvas.php', 'action=delete', $own)[0] === 200 && CanvasStore::exists('Halle'));
$deleted = $request('canvas.php', 'action=delete&name=Halle', $own)[0] === 303;
clearstatcache();
check('Löschen', $deleted && !CanvasStore::exists('Halle') && CanvasStore::getActive() === 'Neu');
list($status, $body) = $request('api/editor.php', json_encode(['name' => 'Neu', 'base' => 'alt', 'layout' => $ed]), ['Content-Type: application/json']);
check('Konflikt im Editor: 409', $status === 409 && !empty(json_decode($body, true)['conflict']));
list($status, $body) = $request('api/editor.php', '{"name":["x"],"layout":1}', ['Content-Type: application/json']);
check('unbrauchbare Daten: 400', $status === 400 && isset(json_decode($body, true)['error']));
check('keine PHP-Meldungen', !preg_match('/PHP (Warning|Notice|Deprecated|Fatal)/', (string)file_get_contents($errors)), (string)strstr((string)file_get_contents($errors), 'PHP '));

exec('rm -rf ' . escapeshellarg($tmp));
echo $failed ? "\n$failed Fehler\n" : "\nAlles in Ordnung\n";
exit($failed ? 1 : 0);
