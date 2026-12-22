<?php
/** Hilfen für die Tests: Prozesse starten, WebSocket-Client, Prüfungen. Ohne Zusatzpakete. */

$GLOBALS['failed'] = 0;
$GLOBALS['procs'] = [];
register_shutdown_function(function () {
    foreach ($GLOBALS['procs'] as $p) {
        stopProc($p);
    }
});

function check($name, $ok, $detail = '')
{
    echo ($ok ? '  ok      ' : '  FEHLER  ') . $name . ($ok || $detail === '' ? '' : ' – ' . $detail) . "\n";
    $GLOBALS['failed'] += $ok ? 0 : 1;
}

function throws(callable $fn)
{
    try {
        $fn();
    } catch (RuntimeException $e) {
        return true;
    }
    return false;
}

function freePort()
{
    $s = stream_socket_server('tcp://127.0.0.1:0');
    $name = stream_socket_get_name($s, false);
    fclose($s);
    return (int)substr($name, strrpos($name, ':') + 1);
}

function startProc(array $args, array $env, $log)
{
    $p = proc_open(array_merge([PHP_BINARY], $args), [1 => ['file', $log, 'w'], 2 => ['file', $log, 'a']], $pipes, null,
        $env + ['PATH' => getenv('PATH')]);
    $GLOBALS['procs'][] = $p;
    return $p;
}

function stopProc($p, $signal = 15)
{
    if (is_resource($p)) {
        proc_terminate($p, $signal);
        proc_close($p);
    }
}

function waitPort($port)
{
    for ($i = 0; $i < 100; $i++) {
        $s = @stream_socket_client("tcp://127.0.0.1:$port", $e, $m, 1);
        if ($s) {
            fclose($s);
            return;
        }
        usleep(50000);
    }
    throw new RuntimeException("Port $port nicht erreichbar");
}

/** Browser-Ersatz für die Brücke */
class TestBrowser
{
    public $messages = [];
    public $status = 0;
    private $s;
    private $buf = '';

    public function __construct($port, $origin = null)
    {
        $this->s = stream_socket_client("tcp://127.0.0.1:$port", $e, $m, 3);
        fwrite($this->s, "GET / HTTP/1.1\r\nHost: nas:8080\r\nUpgrade: websocket\r\nConnection: Upgrade\r\n"
            . 'Sec-WebSocket-Key: ' . base64_encode(random_bytes(16)) . "\r\n"
            . ($origin === null ? '' : "Origin: $origin\r\n") . "\r\n");
        stream_set_timeout($this->s, 3);
        $line = (string)fgets($this->s);
        $this->status = (int)substr($line, 9, 3);
        while (($l = fgets($this->s)) !== false && trim($l) !== '') {
        }
        stream_set_blocking($this->s, false);
    }

    public function sendRaw($text, $masked = true)
    {
        $n = strlen($text);
        $head = "\x81" . ($n < 126 ? chr($n | ($masked ? 128 : 0)) : chr(126 | ($masked ? 128 : 0)) . pack('n', $n));
        @fwrite($this->s, $head . ($masked ? "\0\0\0\0" : '') . $text);
    }

    public function send(array $msg)
    {
        $this->sendRaw(json_encode($msg));
    }

    public function closed()
    {
        $this->read();
        return feof($this->s);
    }

    private function read()
    {
        $this->buf .= (string)@fread($this->s, 1 << 20);
        while (strlen($this->buf) >= 2) {
            $n = ord($this->buf[1]) & 127;
            $off = 2;
            if ($n === 126) {
                if (strlen($this->buf) < 4) {
                    return;
                }
                $n = unpack('n', substr($this->buf, 2, 2))[1];
                $off = 4;
            }
            if (strlen($this->buf) < $off + $n) {
                return;
            }
            if ((ord($this->buf[0]) & 15) === 1) {
                $this->messages[] = json_decode(substr($this->buf, $off, $n), true);
            }
            $this->buf = (string)substr($this->buf, $off + $n);
        }
    }

    /** Wartet auf eine Nachricht, die passt; nimmt sie und alle davor aus der Liste. */
    public function wait(callable $match, $seconds = 3)
    {
        $end = microtime(true) + $seconds;
        do {
            $this->read();
            foreach ($this->messages as $i => $m) {
                if (is_array($m) && $match($m)) {
                    $this->messages = array_slice($this->messages, $i + 1);
                    return $m;
                }
            }
            usleep(10000);
        } while (microtime(true) < $end);
        return null;
    }

    public function connected($seconds = 8)
    {
        return $this->wait(function ($m) { return $m['type'] === 'status' && $m['connected']; }, $seconds) !== null;
    }

    public function value($key, $seconds = 3)
    {
        return $this->wait(function ($m) use ($key) { return $m['type'] === 'value' && $m['key'] === $key; }, $seconds);
    }

    /** Anfrage stellen und auf ihr Ergebnis warten */
    public function ask(array $msg, $seconds = 3)
    {
        static $id = 100;
        $id++;
        $this->send($msg + ['id' => $id]);
        return $this->wait(function ($m) use ($id) { return $m['type'] === 'result' && $m['id'] === $id; }, $seconds);
    }
}
