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
 *   {"type":"raw","cmd":"Stage_Lvl get level 1","id":8}
 *
 * Nachrichten Brücke -> Browser:
 *   {"type":"status","connected":true,"host":"..."}
 *   {"type":"value","key":"Stage_Lvl|level|1","value":-10}
 *   {"type":"result","id":7,"ok":true,"value":12,"line":"+OK ..."}
 *   {"type":"error","message":"..."}
 */

require __DIR__ . '/src/TesiraClient.php';
require __DIR__ . '/src/WebSocketServer.php';
require __DIR__ . '/src/Settings.php';
require __DIR__ . '/src/Version.php';

error_reporting(E_ALL);
set_time_limit(0);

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
$settingsMtime = Settings::mtime();
$meterRate = $settings['meterRate'];
$allowRaw = $settings['allowRaw'];

$tesira = new TesiraClient($settings['tesiraHost'], $settings['tesiraPort']);
$ws = new WebSocketServer($listen);
logmsg("Tesira Web " . Version::label() . ", WebSocket lauscht auf $listen, Tesira: "
    . ($tesira->isConfigured() ? $tesira->getHost() : 'noch nicht eingestellt (settings.php)'));

function statusMessage($tesira)
{
    return json_encode([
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
 * Sicherheitsmodus: Kommt der Tesira mit der schnellen Abfrage nicht mit (keine Antwort oder
 * er trennt die Verbindung), schaltet die Brücke bis zum Neustart auf die vorsichtige Art um:
 * ein Befehl nach dem anderen, keine Vorab-Abos. Bleibt danach ein Befehl ohne Antwort,
 * wird genau dieser Befehl nicht mehr gesendet ($badCmds), statt die Verbindung immer neu aufzubauen.
 */
$safe = false;
$badCmds = [];    // Befehl => true

function makeKey($tag, $attr, $index)
{
    return $tag . '|' . $attr . '|' . $index;
}

/** Abstand der Abfragen in Sekunden; "poll": true = 5 */
function pollInterval($v)
{
    return $v === true ? 5 : max(2, min(300, (int)$v));
}

/** Instance Tags mit Leerzeichen müssen in Anführungszeichen. */
function ttpTag($tag)
{
    if (preg_match('/[\s"]/', $tag)) {
        return '"' . str_replace('"', '\\"', $tag) . '"';
    }
    return $tag;
}

function ttpValue($v)
{
    if (is_bool($v)) {
        return $v ? 'true' : 'false';
    }
    if (is_int($v) || is_float($v)) {
        return (string)$v;
    }
    $s = (string)$v;
    if ($s === 'true' || $s === 'false' || is_numeric($s)) {
        return $s;
    }
    return '"' . str_replace('"', '\\"', $s) . '"';
}

function cleanPart($s)
{
    return trim(str_replace(["\r", "\n"], '', (string)$s));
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

/** Wert an alle Browser eines Schlüssels schicken (Pseudo-Client WARM ausgenommen). */
$deliver = function ($key, $value, $force = false) use (&$subs, $ws) {
    if (!isset($subs[$key])) {
        return;
    }
    if (!$force && $subs[$key]['value'] === $value) {
        return;
    }
    $subs[$key]['value'] = $value;
    $msg = json_encode(['type' => 'value', 'key' => $key, 'value' => $value]);
    foreach (array_keys($subs[$key]['clients']) as $cid) {
        if ($cid !== WARM) {
            $ws->send($cid, $msg);
        }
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

$startSubscription = null;
$attach = null;

function getCmd($u)
{
    return ttpTag($u['tag']) . ' get ' . $u['attr'] . ($u['index'] !== '' ? ' ' . $u['index'] : '');
}

function subscribeCmd($u)
{
    return ttpTag($u['tag']) . ' subscribe ' . $u['attr']
        . ($u['index'] !== '' ? ' ' . $u['index'] : '')
        . ' ' . $u['token'] . ' ' . $u['rate'];
}

$startSubscription = function ($upKey) use (&$ups, &$subs, &$noGroup, &$badCmds, $tesira, $ws, $fanOut, &$attach) {
    if (!isset($ups[$upKey])) {
        return;
    }
    $u = $ups[$upKey];
    if ($u['poll']) {
        $ups[$upKey]['nextPoll'] = 0;   // erledigt $pollDue
        $ups[$upKey]['pending'] = false;
        return;
    }
    $cmd = subscribeCmd($u);
    if (isset($badCmds[$cmd])) {
        return;   // hat den Tesira schon einmal hängen lassen
    }
    $ups[$upKey]['active'] = true;
    // Nur für den Vorab-Client? Dann mit niedriger Priorität, Browser-Anfragen gehen vor.
    $low = true;
    foreach (array_keys($u['downs']) as $k) {
        foreach (array_keys(isset($subs[$k]) ? $subs[$k]['clients'] : []) as $cid) {
            if ($cid !== WARM) {
                $low = false;
                break 2;
            }
        }
    }
    $tesira->send($cmd, function ($ok, $value, $line) use ($upKey, &$ups, &$subs, &$noGroup, $tesira, $ws, $fanOut, &$attach) {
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
            unset($ups[$upKey]);
            foreach ($downs as $key) {
                if (isset($subs[$key])) {
                    $subs[$key]['up'] = null;
                    $attach($key);
                }
            }
            return;
        }
        $msg = json_encode(['type' => 'error', 'key' => $upKey, 'message' => "Subscribe fehlgeschlagen: $upKey: $line"]);
        foreach (array_keys($u['downs']) as $key) {
            foreach (array_keys(isset($subs[$key]) ? $subs[$key]['clients'] : []) as $cid) {
                if ($cid !== WARM) {
                    $ws->send($cid, $msg);
                }
            }
        }
        // Manche Attribute unterstützen keine Subscription: einmal abfragen
        $tesira->send(ttpTag($u['tag']) . ' get ' . $u['attr'] . ($u['index'] !== '' ? ' ' . $u['index'] : ''),
            function ($ok, $value) use ($upKey, $fanOut) {
                if ($ok) {
                    $fanOut($upKey, $value);
                }
            });
    }, $low);
};

/**
 * Attribute ohne Subscription (Bypass, Threshold, Filterfrequenz …) reihum abfragen, immer mit
 * niedriger Priorität. Ohne offenen Browser (nur Vorab-Client) wird nur einmal abgefragt.
 */
$pollDue = function () use (&$ups, &$subs, &$badCmds, $tesira, $ws, $fanOut) {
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
        if (isset($badCmds[$cmd])) {
            continue;
        }
        $clients = [];
        foreach (array_keys($u['downs']) as $k) {
            $clients += isset($subs[$k]) ? $subs[$k]['clients'] : [];
        }
        unset($clients[WARM]);
        if (!$clients && $u['nextPoll'] > 0) {
            continue;
        }
        $ups[$upKey]['pending'] = true;
        $ups[$upKey]['nextPoll'] = $now + $u['poll'];
        $tesira->send($cmd, function ($ok, $value, $line) use ($upKey, $u, $clients, &$ups, $ws, $fanOut) {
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
                foreach (array_keys($clients) as $cid) {
                    $ws->send($cid, json_encode(['type' => 'error', 'key' => $upKey,
                        'message' => "Abfrage fehlgeschlagen: $upKey: $line"]));
                }
            }
        }, true);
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
            'value' => null, 'poll' => $s['poll'], 'nextPoll' => 0, 'pending' => false, 'skip' => false,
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
        $ws->send($id, json_encode(['type' => 'value', 'key' => $key, 'value' => $subs[$key]['value']]));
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
$cleanupIdle = function () use (&$subs, &$ups, &$tokens, $tesira) {
    $now = microtime(true);
    foreach ($ups as $upKey => $u) {
        if ($u['idleSince'] === null) {
            continue;
        }
        if ($now - $u['idleSince'] < LINGER) {
            continue;
        }
        if ($u['active'] && !$u['poll'] && $tesira->isReady()) {
            $tesira->send(ttpTag($u['tag']) . ' unsubscribe ' . $u['attr']
                . ($u['index'] !== '' ? ' ' . $u['index'] : '') . ' ' . $u['token']);
        }
        foreach (array_keys($u['downs']) as $k) {
            if (isset($subs[$k]) && empty($subs[$k]['clients'])) {
                unset($subs[$k]);
            }
        }
        unset($tokens[$u['token']]);
        unset($ups[$upKey]);
    }
};

$tesira->onLog = function ($m) {
    logmsg('[tesira] ' . $m);
};

$tesira->onStatus = function ($connected) use ($ws, $tesira, &$ups, &$subs, &$tokens, &$startSubscription) {
    $ws->broadcast(statusMessage($tesira));
    if ($connected) {
        // nach (Wieder-)Verbindung die gebrauchten Subscriptions neu anmelden;
        // nicht mehr gebrauchte (Nachlauf) fallen weg
        foreach (array_keys($ups) as $upKey) {
            $u = $ups[$upKey];
            if ($u['idleSince'] !== null) {
                foreach (array_keys($u['downs']) as $k) {
                    if (isset($subs[$k]) && empty($subs[$k]['clients'])) {
                        unset($subs[$k]);
                    }
                }
                unset($tokens[$u['token']], $ups[$upKey]);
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

$tesira->onTrouble = function ($reason, $cmd) use (&$safe, &$badCmds, &$ups, &$subs, $ws, $tesira, &$warmSet, &$warmSig, $removeClientFromSub) {
    if (!$safe) {
        $safe = true;
        $tesira->maxInFlight = 1;
        foreach (array_keys($warmSet) as $key) {
            $removeClientFromSub(WARM, $key);
        }
        $warmSet = [];
        $warmSig = 'aus';
        logmsg('Sicherheitsmodus: Tesira kommt nicht mit (' . $reason . '). Ab jetzt keine Vorab-Abos.');
        return;
    }
    if ($reason === 'timeout' && $cmd !== null && preg_match('/ (subscribe|get) /', $cmd)) {
        $badCmds[$cmd] = true;
        logmsg('Befehl wird nicht mehr gesendet (keine Antwort vom Tesira): ' . $cmd);
        foreach ($ups as $upKey => $u) {
            if (($u['poll'] ? getCmd($u) : subscribeCmd($u)) !== $cmd) {
                continue;
            }
            $msg = json_encode(['type' => 'error', 'key' => $upKey, 'message' => "Keine Antwort vom Tesira: $cmd"]);
            foreach (array_keys($u['downs']) as $key) {
                foreach (array_keys(isset($subs[$key]) ? $subs[$key]['clients'] : []) as $cid) {
                    if ($cid !== WARM) {
                        $ws->send($cid, $msg);
                    }
                }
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
 * Liest data/canvas/active.txt und <name>.layout.json; bei Änderung neu.
 */
function warmKeys()
{
    $dir = Settings::dataDir() . '/canvas';
    $name = is_file("$dir/active.txt") ? trim((string)file_get_contents("$dir/active.txt")) : '';
    $file = "$dir/$name.layout.json";
    if ($name === '' || !is_file($file)) {
        return [[], null, []];
    }
    $sig = $file . '@' . filemtime($file);
    $data = json_decode((string)file_get_contents($file), true);
    $out = [];
    $groupOk = [];
    $meters = [];
    $clean = function ($i) {
        return trim(preg_replace('/\s+/', ' ', preg_replace('/[^0-9 ]/', '', (string)$i)));
    };
    foreach (isset($data['views']) ? $data['views'] : [] as $v) {
        foreach (isset($v['objects']) ? $v['objects'] : [] as $o) {
            $t = isset($o['t']) ? $o['t'] : '';
            $tag = isset($o['tag']) ? trim((string)$o['tag']) : '';
            $attr = isset($o['attr']) ? preg_replace('/[^A-Za-z0-9_]/', '', $o['attr']) : '';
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
            $idx = $t === 'grid' ? '' : $clean(isset($o['ch']) ? $o['ch'] : '');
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
    list($keys, $sig, $groups) = warmKeys();
    if ($sig === $warmSig) {
        return;
    }
    $warmSig = $sig;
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

$ws->onMessage = function ($id, $text) use (
    $ws, $tesira, &$meterRate, &$allowRaw, &$ups, &$subs, $addClient, $removeClientFromSub
) {
    $msg = json_decode($text, true);
    if (!is_array($msg) || !isset($msg['type'])) {
        return;
    }
    $tag = cleanPart(isset($msg['tag']) ? $msg['tag'] : '');
    $attr = preg_replace('/[^A-Za-z0-9_]/', '', isset($msg['attr']) ? $msg['attr'] : '');
    $index = preg_replace('/[^0-9 ]/', '', (string)(isset($msg['index']) ? $msg['index'] : ''));
    $index = trim(preg_replace('/\s+/', ' ', $index));
    $reqId = isset($msg['id']) ? $msg['id'] : null;

    $reply = function ($ok, $value, $line) use ($ws, $id, $reqId) {
        if ($reqId !== null) {
            $ws->send($id, json_encode(['type' => 'result', 'id' => $reqId, 'ok' => $ok, 'value' => $value, 'line' => $line]));
        } elseif (!$ok) {
            $ws->send($id, json_encode(['type' => 'error', 'message' => $line]));
        }
    };

    switch ($msg['type']) {
        case 'subscribe':
            if ($tag === '' || $attr === '') {
                return;
            }
            $rate = isset($msg['rate']) ? max(20, (int)$msg['rate']) : $meterRate;
            $addClient($id, $tag, $attr, $index, $rate, !empty($msg['poll']) ? pollInterval($msg['poll']) : 0);
            break;

        case 'unsubscribe':
            $removeClientFromSub($id, makeKey($tag, $attr, $index));
            break;

        case 'set':
            if ($tag === '' || $attr === '' || !array_key_exists('value', $msg)) {
                return;
            }
            $cmd = ttpTag($tag) . ' set ' . $attr . ($index !== '' ? ' ' . $index : '') . ' ' . ttpValue($msg['value']);
            if ($attr === 'delay') {
                // "delay" ist nur lesbar; gesetzt wird Einheit und Wert zusammen
                $cmd = ttpTag($tag) . ' set unitsDelay {"units":MILLISECOND "delay":' . (float)$msg['value'] . '}';
            }
            $key = makeKey($tag, $attr, $index);
            if (isset($ups[$key]) && $ups[$key]['poll']) {
                // Kein Abo, also meldet der Tesira die Änderung nicht: danach gleich nachfragen
                $ups[$key]['skip'] = $ups[$key]['pending'];
                $tesira->send($cmd, function ($ok, $value, $line) use ($reply, $key, &$ups, &$subs) {
                    $reply($ok, $value, $line);
                    if (isset($ups[$key]) && $ups[$key]['nextPoll'] !== INF) {
                        $ups[$key]['nextPoll'] = microtime(true) + 0.5;
                    }
                    if (isset($subs[$key])) {
                        $subs[$key]['value'] = null;   // Browser zeigt den Wunschwert: Antwort in jedem Fall weitergeben
                    }
                });
                break;
            }
            $tesira->send($cmd, $reply);
            break;

        case 'get':
            if ($tag === '' || $attr === '') {
                return;
            }
            $tesira->send(ttpTag($tag) . ' get ' . $attr . ($index !== '' ? ' ' . $index : ''), $reply);
            break;

        case 'raw':
            if (!$allowRaw) {
                $reply(false, null, 'Rohe Befehle sind deaktiviert (ALLOW_RAW=0)');
                return;
            }
            $cmd = cleanPart(isset($msg['cmd']) ? $msg['cmd'] : '');
            if ($cmd !== '') {
                $tesira->send($cmd, $reply);
            }
            break;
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
        $refreshWarm();
        $cleanupIdle();
    }
    // geänderte Einstellungen übernehmen
    if (microtime(true) >= $nextSettingsCheck) {
        $nextSettingsCheck = microtime(true) + 2;
        $m = Settings::mtime();
        if ($m !== $settingsMtime) {
            $settingsMtime = $m;
            $settings = Settings::load();
            $meterRate = $settings['meterRate'];
            $allowRaw = $settings['allowRaw'];
            logmsg('Einstellungen neu geladen');
            if ($tesira->setTarget($settings['tesiraHost'], $settings['tesiraPort'])) {
                foreach (array_keys($ups) as $upKey) {
                    $ups[$upKey]['active'] = false;
                }
                $ws->broadcast(statusMessage($tesira));
            }
        }
    }
    $pollDue();
    $tesira->tick();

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
