<?php
/**
 * Einfacher Tesira-TTP-Simulator zum Testen ohne echtes Gerät.
 *
 *   php tools/tesira-sim.php [listen]   (Standard 0.0.0.0:2323)
 *
 * Kann: Telnet-Optionsverhandlung, Presets, Echo, get/set/increment/decrement/toggle,
 * subscribe/unsubscribe (Meter-Attribute liefern zufällige Pegel),
 * Sammel-Attribute levels/mutes (Liste aller Kanäle, wie Level-/Mute-/Meter-Blöcke),
 * DEVICE get version. Unbekannte Blöcke werden automatisch angelegt.
 * Blöcke mit "ReadOnly" im Namen lehnen jede Änderung ab.
 *   SIM_NO_GROUP=1  levels/mutes ablehnen (-ERR), um die Einzel-Abos zu testen
 *   SIM_LOG=1       jeden empfangenen Befehl ausgeben
 *   SIM_HANG=text   Befehle, die text enthalten, nie beantworten (Fehlerfall testen)
 *   SIM_DELAY_MS=n  jede Antwort n ms verzögern (echtes Gerät: ca. 18 ms je Abo)
 *   SIM_MAXPIPE=n   Verbindung schließen, wenn mehr als n Befehle auf einmal kommen
 */

$listen = isset($argv[1]) ? $argv[1] : '0.0.0.0:2323';
$server = stream_socket_server('tcp://' . $listen, $errno, $errstr);
if (!$server) {
    fwrite(STDERR, "Simulator nicht startbar: $errstr\n");
    exit(1);
}
stream_set_blocking($server, false);
echo "Tesira-Simulator lauscht auf $listen\n";

$state = [];        // "tag|attr|index" => value
$clients = [];      // id => [stream, buf, subs => [token => [key, rate, next, isMeter]]]
$nextId = 1;

function defaults($tag, $attr, $idx = '')
{
    switch ($attr) {
        case 'level': return -20.0;
        case 'mute': return false;
        case 'minLevel': return -100.0;
        case 'maxLevel': return 12.0;
        case 'label': return $tag;
        case 'state': return false;
        case 'sourceSelection': return 1;
        case 'numBands': return stripos($tag, 'Graphic') !== false ? 31 : (stripos($tag, 'Crossover1') !== false ? 4
            : (stripos($tag, 'Crossover') !== false ? 2 : 5));
        case 'filterType': return 'LINKWITZ_RILEY';
        case 'slope': return 24;
        case 'bandwidth': return 1.0;
        case 'frequency': return simFrequency($tag, $idx);
        case 'gain': return stripos($tag, 'Aec') !== false ? 30.0 : round(8 * sin(1.7 * (int)$idx + 1), 1);
        case 'gainReduction': return -6.0;
        case 'responseTime': case 'releaseTime': return 1000.0;
        case 'threshold': return -10.0;
    }
    if (preg_match('/level$/i', $attr)) {
        return -20.0;
    }
    if (preg_match('/mute$|invert$|bypass|crosspoint|phantomPower|synchronize|limiter|activeLED|peak/i', $attr)) {
        return $attr === 'crosspoint' && $idx === '1';
    }
    return $attr === 'present' ? (int)$idx % 3 !== 0 : 0;
}

/** EQ: Bänder über den Bereich verteilt; Crossover: Band 1 = höchstes, Filter 1 = Hochpass */
function simFrequency($tag, $idx)
{
    $p = array_map('intval', explode(' ', $idx));
    if (isset($p[1])) {
        $n = defaults($tag, 'numBands');
        return round(20 * pow(1000, ($n - $p[0] + ($p[1] === 2 ? 1 : 0)) / $n), 1);
    }
    return $idx === '' ? 1000.0 : round(20 * pow(1000, $p[0] / 6), 1);
}

/** Attribute, die der Tesira laut Protokollbeschreibung nicht abonnieren lässt */
function noSubscribe($tag, $attr)
{
    return in_array($attr, ['bypass', 'bypassAll', 'synchronize', 'threshold', 'responseTime', 'attackTime', 'releaseTime',
        'makeupGain', 'delay', 'gain', 'frequency', 'bandwidth', 'slope', 'filterType', 'numBands', 'outputInvert'], true)
        || (stripos($tag, 'Crossover') !== false);
}

function isMeter($tag, $attr)
{
    return ($attr === 'level' || $attr === 'levels' || $attr === 'peak')
        && stripos($tag, 'meter') !== false;
}

function fmt($v)
{
    if (is_array($v)) {
        return '[' . implode(' ', array_map('fmt', $v)) . ']';
    }
    if (is_bool($v)) {
        return $v ? 'true' : 'false';
    }
    if (is_float($v)) {
        return sprintf('%.6f', $v);
    }
    if (is_int($v)) {
        return (string)$v;
    }
    return '"' . $v . '"';
}

function parseVal($s)
{
    if ($s === 'true') {
        return true;
    }
    if ($s === 'false') {
        return false;
    }
    if (is_numeric($s)) {
        return strpos($s, '.') !== false || strpos($s, 'e') !== false ? (float)$s : (float)$s;
    }
    return trim($s, '"');
}

function tokenize($line)
{
    preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"|(\S+)/', $line, $m, PREG_SET_ORDER);
    $out = [];
    foreach ($m as $x) {
        $out[] = isset($x[2]) && $x[2] !== '' ? $x[2] : stripcslashes($x[1]);
    }
    return $out;
}

const GROUP = ['levels' => 'level', 'mutes' => 'mute'];

/** Liste aller Kanäle eines Blocks (mind. 8, sonst höchster bekannter Kanal). */
function groupValue($tag, $attr)
{
    global $state;
    $base = GROUP[$attr];
    $n = 32;
    foreach (array_keys($state) as $k) {
        $p = explode('|', $k);
        if ($p[0] === $tag && $p[1] === $base && ctype_digit($p[2])) {
            $n = max($n, (int)$p[2]);
        }
    }
    $out = [];
    for ($i = 1; $i <= $n; $i++) {
        $k = "$tag|$base|$i";
        if (isMeter($tag, $base)) {
            $state[$k] = meterValue();
        }
        $out[] = array_key_exists($k, $state) ? $state[$k] : defaults($tag, $base);
    }
    return $out;
}

function publish($token, $v)
{
    return '! "publishToken":"' . $token . '" "value":' . fmt($v) . "\r\n";
}

function meterValue()
{
    static $t = 0;
    $t += 0.15;
    return round(-30 + 18 * sin($t) + mt_rand(-40, 40) / 10, 1);
}

function handle($id, $line)
{
    global $state, $clients;
    $c = &$clients[$id];
    $out = $line . "\r\n"; // Echo wie beim echten Gerät
    $p = tokenize($line);
    if (count($p) < 2) {
        return $out . "-ERR address not found: {}\r\n";
    }
    $tag = $p[0];
    $cmd = $p[1];
    if ($tag === 'DEVICE' && $cmd === 'get') {
        return $out . "+OK \"value\":\"5.7.0.0 (Simulator)\"\r\n";
    }
    if ($tag === 'DEVICE' && strncmp($cmd, 'recallPreset', 12) === 0) {
        echo "Preset: $line\n";
        return $out . "+OK\r\n";
    }
    if (preg_match('/^(\S+) set unitsDelay \{"units":MILLISECOND "delay":([\d.]+)\}$/', $line, $m)) {
        $state[$m[1] . '|delay|'] = (float)$m[2];
        return $out . "+OK\r\n";
    }
    if ($tag === 'SESSION') {
        return $out . "+OK\r\n";
    }
    $attr = isset($p[2]) ? $p[2] : '';
    $rest = array_slice($p, 3);
    if (getenv('SIM_LOG')) {
        echo "CMD $line\n";
    }
    if (isset(GROUP[$attr]) && getenv('SIM_NO_GROUP')) {
        return $out . "-ERR address not found: {\"attribute\":\"$attr\"}\r\n";
    }

    switch ($cmd) {
        case 'get':
            if (isset(GROUP[$attr])) {
                return $out . '+OK "value":' . fmt(groupValue($tag, $attr)) . "\r\n";
            }
            $idx = implode(' ', array_filter($rest, 'is_numeric'));
            $key = "$tag|$attr|$idx";
            if (!array_key_exists($key, $state)) {
                $state[$key] = isMeter($tag, $attr) ? meterValue() : defaults($tag, $attr, $idx);
            }
            return $out . '+OK "value":' . fmt($state[$key]) . "\r\n";

        case 'set':
        case 'increment':
        case 'decrement':
        case 'toggle':
            if ($cmd === 'toggle') {
                $idx = implode(' ', $rest);
                $val = null;
            } else {
                $val = parseVal(array_pop($rest));
                $idx = implode(' ', $rest);
            }
            $key = "$tag|$attr|$idx";
            if (stripos($tag, 'readonly') !== false) {
                return $out . "-ERR INVALID_PARAMETER\r\n";
            }
            $cur = array_key_exists($key, $state) ? $state[$key] : defaults($tag, $attr, $idx);
            if ($cmd === 'set') {
                $new = $val;
            } elseif ($cmd === 'increment') {
                $new = $cur + $val;
            } elseif ($cmd === 'decrement') {
                $new = $cur - $val;
            } else {
                $new = !$cur;
            }
            if ($attr === 'level' && is_float($new)) {
                $new = max(-100.0, min(12.0, $new));
            }
            $state[$key] = $new;
            if ($new !== $cur) {
                notify($key);        // unveränderte Werte meldet auch der Tesira nicht
            }
            return $out . "+OK\r\n";

        case 'subscribe':
            // tag subscribe attr [index...] token [rate]
            $nums = [];
            $token = null;
            $rate = 100;
            foreach ($rest as $r) {
                if ($token === null && is_numeric($r)) {
                    $nums[] = $r;
                } elseif ($token === null) {
                    $token = $r;
                } else {
                    $rate = (int)$r;
                }
            }
            if ($token === null) {
                $token = $tag . '_' . $attr;
            }
            $idx = implode(' ', $nums);
            $key = "$tag|$attr|$idx";
            if (noSubscribe($tag, $attr)) {
                return $out . "-ERR SUBSCRIBE not supported: {\"attribute\":\"$attr\"}\r\n";
            }
            $meter = isMeter($tag, $attr);
            if (isset(GROUP[$attr])) {
                $c['subs'][$token] = ['key' => $key, 'rate' => max(20, $rate) / 1000, 'next' => 0,
                    'meter' => $meter, 'group' => [$tag, $attr]];
                return $out . "+OK\r\n" . publish($token, groupValue($tag, $attr));
            }
            if (!array_key_exists($key, $state)) {
                $state[$key] = $meter ? meterValue() : defaults($tag, $attr, $idx);
            }
            $c['subs'][$token] = ['key' => $key, 'rate' => max(20, $rate) / 1000, 'next' => 0, 'meter' => $meter];
            return $out . "+OK\r\n" . publish($token, $state[$key]);

        case 'unsubscribe':
            $token = end($rest);
            unset($c['subs'][$token]);
            return $out . "+OK\r\n";
    }
    return $out . "-ERR Unknown command\r\n";
}

/** Nicht-Meter-Änderungen sofort an alle Abonnenten melden. */
function notify($key)
{
    global $clients, $state;
    foreach ($clients as $id => $c) {
        foreach ($c['subs'] as $token => $s) {
            if ($s['meter']) {
                continue;
            }
            if ($s['key'] === $key) {
                @fwrite($c['stream'], publish($token, $state[$key]));
            } elseif (!empty($s['group'])) {
                $p = explode('|', $key);
                if ($p[0] === $s['group'][0] && $p[1] === GROUP[$s['group'][1]]) {
                    @fwrite($c['stream'], publish($token, groupValue($s['group'][0], $s['group'][1])));
                }
            }
        }
    }
}

while (true) {
    $read = [$server];
    foreach ($clients as $c) {
        $read[] = $c['stream'];
    }
    $w = $e = null;
    @stream_select($read, $w, $e, 0, 20000);

    foreach ($read as $s) {
        if ($s === $server) {
            $conn = stream_socket_accept($server, 0);
            if ($conn) {
                stream_set_blocking($conn, false);
                $id = $nextId++;
                $clients[$id] = ['stream' => $conn, 'buf' => '', 'subs' => []];
                // Telnet-Optionen wie das echte Gerät anbieten
                fwrite($conn, "\xFF\xFD\x18\xFF\xFD\x20\xFF\xFD\x23\xFF\xFD\x27");
                fwrite($conn, "Welcome to the Tesira Text Protocol Server...\r\n");
                echo "Client $id verbunden\n";
            }
            continue;
        }
        foreach ($clients as $id => $c) {
            if ($c['stream'] !== $s) {
                continue;
            }
            $data = fread($s, 8192);
            if ($data === '' || $data === false) {
                if (feof($s)) {
                    fclose($s);
                    unset($clients[$id]);
                    echo "Client $id getrennt\n";
                }
                break;
            }
            // Telnet-Antworten verwerfen
            $data = preg_replace('/\xFF[\xFB-\xFE]./s', '', $data);
            $clients[$id]['buf'] .= $data;
            $maxPipe = (int)getenv('SIM_MAXPIPE');
            if ($maxPipe > 0 && substr_count($clients[$id]['buf'], "\n") > $maxPipe) {
                fclose($s);
                unset($clients[$id]);
                echo "Client $id: zu viele Befehle auf einmal, getrennt\n";
                break;
            }
            while (($pos = strpos($clients[$id]['buf'], "\n")) !== false) {
                $line = trim(substr($clients[$id]['buf'], 0, $pos));
                $clients[$id]['buf'] = substr($clients[$id]['buf'], $pos + 1);
                $hang = getenv('SIM_HANG');
                if ($line !== '' && $hang && strpos($line, $hang) !== false) {
                    fwrite($s, $line . "\r\n");   // nur Echo, keine Antwort
                    continue;
                }
                if ($line !== '' && getenv('SIM_DELAY_MS')) {
                    usleep(1000 * (int)getenv('SIM_DELAY_MS'));
                }
                if ($line !== '') {
                    fwrite($s, handle($id, $line));
                }
            }
            break;
        }
    }

    // Meter-Werte periodisch senden
    $now = microtime(true);
    foreach ($clients as $id => $c) {
        foreach ($c['subs'] as $token => $sub) {
            if ($sub['meter'] && $now >= $sub['next']) {
                $clients[$id]['subs'][$token]['next'] = $now + $sub['rate'];
                if (!empty($sub['group'])) {
                    @fwrite($c['stream'], publish($token, groupValue($sub['group'][0], $sub['group'][1])));
                    continue;
                }
                $state[$sub['key']] = meterValue();
                @fwrite($c['stream'], publish($token, $state[$sub['key']]));
            }
        }
    }
}
