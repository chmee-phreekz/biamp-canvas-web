<?php
/** Brücke gegen den Simulator: php tests/bridge.php */
require __DIR__ . '/lib.php';

$root = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/tesira-web-test-' . getmypid();
mkdir("$tmp/canvas", 0777, true);

/** Startet Simulator und Brücke in einem frischen Datenordner. */
function setup($name, array $simEnv = [], array $settings = [], array $objects = [])
{
    global $root, $tmp;
    $dir = "$tmp/$name";
    mkdir("$dir/canvas", 0777, true);
    $e = (object)['dir' => $dir, 'simPort' => freePort(), 'port' => freePort(), 'simEnv' => $simEnv + ['SIM_LOG' => '1']];
    if ($objects) {
        file_put_contents("$dir/canvas/active.txt", 'x');
        file_put_contents("$dir/canvas/x.layout.json", json_encode(['views' => [['objects' => $objects]]]));
    }
    saveSettings($e, $settings);
    startSim($e);
    $e->bridge = startProc(["$root/bridge/server.php"], ['DATA_DIR' => $dir, 'BRIDGE_LISTEN' => "127.0.0.1:$e->port"], "$dir/bridge.log");
    waitPort($e->port);
    return $e;
}

function saveSettings($e, array $settings)
{
    file_put_contents("$e->dir/settings.tmp", json_encode($settings + ['tesiraHost' => '127.0.0.1', 'tesiraPort' => $e->simPort]));
    rename("$e->dir/settings.tmp", "$e->dir/settings.json");
}

function startSim($e)
{
    global $root;
    $e->sim = startProc(["$root/tools/tesira-sim.php", "127.0.0.1:$e->simPort"], $e->simEnv, "$e->dir/sim.log");
    waitPort($e->simPort);
}

function simLog($e)
{
    return (string)file_get_contents("$e->dir/sim.log");
}

function teardown($e)
{
    stopProc($e->bridge);
    stopProc($e->sim);
}

echo "Herkunft und kaputte Nachrichten\n";
$e = setup('basis', [], ['allowRaw' => false]);
$evil = new TestBrowser($e->port, 'https://evil.example');
check('fremde Webseite wird abgewiesen', $evil->status === 403, "Status $evil->status");
$b = new TestBrowser($e->port, 'http://nas:8080');
check('eigene Webseite darf', $b->status === 101 && $b->connected());
foreach (['{"type":"subscribe","tag":"A","attr":["x"],"index":{"a":1}}', '{"type":["x"]}', '[]', 'x', '{"type":"set","tag":"A","attr":"level","value":[1]}',
    '{"type":"subscribe","tag":{},"attr":"level","poll":{"a":1},"rate":[]}'] as $bad) {
    $b->sendRaw($bad);
}
$b->send(['type' => 'ping']);
check('kaputte Nachrichten stören nicht', $b->wait(function ($m) { return $m['type'] === 'pong'; }) !== null);
$c = new TestBrowser($e->port);
$c->sendRaw('{"type":"ping"}', false);
usleep(300000);
check('unmaskierte Daten: getrennt', $c->closed());

echo "Bedienen\n";
$b->send(['type' => 'subscribe', 'tag' => 'Stage Lvl', 'attr' => 'level', 'index' => '1']);
check('Abo liefert Wert', ($b->value('Stage Lvl|level|1')['value'] ?? null) == -20);
check('Setzen klappt', $b->ask(['type' => 'set', 'tag' => 'Stage Lvl', 'attr' => 'level', 'index' => '1', 'value' => 12])['ok'] ?? false);
check('neuer Wert kommt an', ($b->value('Stage Lvl|level|1')['value'] ?? null) == 12);
$b->value('Stage Lvl|level|1', 1.5);
$b->ask(['type' => 'set', 'tag' => 'Stage Lvl', 'attr' => 'level', 'index' => '1', 'value' => 50]);
check('begrenzter Wert wird nachgereicht', ($b->value('Stage Lvl|level|1')['value'] ?? null) == 12);
check('Fehler wird gemeldet', ($b->ask(['type' => 'set', 'tag' => 'ReadOnly', 'attr' => 'mute', 'index' => '1', 'value' => true])['ok'] ?? null) === false);
check('Preset geht ohne Konsole', $b->ask(['type' => 'preset', 'preset' => 1001])['ok'] ?? false);
check('Preset nach Name', ($b->ask(['type' => 'preset', 'name' => 'Abend "A"'])['ok'] ?? false)
    && strpos(simLog($e), 'DEVICE recallPresetByName "Abend \\"A\\""') !== false);
check('Konsole bleibt gesperrt', ($b->ask(['type' => 'raw', 'cmd' => 'X get level 1'])['ok'] ?? null) === false);
$b->send(['type' => 'subscribe', 'tag' => 'EQ', 'attr' => 'bypass', 'index' => '']);
check('nicht abonnierbar: wird abgefragt', ($b->value('EQ|bypass|')['value'] ?? null) === false);

echo "Tesira getrennt\n";
stopProc($e->sim);
check('Trennung wird gemeldet', $b->wait(function ($m) { return $m['type'] === 'status' && !$m['connected']; }) !== null);
$res = $b->ask(['type' => 'set', 'tag' => 'Stage Lvl', 'attr' => 'mute', 'index' => '1', 'value' => true], 1);
check('Befehl schlägt sofort fehl', ($res['ok'] ?? null) === false);
startSim($e);
check('verbindet sich wieder', $b->connected(15));
usleep(500000);
check('Befehl wird nicht nachgeholt', strpos(simLog($e), ' set mute') === false);
check('Abos sind wieder da', strpos(simLog($e), '"Stage Lvl" subscribe level 1') !== false);
file_put_contents("$e->dir/sim.log", '');
saveSettings($e, ['meterRate' => 250]);
check('neue Meter-Rate wirkt sofort', $b->connected(10) && $b->value('Stage Lvl|level|1', 2) === null
    && preg_match('/subscribe level 1 S\d+ 250/', simLog($e)) === 1);
teardown($e);

echo "Viele Befehle\n";
$e = setup('last', ['SIM_DELAY_MS' => '20']);
$b = new TestBrowser($e->port);
$b->connected();
for ($i = 1; $i <= 100; $i++) {
    $b->send(['type' => 'subscribe', 'tag' => 'M', 'attr' => 'level', 'index' => (string)$i]);
}
for ($i = 1; $i <= 50; $i++) {
    $b->send(['type' => 'set', 'tag' => 'F', 'attr' => 'level', 'index' => '1', 'value' => -$i]);
}
$t = microtime(true);
$b->ask(['type' => 'set', 'tag' => 'F', 'attr' => 'mute', 'index' => '1', 'value' => true], 5);
$t = microtime(true) - $t;
check('Bedienung geht vor Abos', $t < 0.6, sprintf('%.2f s', $t));
check('nur letzter Faderwert zählt', substr_count(simLog($e), 'F set level') <= 5
    && strpos(simLog($e), 'F set level 1 -50') !== false, substr_count(simLog($e), 'F set level') . ' Befehle');
teardown($e);

echo "Sicherheitsmodus\n";
$warm = [];
for ($i = 1; $i <= 10; $i++) {
    $warm[] = ['t' => 'fader', 'tag' => "W$i", 'attr' => 'level', 'ch' => 1];
}
$e = setup('hang', ['SIM_HANG' => 'W5 subscribe'], [], $warm);
$b = new TestBrowser($e->port);
$b->connected();
check('hängender Befehl: getrennt', $b->wait(function ($m) { return $m['type'] === 'status' && !$m['connected']; }, 9) !== null);
check('danach wieder verbunden', $b->connected(10));
$log = (string)file_get_contents("$e->dir/bridge.log");
check('Sicherheitsmodus an', strpos($log, 'Sicherheitsmodus: Tesira kommt nicht mit') !== false);
$b->send(['type' => 'subscribe', 'tag' => 'W5', 'attr' => 'level', 'index' => '1']);
check('Befehl wird danach gemieden', $b->wait(function ($m) {
    return $m['type'] === 'error' && strpos($m['message'], 'Keine Antwort') === 0;
}, 9) !== null && $b->connected(10));
file_put_contents("$e->dir/sim.log", '');
usleep(1500000);
check('Verbindung bleibt stehen', strpos(simLog($e), 'W5') === false);
teardown($e);

exec('rm -rf ' . escapeshellarg($tmp));
echo $failed ? "\n$failed Fehler\n" : "\nAlles in Ordnung\n";
exit($failed ? 1 : 0);
