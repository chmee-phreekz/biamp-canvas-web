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
 *   {"type":"subscribe","tag":"Pemb_BG_Lvl","attr":"level","index":"1","rate":100}
 *   {"type":"unsubscribe","tag":"...","attr":"...","index":"..."}
 *   {"type":"set","tag":"...","attr":"level","index":"1","value":-10}
 *   {"type":"get","tag":"...","attr":"maxLevel","index":"1","id":7}
 *   {"type":"raw","cmd":"Pemb_BG_Lvl get level 1","id":8}
 *
 * Nachrichten Brücke -> Browser:
 *   {"type":"status","connected":true,"host":"..."}
 *   {"type":"value","key":"Pemb_BG_Lvl|level|1","value":-10}
 *   {"type":"result","id":7,"ok":true,"value":12,"line":"+OK ..."}
 *   {"type":"error","message":"..."}
 */

require __DIR__ . '/src/TesiraClient.php';
require __DIR__ . '/src/WebSocketServer.php';
require __DIR__ . '/src/Settings.php';
require __DIR__ . '/src/Version.php';

error_reporting(E_ALL);
set_time_limit(0);

function logmsg($msg)
{
    fwrite(STDOUT, '[' . date('Y-m-d H:i:s') . '] ' . $msg . "\n");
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
 * Subscriptions werden zwischen allen Browsern geteilt:
 * key => [tag, attr, index, token, rate, clients => [id => true], value, active]
 */
$subs = [];
$tokens = [];   // token => key
$tokenSeq = 1;

function makeKey($tag, $attr, $index)
{
    return $tag . '|' . $attr . '|' . $index;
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

$startSubscription = function ($key) use (&$subs, $tesira, $ws) {
    $s = &$subs[$key];
    $cmd = ttpTag($s['tag']) . ' subscribe ' . $s['attr']
        . ($s['index'] !== '' ? ' ' . $s['index'] : '')
        . ' ' . $s['token'] . ' ' . $s['rate'];
    $s['active'] = true;
    unset($s);
    $tesira->send($cmd, function ($ok, $value, $line) use ($key, &$subs, $ws, $tesira) {
        if (!isset($subs[$key])) {
            return;
        }
        if (!$ok) {
            $subs[$key]['active'] = false;
            $msg = json_encode(['type' => 'error', 'key' => $key, 'message' => "Subscribe fehlgeschlagen ($key): $line"]);
            foreach (array_keys($subs[$key]['clients']) as $cid) {
                $ws->send($cid, $msg);
            }
            // Manche Attribute unterstützen keine Subscription: einmal abfragen
            $s = $subs[$key];
            $tesira->send(ttpTag($s['tag']) . ' get ' . $s['attr'] . ($s['index'] !== '' ? ' ' . $s['index'] : ''),
                function ($ok, $value) use ($key, &$subs, $ws) {
                    if ($ok && isset($subs[$key])) {
                        $subs[$key]['value'] = $value;
                        $ws->broadcast(json_encode(['type' => 'value', 'key' => $key, 'value' => $value]));
                    }
                });
        }
    });
};

$tesira->onLog = function ($m) {
    logmsg('[tesira] ' . $m);
};

$tesira->onStatus = function ($connected) use ($ws, $tesira, &$subs, $startSubscription) {
    $ws->broadcast(statusMessage($tesira));
    if ($connected) {
        // nach (Wieder-)Verbindung alle Subscriptions neu anmelden
        foreach (array_keys($subs) as $key) {
            $startSubscription($key);
        }
    } else {
        foreach ($subs as $key => $s) {
            $subs[$key]['active'] = false;
        }
    }
};

$tesira->onPublish = function ($token, $value) use (&$tokens, &$subs, $ws) {
    if (!isset($tokens[$token])) {
        return;
    }
    $key = $tokens[$token];
    $subs[$key]['value'] = $value;
    $msg = json_encode(['type' => 'value', 'key' => $key, 'value' => $value]);
    foreach (array_keys($subs[$key]['clients']) as $cid) {
        $ws->send($cid, $msg);
    }
};

$ws->onOpen = function ($id) use ($ws, $tesira) {
    logmsg("Browser #$id verbunden (" . $ws->count() . ' aktiv)');
    $ws->send($id, statusMessage($tesira));
};

$removeClientFromSub = function ($id, $key) use (&$subs, &$tokens, $tesira) {
    if (!isset($subs[$key]['clients'][$id])) {
        return;
    }
    unset($subs[$key]['clients'][$id]);
    if (empty($subs[$key]['clients'])) {
        $s = $subs[$key];
        if ($s['active'] && $tesira->isReady()) {
            $tesira->send(ttpTag($s['tag']) . ' unsubscribe ' . $s['attr']
                . ($s['index'] !== '' ? ' ' . $s['index'] : '') . ' ' . $s['token']);
        }
        unset($tokens[$s['token']]);
        unset($subs[$key]);
    }
};

$ws->onClose = function ($id) use (&$subs, $removeClientFromSub, $ws) {
    foreach (array_keys($subs) as $key) {
        $removeClientFromSub($id, $key);
    }
    logmsg("Browser #$id getrennt (" . $ws->count() . ' aktiv)');
};

$ws->onMessage = function ($id, $text) use (
    $ws, $tesira, &$subs, &$tokens, &$tokenSeq, &$meterRate, &$allowRaw,
    $startSubscription, $removeClientFromSub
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
            $key = makeKey($tag, $attr, $index);
            if (!isset($subs[$key])) {
                $token = 'S' . ($tokenSeq++);
                $rate = isset($msg['rate']) ? max(20, (int)$msg['rate']) : $meterRate;
                $subs[$key] = [
                    'tag' => $tag, 'attr' => $attr, 'index' => $index, 'token' => $token,
                    'rate' => $rate, 'clients' => [], 'value' => null, 'active' => false,
                ];
                $tokens[$token] = $key;
                $subs[$key]['clients'][$id] = true;
                if ($tesira->isReady()) {
                    $startSubscription($key);
                }
            } else {
                $subs[$key]['clients'][$id] = true;
                if ($subs[$key]['value'] !== null) {
                    $ws->send($id, json_encode(['type' => 'value', 'key' => $key, 'value' => $subs[$key]['value']]));
                }
            }
            break;

        case 'unsubscribe':
            $removeClientFromSub($id, makeKey($tag, $attr, $index));
            break;

        case 'set':
            if ($tag === '' || $attr === '' || !array_key_exists('value', $msg)) {
                return;
            }
            $cmd = ttpTag($tag) . ' set ' . $attr . ($index !== '' ? ' ' . $index : '') . ' ' . ttpValue($msg['value']);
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
                foreach ($subs as $key => $s) {
                    $subs[$key]['active'] = false;
                }
                $ws->broadcast(statusMessage($tesira));
            }
        }
    }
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
