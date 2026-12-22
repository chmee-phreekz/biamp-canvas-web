<?php
/**
 * Tesira-Brücke: verbindet Browser (WebSocket) mit dem Tesira (TTP/Telnet).
 *
 * Einstellungen kommen aus data/settings.json (im Browser über settings.php
 * änderbar, werden alle 2 s neu eingelesen). Umgebungsvariablen dienen nur
 * als Startwerte: TESIRA_HOST, TESIRA_PORT, METER_RATE, ALLOW_RAW.
 *   BRIDGE_LISTEN Adresse:Port für WebSocket, Standard 127.0.0.1:8081
 *
 * Nachrichten Browser -> Brücke (JSON):
 *   {"type":"subscribe","tag":"Stage_Lvl","attr":"level","index":"1","rate":100}
 *     mit "poll":5 statt eines Abos alle 5 s abfragen (Attribute, die der Tesira nicht abonnieren lässt)
 *   {"type":"unsubscribe","tag":"...","attr":"...","index":"..."}
 *   {"type":"set","tag":"...","attr":"level","index":"1","value":-10}
 *   {"type":"get","tag":"...","attr":"maxLevel","index":"1","id":7}
 *   {"type":"preset","preset":1001,"id":8}      Preset aufrufen, auch per "name":"Abend"
 *   {"type":"raw","cmd":"Stage_Lvl get level 1","id":9}   nur, wenn die Konsole erlaubt ist
 *   {"type":"ping"}   Antwort {"type":"pong"}; daran erkennt der Browser eine tote Verbindung
 *
 * Nachrichten Brücke -> Browser:
 *   {"type":"status","connected":true,"host":"..."}
 *   {"type":"value","key":"Stage_Lvl|level|1","value":-10}
 *   {"type":"result","id":7,"ok":true,"value":12,"line":"+OK ..."}
 *   {"type":"error","message":"..."}
 */

require __DIR__ . '/src/RequestGuard.php';
require __DIR__ . '/src/TesiraClient.php';
require __DIR__ . '/src/WebSocketServer.php';
require __DIR__ . '/src/Settings.php';
require __DIR__ . '/src/Version.php';

error_reporting(E_ALL);
set_time_limit(0);
ini_set('display_errors', '0');
// Warnungen und unerwartete Fehler laufen durch die begrenzte Protokollausgabe
set_error_handler(function ($no, $text, $file, $line) {
    if (error_reporting() & $no) {
        logmsg("PHP: $text (" . basename($file) . ":$line)");
    }
    return true;
});

/**
 * Protokollzeile ausgeben. Höchstens LOG_MAX Zeilen pro Minute, der Rest wird nur gezählt:
 * Der Container Manager der Synology kommt mit Protokollfluten schlecht zurecht.
 */
const LOG_MAX = 60;
function logmsg($msg)
{
    static $minute = 0, $count = 0, $dropped = 0;
    $now = time();
    $m = intdiv($now, 60);
    if ($m !== $minute) {
        if ($dropped > 0) {
            fwrite(STDOUT, '[' . date('Y-m-d H:i:s') . "] … $dropped weitere Zeilen in der letzten Minute ausgelassen\n");
        }
        $minute = $m;
        $count = 0;
        $dropped = 0;
    }
    if (++$count > LOG_MAX) {
        $dropped++;
        return;
    }
    fwrite(STDOUT, '[' . date('Y-m-d H:i:s', $now) . '] ' . $msg . "\n");
}

$listen = getenv('BRIDGE_LISTEN') ?: '127.0.0.1:8081';
$settings = Settings::load();
$settingsStamp = Settings::stamp();
$meterRate = $settings['meterRate'];
$allowRaw = $settings['allowRaw'];

$tesira = new TesiraClient($settings['tesiraHost'], $settings['tesiraPort']);
$ws = new WebSocketServer($listen);
logmsg("Tesira Web " . Version::label() . ", WebSocket lauscht auf $listen, Tesira: "
    . ($tesira->isConfigured() ? $tesira->getHost() : 'noch nicht eingestellt (settings.php)'));

/** Nachricht für den Browser; fremde Zeichensätze aus dem Tesira dürfen sie nicht verhindern. */
function encode(array $msg)
{
    return (string)json_encode($msg, JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
}

function statusMessage($tesira)
{
    return encode([
        'type' => 'status',
        'connected' => $tesira->isReady(),
        'configured' => $tesira->isConfigured(),
        'host' => $tesira->getHost(),
    ]);
}

/**
 * Abos in zwei Ebenen:
 *  $subs  (Browser-Seite) key "tag|attr|index" => [tag, attr, index, clients => [id => true], value, up]
 *  $ups   (Tesira-Seite)  upKey => [tag, attr, index, token, rate, active, group, downs => [key => pos], idleSince]
 * Mehrkanalige Blöcke werden gebündelt: "level 3" und "level 5" eines Blocks laufen über
 * ein einziges Abo "levels" (bzw. "mutes"), dessen Liste auf die Kanäle verteilt wird.
 * Kennt ein Block das Sammel-Attribut nicht (-ERR), wird auf Einzel-Abos umgestellt.
 * Abos ohne Browser bleiben LINGER Sekunden bestehen (schneller Seitenwechsel, v. a. Meter); die
 * Werte der aktiven Oberfläche hält der Vorab-Client WARM dauerhaft aktuell.
 */
$subs = [];
$ups = [];
$tokens = [];     // token => upKey
$tokenSeq = 1;
$noGroup = [];    // "tag|attr" => true, wenn das Sammel-Attribut nicht geht
$groupOk = [];    // "tag|attr" => true: Bedienelement (kein Meter) der aktiven Oberfläche, darf gebündelt werden
const WARM = 0;   // Pseudo-Client für das Vorab-Abonnieren
const LINGER = 20;   // s; Werte der aktiven Oberfläche hält WARM ohnehin dauerhaft
const GROUP_ATTRS = ['level' => 'levels', 'mute' => 'mutes'];
/**
 * Sicherheitsmodus: Kommt der Tesira mit den Vorab-Abos nicht mit (keine Antwort oder er trennt
 * kurz nach dem Verbinden), verzichtet die Brücke darauf. Bleibt danach ein Befehl ohne Antwort,
 * wird genau dieser Befehl nicht mehr gesendet ($badCmds), statt die Verbindung immer neu aufzubauen.
 * Beides gilt, bis der Tesira neu startet, das Netz wegbricht oder ein anderes Ziel eingestellt wird.
 */
$safe = false;
$badCmds = [];    // Befehl ohne Token und Rate => true

function makeKey($tag, $attr, $index)
{
    return $tag . '|' . $attr . '|' . $index;
}

/** Abstand der Abfragen in Sekunden; "poll": true = 5 */
function pollInterval($v)
{
    return $v === true ? 5 : max(2, min(300, (int)$v));
}

/** Text in Anführungszeichen, wie ihn das TTP erwartet */
function ttpString($s)
{
    return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $s) . '"';
}

/** Instance Tags mit Leerzeichen müssen in Anführungszeichen. */
function ttpTag($tag)
{
    return preg_match('/[\s"]/', $tag) ? ttpString($tag) : $tag;
}

function ttpValue($v)
{
    if (is_bool($v)) {
        return $v ? 'true' : 'false';
    }
    $s = (string)$v;
    return $s === 'true' || $s === 'false' || is_numeric($s) ? $s : ttpString($s);
}

/** "Block Aktion Attribut [Index]", die gemeinsame Form von get, set, subscribe, unsubscribe */
function ttpCmd($tag, $action, $attr, $index)
{
    return ttpTag($tag) . " $action $attr" . ($index !== '' ? ' ' . $index : '');
}

/** Feld einer Browser-Nachricht als einzeiliger Text; Listen und Objekte zählen als leer. */
function textField(array $msg, $name)
{
    $v = isset($msg[$name]) && is_scalar($msg[$name]) ? (string)$msg[$name] : '';
    return trim(preg_replace('/[\x00-\x1f\x7f]/', '', $v));
}

function cleanAttr($s)
{
    return preg_replace('/[^A-Za-z0-9_]/', '', $s);
}

/** Index: Zahlen, durch ein Leerzeichen getrennt ("3" oder "2 5") */
function cleanIndex($s)
{
    return trim(preg_replace('/\s+/', ' ', preg_replace('/[^0-9 ]/', '', $s)));
}

/** Welche Tesira-Abfrage bedient einen Browser-Schlüssel? [upKey, tag, attr, index, group, pos] */
function routeFor($tag, $attr, $index, $noGroup, $groupOk)
{
    // Gebündelt werden nur Fader/Mutes der aktiven Oberfläche. Meter bleiben einzeln:
    // Am echten Tesira (5.7) lehnen Audio-Meter "levels" ab oder antworten gar nicht.
    if (isset(GROUP_ATTRS[$attr]) && ctype_digit($index) && (int)$index > 0
        && isset($groupOk[$tag . '|' . $attr]) && !isset($noGroup[$tag . '|' . $attr])) {
        $g = GROUP_ATTRS[$attr];
        return [makeKey($tag, $g, ''), $tag, $g, '', true, (int)$index - 1];
    }
    return [makeKey($tag, $attr, $index), $tag, $attr, $index, false, null];
}

/** Browser, die an einem dieser Schlüssel hängen (ohne den Pseudo-Client WARM) */
$browsersOf = function (array $keys) use (&$subs) {
    $clients = [];
    foreach ($keys as $k) {
        $clients += isset($subs[$k]) ? $subs[$k]['clients'] : [];
    }
    unset($clients[WARM]);
    return array_keys($clients);
};

/** Fehler eines Tesira-Abos an die betroffenen Browser melden */
$reportError = function ($upKey, $text) use (&$ups, $browsersOf, $ws) {
    $msg = encode(['type' => 'error', 'key' => $upKey, 'message' => $text]);
    foreach ($browsersOf(array_keys($ups[$upKey]['downs'])) as $cid) {
        $ws->send($cid, $msg);
    }
};

/** Wert an alle Browser eines Schlüssels schicken. */
$deliver = function ($key, $value, $force = false) use (&$subs, $browsersOf, $ws) {
    if (!isset($subs[$key])) {
        return;
    }
    if (!$force && $subs[$key]['value'] === $value) {
        return;
    }
    $subs[$key]['value'] = $value;
    $msg = encode(['type' => 'value', 'key' => $key, 'value' => $value]);
    foreach ($browsersOf([$key]) as $cid) {
        $ws->send($cid, $msg);
    }
};

/** Wert eines Tesira-Abos auf die Browser-Schlüssel verteilen. */
$fanOut = function ($upKey, $value) use (&$ups, $deliver) {
    if (!isset($ups[$upKey])) {
        return;
    }
    $u = $ups[$upKey];
    foreach ($u['downs'] as $key => $pos) {
        if ($u['group']) {
            if (is_array($value) && array_key_exists($pos, $value)) {
                $deliver($key, $value[$pos]);
            }
        } else {
            $deliver($key, $value);
        }
    }
};

/** Abo-Befehl ohne Token und Rate; die sind bei jedem neuen Abo anders */
function bareCmd($cmd)
{
    return preg_replace('/ S\d+ \d+$/', '', $cmd);
}

/** Tesira-Abo aus der Verwaltung nehmen, samt Schlüsseln ohne Browser */
$dropUp = function ($upKey) use (&$subs, &$ups, &$tokens) {
    foreach (array_keys($ups[$upKey]['downs']) as $k) {
        if (isset($subs[$k]) && empty($subs[$k]['clients'])) {
            unset($subs[$k]);
        }
    }
    unset($tokens[$ups[$upKey]['token']], $ups[$upKey]);
};

$attach = null;

function getCmd($u)
{
    return ttpCmd($u['tag'], 'get', $u['attr'], $u['index']);
}

function subscribeCmd($u)
{
    return ttpCmd($u['tag'], 'subscribe', $u['attr'], $u['index']) . ' ' . $u['token'] . ' ' . $u['rate'];
}

$startSubscription = function ($upKey) use (&$ups, &$subs, &$tokens, &$noGroup, &$badCmds, $tesira, $browsersOf, $reportError, &$attach) {
    if (!isset($ups[$upKey])) {
        return;
    }
    if ($ups[$upKey]['fallback']) {   // neue Verbindung: das Abo noch einmal versuchen
        $ups[$upKey]['fallback'] = false;
        $ups[$upKey]['poll'] = 0;
    }
    $u = $ups[$upKey];
    if ($u['poll']) {
        $ups[$upKey]['nextPoll'] = 0;   // erledigt $pollDue
        $ups[$upKey]['pending'] = false;
        return;
    }
    $cmd = subscribeCmd($u);
    if (isset($badCmds[bareCmd($cmd)])) {
        return;   // hat den Tesira schon einmal hängen lassen
    }
    $ups[$upKey]['active'] = true;
    // Nur für den Vorab-Client? Dann mit niedriger Priorität, Browser-Anfragen gehen vor.
    $low = !$browsersOf(array_keys($u['downs']));
    $tesira->send($cmd, function ($ok, $value, $line) use ($upKey, &$ups, &$subs, &$tokens, &$noGroup, $reportError, &$attach) {
        if (!isset($ups[$upKey])) {
            return;
        }
        if ($ok) {
            return;
        }
        $u = $ups[$upKey];
        $ups[$upKey]['active'] = false;
        if (strncmp((string)$line, '-', 1) !== 0) {
            return;   // keine Antwort des Tesira, sondern Verbindungsabbruch: beim Wiederverbinden neu
        }
        if ($u['group']) {
            // Sammel-Attribut unbekannt: Kanäle einzeln abonnieren
            $single = array_search($u['attr'], GROUP_ATTRS, true);
            $noGroup[$u['tag'] . '|' . $single] = true;
            logmsg("Kein Sammel-Abo für {$u['tag']} {$u['attr']}, einzeln");
            $downs = array_keys($u['downs']);
            unset($tokens[$u['token']], $ups[$upKey]);
            foreach ($downs as $key) {
                if (isset($subs[$key])) {
                    $subs[$key]['up'] = null;
                    $attach($key);
                }
            }
            return;
        }
        $reportError($upKey, "Subscribe fehlgeschlagen: $upKey: $line");
        // Vielleicht lässt sich das Attribut nur nicht abonnieren: regelmäßig abfragen.
        // Gibt es den Block nicht, endet das nach der ersten Abfrage.
        $ups[$upKey]['fallback'] = true;
        $ups[$upKey]['poll'] = 5;
        $ups[$upKey]['nextPoll'] = 0;
    }, $low);
};

/**
 * Attribute ohne Subscription (Bypass, Threshold, Filterfrequenz …) reihum abfragen, immer mit
 * niedriger Priorität. Ohne offenen Browser (nur Vorab-Client) wird nur einmal abgefragt.
 */
$pollDue = function () use (&$ups, &$badCmds, $tesira, $browsersOf, $reportError, $fanOut) {
    if (!$tesira->isReady()) {
        return;
    }
    static $last = 0;
    $now = microtime(true);
    if ($now - $last < 0.1) {
        return;
    }
    $last = $now;
    foreach ($ups as $upKey => $u) {
        if (!$u['poll'] || $u['pending'] || $u['idleSince'] !== null || $now < $u['nextPoll']) {
            continue;
        }
        $cmd = getCmd($u);
        if (isset($badCmds[bareCmd($cmd)])) {
            continue;
        }
        if ($u['nextPoll'] > 0 && !$browsersOf(array_keys($u['downs']))) {
            continue;
        }
        $ups[$upKey]['pending'] = true;
        $ups[$upKey]['nextPoll'] = $now + $u['poll'];
        $tesira->send($cmd, function ($ok, $value, $line) use ($upKey, $u, &$ups, $reportError, $fanOut) {
            if (!isset($ups[$upKey]) || $ups[$upKey]['token'] !== $u['token']) {
                return;
            }
            $ups[$upKey]['pending'] = false;
            if ($ups[$upKey]['skip']) {
                // Während der Abfrage wurde der Wert geändert: Antwort kann veraltet sein
                $ups[$upKey]['skip'] = false;
                $ups[$upKey]['nextPoll'] = 0.001;
                return;
            }
            if ($ok) {
                $fanOut($upKey, $value);
            } elseif (strncmp((string)$line, '-', 1) === 0) {
                // Attribut gibt es bei diesem Block nicht: bis zur nächsten Verbindung nicht mehr fragen
                $ups[$upKey]['nextPoll'] = INF;
                $reportError($upKey, "Abfrage fehlgeschlagen: $upKey: $line");
            }
        }, true);
    }
};

/** Wert zurücksetzen auf "unbekannt" (anderes Gerät) */
$forgetValues = function () use (&$subs, $deliver) {
    foreach (array_keys($subs) as $key) {
        $deliver($key, null);
    }
};

/** Browser-Schlüssel an ein (neues oder vorhandenes) Tesira-Abo hängen. */
$attach = function ($key) use (&$subs, &$ups, &$tokens, &$tokenSeq, &$noGroup, &$groupOk, &$meterRate, $tesira, &$startSubscription) {
    $s = $subs[$key];
    list($upKey, $tag, $attr, $index, $group, $pos) = $s['poll']
        ? [$key, $s['tag'], $s['attr'], $s['index'], false, null]
        : routeFor($s['tag'], $s['attr'], $s['index'], $noGroup, $groupOk);
    if (!isset($ups[$upKey])) {
        $token = 'S' . ($tokenSeq++);
        $ups[$upKey] = [
            'tag' => $tag, 'attr' => $attr, 'index' => $index, 'token' => $token,
            'rate' => $s['rate'], 'active' => false, 'group' => $group, 'downs' => [], 'idleSince' => null,
            'poll' => $s['poll'], 'nextPoll' => 0, 'pending' => false, 'skip' => false, 'fallback' => false,
        ];
        $tokens[$token] = $upKey;
        $ups[$upKey]['downs'][$key] = $pos;
        if ($tesira->isReady()) {
            $startSubscription($upKey);
        }
    } else {
        $ups[$upKey]['downs'][$key] = $pos;
        $ups[$upKey]['idleSince'] = null;
        $ups[$upKey]['rate'] = min($ups[$upKey]['rate'], $s['rate']);
    }
    $subs[$key]['up'] = $upKey;
};

/** Browser (oder WARM) abonniert einen Schlüssel. */
$addClient = function ($id, $tag, $attr, $index, $rate, $poll = 0) use (&$subs, &$ups, $ws, $tesira, $attach) {
    $key = makeKey($tag, $attr, $index);
    if (!isset($subs[$key])) {
        $subs[$key] = ['tag' => $tag, 'attr' => $attr, 'index' => $index, 'rate' => $rate, 'poll' => $poll,
            'clients' => [], 'value' => null, 'up' => null];
    }
    $subs[$key]['clients'][$id] = true;
    if ($subs[$key]['up'] === null || !isset($ups[$subs[$key]['up']])) {
        $attach($key);
    } else {
        $ups[$subs[$key]['up']]['idleSince'] = null;
        if ($ups[$subs[$key]['up']]['poll']) {
            if ($ups[$subs[$key]['up']]['nextPoll'] !== INF) {
                $ups[$subs[$key]['up']]['nextPoll'] = 0;   // neuer Browser: bald frisch abfragen
            }
            if ($id !== WARM) {
                $tesira->promote(getCmd($ups[$subs[$key]['up']]));
            }
        } elseif ($id !== WARM) {
            // wartet das Abo noch als Vorab-Abo, kommt es jetzt nach vorn
            $tesira->promote(subscribeCmd($ups[$subs[$key]['up']]));
        }
    }
    if ($id !== WARM && $subs[$key]['value'] !== null) {
        $ws->send($id, encode(['type' => 'value', 'key' => $key, 'value' => $subs[$key]['value']]));
    }
    return $key;
};

/** Browser meldet ab. Das Tesira-Abo bleibt noch eine Weile bestehen (siehe cleanupIdle). */
$removeClientFromSub = function ($id, $key) use (&$subs, &$ups) {
    if (!isset($subs[$key]['clients'][$id])) {
        return;
    }
    unset($subs[$key]['clients'][$id]);
    $upKey = $subs[$key]['up'];
    if ($upKey === null || !isset($ups[$upKey])) {
        if (!$subs[$key]['clients']) {
            unset($subs[$key]);
        }
        return;
    }
    foreach (array_keys($ups[$upKey]['downs']) as $k) {
        if (!empty($subs[$k]['clients'])) {
            return;
        }
    }
    $ups[$upKey]['idleSince'] = microtime(true);
};

/** Tesira-Abos ohne Abnehmer nach LINGER Sekunden abmelden. */
$cleanupIdle = function () use (&$ups, $dropUp, $tesira) {
    $now = microtime(true);
    foreach ($ups as $upKey => $u) {
        if ($u['idleSince'] === null || $now - $u['idleSince'] < LINGER) {
            continue;
        }
        if ($u['active'] && !$u['poll'] && $tesira->isReady()) {
            $tesira->send(ttpCmd($u['tag'], 'unsubscribe', $u['attr'], $u['index']) . ' ' . $u['token']);
        }
        $dropUp($upKey);
    }
};

$tesira->onLog = function ($m) {
    logmsg('[tesira] ' . $m);
};

$tesira->onStatus = function ($connected) use ($ws, $tesira, &$ups, $dropUp, &$startSubscription) {
    $ws->broadcast(statusMessage($tesira));
    if ($connected) {
        // nach (Wieder-)Verbindung die gebrauchten Subscriptions neu anmelden;
        // nicht mehr gebrauchte (Nachlauf) fallen weg
        foreach (array_keys($ups) as $upKey) {
            if ($ups[$upKey]['idleSince'] !== null) {
                $dropUp($upKey);
                continue;
            }
            $startSubscription($upKey);
        }
    } else {
        foreach (array_keys($ups) as $upKey) {
            $ups[$upKey]['active'] = false;
        }
    }
};

/** Urteile über den Tesira verwerfen: Es ist ein anderer, oder er hat neu gestartet. */
$freshStart = function () use (&$safe, &$badCmds, &$noGroup, &$warmSig) {
    if ($safe || $badCmds) {
        logmsg('Sicherheitsmodus aufgehoben');
        $warmSig = null;   // Vorab-Abos wieder anmelden
    }
    $safe = false;
    $badCmds = $noGroup = [];
};

$tesira->onTrouble = function ($reason, $cmd) use (&$safe, &$badCmds, &$ups, $reportError, &$warmSet, &$warmSig, $removeClientFromSub, $freshStart) {
    if ($reason === 'lost') {
        $freshStart();
        return;
    }
    if (!$safe) {
        $safe = true;
        foreach (array_keys($warmSet) as $key) {
            $removeClientFromSub(WARM, $key);
        }
        $warmSet = [];
        $warmSig = 'aus';
        logmsg('Sicherheitsmodus: Tesira kommt nicht mit. Ab jetzt keine Vorab-Abos.');
        return;
    }
    if ($cmd !== null && preg_match('/ (subscribe|get) /', $cmd)) {
        $cmd = bareCmd($cmd);
        $badCmds[$cmd] = true;
        logmsg('Befehl wird nicht mehr gesendet (keine Antwort vom Tesira): ' . $cmd);
        foreach ($ups as $upKey => $u) {
            if (($u['poll'] ? getCmd($u) : bareCmd(subscribeCmd($u))) === $cmd) {
                $reportError($upKey, "Keine Antwort vom Tesira: $cmd");
            }
        }
    }
};

$tesira->onPublish = function ($token, $value) use (&$tokens, $fanOut) {
    if (isset($tokens[$token])) {
        $fanOut($tokens[$token], $value);
    }
};

$ws->onOpen = function ($id) use ($ws, $tesira) {
    logmsg("Browser #$id verbunden (" . $ws->count() . ' aktiv)');
    $ws->send($id, statusMessage($tesira));
};

$ws->onClose = function ($id) use (&$subs, $removeClientFromSub, $ws) {
    foreach (array_keys($subs) as $key) {
        $removeClientFromSub($id, $key);
    }
    logmsg("Browser #$id getrennt (" . $ws->count() . ' aktiv)');
};

/**
 * Vorab-Abos: alle bedienbaren Werte der aktiven Oberfläche (ohne Meter) werden
 * gleich nach dem Start abonniert, damit jede Seite sofort mit Werten erscheint.
 * Liest data/canvas/active.txt und <name>.layout.json; null, wenn sich nichts geändert hat.
 */
function warmKeys($knownSig)
{
    clearstatcache();
    $dir = Settings::dataDir() . '/canvas';
    $name = is_file("$dir/active.txt") ? trim((string)file_get_contents("$dir/active.txt")) : '';
    $file = "$dir/$name.layout.json";
    if ($name === '' || !is_file($file)) {
        return $knownSig === '' ? null : [[], '', []];
    }
    $sig = $file . '@' . filemtime($file) . '/' . fileinode($file);   // Speichern legt die Datei neu an
    if ($sig === $knownSig) {
        return null;
    }
    $data = json_decode((string)file_get_contents($file), true);
    $out = [];
    $groupOk = [];
    $meters = [];
    foreach (isset($data['views']) ? $data['views'] : [] as $v) {
        foreach (isset($v['objects']) ? $v['objects'] : [] as $o) {
            $t = isset($o['t']) ? $o['t'] : '';
            $tag = textField($o, 'tag');
            $attr = cleanAttr(textField($o, 'attr'));
            if ($t === 'meter' && $tag !== '') {
                $meters[$tag] = true;
            }
            if ($tag === '' || $attr === '' || $t === 'meter' || $t === 'lamp') {
                continue;
            }
            $poll = !empty($o['poll']) ? pollInterval($o['poll']) : 0;
            if (!$poll && isset(GROUP_ATTRS[$attr]) && $t !== 'matrix' && $t !== 'grid') {
                $groupOk[$tag . '|' . $attr] = true;
            }
            if ($t === 'matrix' && isset($o['mx']['rows'], $o['mx']['cols'])) {
                $R = count($o['mx']['rows']);
                $C = count($o['mx']['cols']);
                for ($c = 1; $c <= $C; $c++) {
                    if ($o['mx']['mode'] === 'router') {
                        $out[makeKey($tag, $attr, (string)$c)] = [$tag, $attr, (string)$c, $poll];
                        continue;
                    }
                    for ($r = 1; $r <= $R; $r++) {
                        if ($o['mx']['mode'] === 'auto') {
                            $out[makeKey($tag, $attr, (string)$r)] = [$tag, $attr, (string)$r, $poll];
                            continue;
                        }
                        $out[makeKey($tag, $attr, "$r $c")] = [$tag, $attr, "$r $c", $poll];
                    }
                }
                continue;
            }
            $idx = $t === 'grid' ? '' : cleanIndex(textField($o, 'ch'));
            $out[makeKey($tag, $attr, $idx)] = [$tag, $attr, $idx, $poll];
        }
    }
    foreach (array_keys($groupOk) as $k) {
        if (isset($meters[explode('|', $k)[0]])) {
            unset($groupOk[$k]);
        }
    }
    return [$out, $sig, $groupOk];
}

$warmSig = null;
$warmSet = [];
$refreshWarm = function () use (&$warmSig, &$warmSet, &$safe, &$groupOk, $addClient, $removeClientFromSub, &$meterRate) {
    $new = warmKeys($warmSig);
    if ($new === null) {
        return;
    }
    list($keys, $warmSig, $groups) = $new;
    $groupOk = $groups;
    if ($safe) {
        return;
    }
    foreach (array_keys($warmSet) as $key) {
        if (!isset($keys[$key])) {
            $removeClientFromSub(WARM, $key);
        }
    }
    foreach ($keys as $key => $k) {
        if (!isset($warmSet[$key])) {
            $addClient(WARM, $k[0], $k[1], $k[2], $meterRate, $k[3]);
        }
    }
    $warmSet = $keys;
    logmsg('Vorab-Abos: ' . count($keys) . ' Werte der aktiven Oberfläche');
};

/** Schlüssel => Zeitpunkt: nach dem Setzen den tatsächlichen Wert noch einmal melden */
$confirm = [];

$handleMessage = function ($id, array $msg) use (
    $ws, $tesira, &$meterRate, &$allowRaw, &$ups, &$subs, &$confirm, $addClient, $removeClientFromSub
) {
    $type = textField($msg, 'type');
    $tag = textField($msg, 'tag');
    $attr = cleanAttr(textField($msg, 'attr'));
    $index = cleanIndex(textField($msg, 'index'));
    $reqId = isset($msg['id']) && is_scalar($msg['id']) ? $msg['id'] : null;

    $reply = function ($ok, $value, $line) use ($ws, $id, $reqId) {
        if ($reqId !== null) {
            $ws->send($id, encode(['type' => 'result', 'id' => $reqId, 'ok' => $ok, 'value' => $value, 'line' => $line]));
        } elseif (!$ok) {
            $ws->send($id, encode(['type' => 'error', 'message' => $line]));
        }
    };
    if (in_array($type, ['subscribe', 'unsubscribe', 'set', 'get'], true) && ($tag === '' || $attr === '')) {
        $reply(false, null, 'Instance Tag oder Attribut fehlt');
        return;
    }

    switch ($type) {
        case 'ping':
            $ws->send($id, '{"type":"pong"}');
            break;

        case 'subscribe':
            $rate = isset($msg['rate']) ? max(20, (int)textField($msg, 'rate')) : $meterRate;
            $addClient($id, $tag, $attr, $index, $rate, !empty($msg['poll']) ? pollInterval($msg['poll']) : 0);
            break;

        case 'unsubscribe':
            $removeClientFromSub($id, makeKey($tag, $attr, $index));
            break;

        case 'set':
            if (!isset($msg['value']) || !is_scalar($msg['value'])) {
                $reply(false, null, 'Wert fehlt');
                return;
            }
            $cmd = ttpCmd($tag, 'set', $attr, $index) . ' ' . ttpValue($msg['value']);
            if ($attr === 'delay') {
                // "delay" ist nur lesbar; gesetzt wird Einheit und Wert zusammen
                $cmd = ttpTag($tag) . ' set unitsDelay {"units":MILLISECOND "delay":' . (float)$msg['value'] . '}';
            }
            $key = makeKey($tag, $attr, $index);
            $poll = isset($ups[$key]) && $ups[$key]['poll'];
            if ($poll) {
                $ups[$key]['skip'] = $ups[$key]['pending'];
            }
            $tesira->control($cmd, function ($ok, $value, $line) use ($reply, $key, $poll, &$ups, &$subs, &$confirm) {
                $reply($ok, $value, $line);
                if (!$ok) {
                    return;
                }
                if (!$poll) {
                    // Begrenzt der Tesira den Wert auf den bisherigen, meldet er nichts: selbst nachreichen
                    $confirm[$key] = microtime(true) + 1;
                    return;
                }
                // Kein Abo, also meldet der Tesira die Änderung nicht: danach gleich nachfragen
                if (isset($ups[$key]) && $ups[$key]['nextPoll'] !== INF) {
                    $ups[$key]['nextPoll'] = microtime(true) + 0.5;
                }
                if (isset($subs[$key])) {
                    $subs[$key]['value'] = null;   // Browser zeigt den Wunschwert: Antwort in jedem Fall weitergeben
                }
            }, $key);
            break;

        case 'get':
            $tesira->send(ttpCmd($tag, 'get', $attr, $index), $reply);
            break;

        case 'preset':
            $preset = (int)textField($msg, 'preset');
            $name = textField($msg, 'name');
            if ($preset < 1 && $name === '') {
                $reply(false, null, 'Preset fehlt');
                return;
            }
            $tesira->control($preset > 0 ? "DEVICE recallPreset $preset"
                : 'DEVICE recallPresetByName ' . ttpString($name), $reply);
            break;

        case 'raw':
            if (!$allowRaw) {
                $reply(false, null, 'Die TTP-Konsole ist in den Einstellungen abgeschaltet');
                return;
            }
            $tesira->control(textField($msg, 'cmd'), $reply);
            break;
    }
};

$ws->onMessage = function ($id, $text) use ($handleMessage) {
    $msg = json_decode($text, true);
    if (!is_array($msg)) {
        return;
    }
    try {
        $handleMessage($id, $msg);
    } catch (Throwable $e) {
        // Eine kaputte Nachricht darf nicht die Verbindung aller Geräte beenden
        logmsg('Nachricht nicht verarbeitet: ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
    }
};

/** Tatsächliche Werte nach dem Setzen nachreichen (siehe $confirm) */
$confirmDue = function () use (&$confirm, &$subs, &$ups, $deliver) {
    $now = microtime(true);
    foreach ($confirm as $key => $at) {
        if ($now < $at) {
            continue;
        }
        unset($confirm[$key]);
        $up = isset($subs[$key]) ? $subs[$key]['up'] : null;
        if ($up !== null && isset($ups[$up]) && $ups[$up]['active'] && $subs[$key]['value'] !== null) {
            $deliver($key, $subs[$key]['value'], true);
        }
    }
};

// Hauptschleife
$running = true;
if (function_exists('pcntl_signal')) {
    pcntl_async_signals(true);
    $stop = function () use (&$running) {
        $running = false;
    };
    pcntl_signal(SIGTERM, $stop);
    pcntl_signal(SIGINT, $stop);
}

$nextSettingsCheck = 0;
while ($running) {
    if (microtime(true) >= $nextSettingsCheck) {
        $nextSettingsCheck = microtime(true) + 2;
        $refreshWarm();
        $cleanupIdle();
        // geänderte Einstellungen übernehmen
        $stamp = Settings::stamp();
        if ($stamp !== $settingsStamp) {
            $settingsStamp = $stamp;
            $settings = Settings::load();
            $allowRaw = $settings['allowRaw'];
            logmsg('Einstellungen neu geladen');
            $newRate = $settings['meterRate'] !== $meterRate;
            if ($newRate) {
                $meterRate = $settings['meterRate'];
                foreach (array_keys($ups) as $upKey) {
                    $ups[$upKey]['rate'] = $meterRate;
                }
                foreach (array_keys($subs) as $key) {
                    $subs[$key]['rate'] = $meterRate;
                }
            }
            if ($tesira->setTarget($settings['tesiraHost'], $settings['tesiraPort'])) {
                $freshStart();
                $forgetValues();
                $ws->broadcast(statusMessage($tesira));
            } elseif ($newRate) {
                $tesira->reconnectNow();   // meldet alle Abos mit der neuen Rate an
            }
        }
    }
    $pollDue();
    $confirmDue();
    $tesira->tick();
    $ws->tick();

    $read = $ws->getStreams();
    $write = $ws->getWriteStreams();
    $t = $tesira->getStream();
    if ($t) {
        $read[] = $t;
        if ($tesira->wantsWrite()) {
            $write[] = $t;
        }
    }
    $except = null;
    $n = @stream_select($read, $write, $except, 0, 200000);
    if ($n === false || $n === 0) {
        continue;
    }
    foreach ($write as $s) {
        if ($s === $t) {
            $tesira->handleWritable();
        } else {
            $ws->handleWritable($s);
        }
    }
    foreach ($read as $s) {
        if ($s === $t) {
            if ($tesira->getStream()) {
                $tesira->handleReadable();
            }
        } else {
            $ws->handleReadable($s);
        }
    }
}
logmsg('Brücke beendet.');
