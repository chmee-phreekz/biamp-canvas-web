<?php
/**
 * TesiraClient – hält eine dauerhafte TTP-Verbindung (Tesira Text Protocol)
 * per Telnet zum Tesira-Server. Nicht blockierend, wird aus der
 * Hauptschleife (stream_select) bedient.
 *
 * - beantwortet die Telnet-Optionsverhandlung (lehnt alles ab)
 * - schickt Befehle einzeln, der nächste geht erst nach der Antwort raus: Mit mehreren
 *   gleichzeitig kommt der echte Tesira ins Stocken. Reihenfolge: Bedienung (Fader, Taster,
 *   Presets) vor Abfragen und Abos, zuletzt niedrige Priorität (Vorab-Abos)
 * - ohne Verbindung wird nichts aufgehoben: Der Befehl schlägt sofort fehl, damit ein Fader
 *   sich nicht erst Minuten später bewegt
 * - liefert Antworten (+OK / -ERR) an den jeweiligen Callback
 * - liefert Subscription-Meldungen ("! publishToken ...") an onPublish
 * - verbindet sich nach Abbruch selbst neu
 */
class TesiraClient
{
    const IAC = 255, DONT = 254, DO_ = 253, WONT = 252, WILL = 251, SB = 250, SE = 240;

    private $host;
    private $port;
    private $stream = null;
    private $connecting = false;
    private $ready = false;          // Willkommensmeldung empfangen
    private $buffer = '';
    private $telnetRest = '';        // am Paketende abgeschnittene Telnet-Sequenz
    private $urgent = [];            // Bedienung: [cmd, callback, key]
    private $queue = [];             // Abfragen und Abos: [cmd, callback]
    private $lowQueue = [];          // niedrige Priorität: cmd => [cmd, callback]
    private $inFlight = null;        // gesendet, Antwort offen: [cmd, callback, sentAt]
    private $nextConnectAt = 0;
    private $connectStartedAt = 0;
    private $lastActivity = 0;       // zuletzt etwas empfangen
    private $readyAt = 0;
    private $failures = 0;           // Verbindungsversuche ohne Erfolg

    public $commandTimeout = 5.0;
    public $reconnectDelay = 3.0;    // wächst bei Misserfolg bis $reconnectMax
    public $reconnectMax = 15.0;
    public $keepAliveInterval = 30.0;
    /** So lange nach dem Verbinden gilt ein Abbruch als Überlastung durch die Brücke (s) */
    public $settleTime = 60.0;

    /** @var callable|null function(bool $connected) */
    public $onStatus = null;
    /** @var callable|null function(string $token, mixed $value, string $line) */
    public $onPublish = null;
    /** @var callable|null function(string $msg) */
    public $onLog = null;
    /**
     * Meldet, bevor die Brücke wegen eines Problems trennt.
     *   overload: Der Tesira kam nicht mit; $cmd = Befehl, der trotz lebender Leitung ohne Antwort blieb
     *   lost:     Verbindung weg, ohne dass die Brücke schuld ist (Neustart, neue Konfiguration, Netz)
     * @var callable|null function(string $reason, string|null $cmd)
     */
    public $onTrouble = null;

    public function __construct($host, $port = 23)
    {
        $this->host = $host;
        $this->port = (int)$port;
    }

    public function isReady()
    {
        return $this->ready;
    }

    public function getHost()
    {
        return $this->host === '' ? '' : $this->host . ':' . $this->port;
    }

    public function isConfigured()
    {
        return $this->host !== '';
    }

    /** Neues Ziel setzen (z. B. nach Änderung in den Einstellungen). */
    public function setTarget($host, $port)
    {
        $host = (string)$host;
        $port = (int)$port;
        if ($host === $this->host && $port === $this->port) {
            return false;
        }
        $this->log('Neues Ziel: ' . ($host === '' ? '(keins)' : "$host:$port"));
        $this->disconnect();
        $this->host = $host;
        $this->port = $port;
        $this->reconnectNow();
        return true;
    }

    /** Stream für stream_select (oder null, wenn nicht verbunden). */
    public function getStream()
    {
        return $this->stream;
    }

    public function wantsWrite()
    {
        return $this->connecting;
    }

    /** Verbindung sofort neu aufbauen, alle Abos werden dabei neu angemeldet. */
    public function reconnectNow()
    {
        if ($this->stream) {
            $this->disconnect();
        }
        $this->failures = 0;
        $this->nextConnectAt = 0;
    }

    /**
     * Abfrage oder Abo einreihen. Callback: function(bool $ok, mixed $value, string $line)
     */
    public function send($cmd, $callback = null, $low = false)
    {
        $cmd = $this->accept($cmd, $callback);
        if ($cmd === null) {
            return;
        }
        if ($low) {
            $this->lowQueue[$cmd] = [$cmd, $callback];
        } else {
            $this->queue[] = [$cmd, $callback];
        }
        $this->pump();
    }

    /**
     * Bedienbefehl: kommt vor allen Abfragen dran. Wartet noch ein älterer Befehl mit demselben
     * $key (derselbe Fader), ersetzt der neue ihn: Beim Ziehen zählt nur der letzte Wert.
     * Ohne $key (Preset, Konsole) bleibt die Reihenfolge rundum erhalten.
     */
    public function control($cmd, $callback = null, $key = null)
    {
        $cmd = $this->accept($cmd, $callback);
        if ($cmd === null) {
            return;
        }
        for ($i = count($this->urgent) - 1; $key !== null && $i >= 0 && $this->urgent[$i][2] !== null; $i--) {
            if ($this->urgent[$i][2] === $key) {
                $old = $this->urgent[$i][1];
                $this->urgent[$i] = [$cmd, $callback, $key];
                if ($old) {
                    call_user_func($old, true, null, '+OK (durch neueren Wert ersetzt)');
                }
                return;
            }
        }
        $this->urgent[] = [$cmd, $callback, $key];
        $this->pump();
    }

    /** Bereinigter Befehl, oder null (leer oder nicht verbunden; der Callback erfährt es sofort). */
    private function accept($cmd, $callback)
    {
        $cmd = trim(preg_replace('/[\x00-\x1f\x7f]/', ' ', $cmd));
        if ($cmd !== '' && $this->ready) {
            return $cmd;
        }
        if ($callback) {
            call_user_func($callback, false, null, $cmd === '' ? 'leerer Befehl' : 'nicht verbunden');
        }
        return null;
    }

    /** Wartet der Befehl noch mit niedriger Priorität, kommt er nach vorn. */
    public function promote($cmd)
    {
        if (!isset($this->lowQueue[$cmd])) {
            return;
        }
        $this->queue[] = $this->lowQueue[$cmd];
        unset($this->lowQueue[$cmd]);
        $this->pump();
    }

    /** Wird regelmäßig aufgerufen: Verbindungsaufbau, Timeouts, Keepalive. */
    public function tick()
    {
        $now = microtime(true);

        if ($this->host === '') {
            return;
        }
        if (!$this->stream && $now >= $this->nextConnectAt) {
            $this->connect();
            return;
        }
        if ($this->connecting && $now - $this->connectStartedAt > 5) {
            $this->connectFailed('Zeitüberschreitung');
            return;
        }
        // Falls keine Willkommensmeldung kommt, trotzdem nach 3 s loslegen.
        if ($this->stream && !$this->connecting && !$this->ready && $now - $this->connectStartedAt > 3) {
            $this->markReady();
        }
        if ($this->inFlight && $now - $this->inFlight[2] > $this->commandTimeout) {
            list($cmd, , $sentAt) = $this->inFlight;
            $this->log('Keine Antwort auf: ' . $cmd);
            // Kam seit dem Senden etwas an (Echo, Meter), lebt die Leitung und der Befehl hängt.
            // Sonst ist vermutlich das Netz weg, daran ist der Befehl nicht schuld.
            $alive = $this->lastActivity > $sentAt;
            $this->trouble($alive || $this->isSettling() ? 'overload' : 'lost', $alive ? $cmd : null);
            $this->disconnect();
            return;
        }
        if ($this->ready && $this->isIdle() && $now - $this->lastActivity > $this->keepAliveInterval) {
            $this->send('DEVICE get version');
        }
    }

    private function isIdle()
    {
        return !$this->inFlight && !$this->urgent && !$this->queue && !$this->lowQueue;
    }

    private function isSettling()
    {
        return microtime(true) - $this->readyAt < $this->settleTime;
    }

    private function trouble($reason, $cmd)
    {
        if ($this->onTrouble) {
            call_user_func($this->onTrouble, $reason, $cmd);
        }
    }

    /** Socket ist beschreibbar (nur während des Verbindungsaufbaus relevant). */
    public function handleWritable()
    {
        if (!$this->connecting) {
            return;
        }
        // Bei nicht blockierendem connect: Fehler erkennen
        $name = @stream_socket_get_name($this->stream, true);
        if ($name === false) {
            $this->connectFailed('');
            return;
        }
        $this->connecting = false;
        $this->lastActivity = microtime(true);
    }

    public function handleReadable()
    {
        $data = @fread($this->stream, 65536);
        if ($data === '' || $data === false) {
            if (feof($this->stream)) {
                if (!$this->ready) {
                    $this->connectFailed('Tesira hat vor der Begrüßung getrennt');
                    return;
                }
                $this->log('Verbindung vom Tesira geschlossen');
                $this->trouble($this->isIdle() && !$this->isSettling() ? 'lost' : 'overload', null);
                $this->disconnect();
            }
            return;
        }
        $this->lastActivity = microtime(true);
        $data = $this->handleTelnet($data);
        $this->buffer .= $data;

        while (($pos = strpos($this->buffer, "\n")) !== false) {
            $line = rtrim(substr($this->buffer, 0, $pos), "\r");
            $this->buffer = substr($this->buffer, $pos + 1);
            $this->handleLine($line);
        }
        if (strlen($this->buffer) > 1048576) {
            $this->buffer = '';
        }
    }

    /** Nur den ersten Fehlversuch protokollieren; der Abstand der Versuche wächst. */
    private function connectFailed($why)
    {
        if ($this->failures === 0) {
            $this->log('Verbindung zu ' . $this->getHost() . ' fehlgeschlagen' . ($why === '' ? '' : ": $why")
                . ' (weitere Versuche ohne Meldung)');
        }
        $this->disconnect();
        $this->failures++;
        $this->nextConnectAt = microtime(true) + min($this->reconnectMax, $this->reconnectDelay * $this->failures);
    }

    private function connect()
    {
        $this->connectStartedAt = microtime(true);
        $errno = 0;
        $errstr = '';
        $s = @stream_socket_client(
            'tcp://' . (strpos($this->host, ':') === false ? $this->host : "[$this->host]") . ':' . $this->port,
            $errno,
            $errstr,
            0,
            STREAM_CLIENT_CONNECT | STREAM_CLIENT_ASYNC_CONNECT
        );
        if (!$s) {
            $this->connectFailed($errstr);
            return;
        }
        stream_set_blocking($s, false);
        $this->stream = $s;
        $this->connecting = true;
        $this->ready = false;
        $this->buffer = $this->telnetRest = '';
    }

    public function disconnect()
    {
        if ($this->stream) {
            @fclose($this->stream);
        }
        $wasReady = $this->ready;
        $this->stream = null;
        $this->connecting = false;
        $this->ready = false;
        $this->buffer = '';
        $this->nextConnectAt = microtime(true) + $this->reconnectDelay;

        // offene Befehle mit Fehler beenden
        $pending = array_merge($this->inFlight ? [$this->inFlight] : [], $this->urgent, $this->queue, array_values($this->lowQueue));
        $this->urgent = $this->queue = $this->lowQueue = [];
        $this->inFlight = null;
        foreach ($pending as $p) {
            if ($p[1]) {
                call_user_func($p[1], false, null, 'nicht verbunden');
            }
        }
        if ($wasReady && $this->onStatus) {
            call_user_func($this->onStatus, false);
        }
    }

    /** Entfernt Telnet-Steuersequenzen und beantwortet Optionsanfragen. */
    private function handleTelnet($data)
    {
        $data = $this->telnetRest . $data;
        $this->telnetRest = '';
        if (strpos($data, chr(self::IAC)) === false) {
            return $data;
        }
        $out = '';
        $reply = '';
        $len = strlen($data);
        for ($i = 0; $i < $len; $i++) {
            $c = ord($data[$i]);
            if ($c !== self::IAC) {
                $out .= $data[$i];
                continue;
            }
            $cmd = ($i + 1 < $len) ? ord($data[$i + 1]) : null;
            $negotiation = $cmd !== null && $cmd >= self::WILL && $cmd <= self::DONT;
            if ($cmd === null || ($negotiation && $i + 2 >= $len)) {
                $this->telnetRest = substr($data, $i);   // Rest kommt mit dem nächsten Paket
                break;
            }
            if ($cmd === self::IAC) {          // escaped 255
                $out .= chr(255);
                $i++;
            } elseif ($negotiation) {
                $opt = ord($data[$i + 2]);
                if ($cmd === self::DO_) {
                    $reply .= chr(self::IAC) . chr(self::WONT) . chr($opt);
                } elseif ($cmd === self::WILL) {
                    $reply .= chr(self::IAC) . chr(self::DONT) . chr($opt);
                }
                $i += 2;
            } elseif ($cmd === self::SB) {
                $end = strpos($data, chr(self::IAC) . chr(self::SE), $i);
                $i = ($end === false) ? $len : $end + 1;
            } else {
                $i++;
            }
        }
        if ($reply !== '' && $this->stream) {
            @fwrite($this->stream, $reply);
        }
        return $out;
    }

    private function handleLine($line)
    {
        $trim = trim($line);
        if ($trim === '') {
            return;
        }
        if (!$this->ready) {
            if (stripos($trim, 'Welcome') !== false) {
                $this->markReady();
            }
            return;
        }
        $first = $trim[0];
        if ($first === '!') {
            $this->handlePublish($trim);
            return;
        }
        if (strncmp($trim, '+OK', 3) === 0 || strncmp($trim, '-ERR', 4) === 0
            || strncmp($trim, '-CANNOT', 7) === 0 || strncmp($trim, '-GENERAL', 8) === 0) {
            $ok = ($first === '+');
            $cur = $this->inFlight;
            $this->inFlight = null;
            if ($cur && $cur[1]) {
                $value = $ok ? self::parseValue($trim) : null;
                call_user_func($cur[1], $ok, $value, $trim);
            }
            $this->pump();
            return;
        }
        // alles andere ist das Echo des gesendeten Befehls -> ignorieren
    }

    private function handlePublish($line)
    {
        if (!preg_match('/"publishToken"\s*:\s*"([^"]*)"/', $line, $m)) {
            return;
        }
        $value = self::parseValue($line);
        if ($this->onPublish) {
            call_user_func($this->onPublish, $m[1], $value, $line);
        }
    }

    private function markReady()
    {
        if ($this->ready) {
            return;
        }
        $this->ready = true;
        $this->readyAt = microtime(true);
        $this->failures = 0;
        $this->log('TTP bereit (' . $this->getHost() . ')');
        if ($this->onStatus) {
            call_user_func($this->onStatus, true);
        }
        $this->pump();
    }

    /** Nächsten Befehl senden, wenn gerade keiner offen ist. */
    private function pump()
    {
        if (!$this->ready || !$this->stream || $this->inFlight) {
            return;
        }
        if ($this->urgent) {
            $next = array_shift($this->urgent);
        } elseif ($this->queue) {
            $next = array_shift($this->queue);
        } elseif ($this->lowQueue) {
            $next = array_shift($this->lowQueue);
        } else {
            return;
        }
        $this->inFlight = [$next[0], $next[1], microtime(true)];
        $out = $next[0] . "\n";
        if (@fwrite($this->stream, $out) !== strlen($out)) {
            $this->disconnect();
        }
    }

    /**
     * Wert aus einer TTP-Antwort holen, z. B.
     *   +OK "value":-10.000000
     *   ! "publishToken":"t1" "value":true
     *   +OK "value":[-20.5 -30.1]
     *   +OK "value":{"schemaVersion":2 ...}  (wird als Text geliefert)
     */
    public static function parseValue($line)
    {
        $p = strpos($line, '"value":');
        if ($p === false) {
            return null;
        }
        $raw = trim(substr($line, $p + 8));
        if ($raw === '') {
            return null;
        }
        if ($raw === 'true') {
            return true;
        }
        if ($raw === 'false') {
            return false;
        }
        if (is_numeric($raw)) {
            return $raw + 0;
        }
        if ($raw[0] === '"') {
            $end = strrpos($raw, '"');
            return stripcslashes(substr($raw, 1, $end > 0 ? $end - 1 : null));
        }
        if ($raw[0] === '[') {
            $inner = trim($raw, '[] ');
            $parts = preg_split('/\s+/', $inner, -1, PREG_SPLIT_NO_EMPTY);
            $list = [];
            foreach ($parts as $part) {
                if ($part === 'true' || $part === 'false') {
                    $list[] = ($part === 'true');
                } elseif (is_numeric($part)) {
                    $list[] = $part + 0;
                } else {
                    $list[] = trim($part, '"');
                }
            }
            return $list;
        }
        return $raw;
    }

    private function log($msg)
    {
        if ($this->onLog) {
            call_user_func($this->onLog, $msg);
        }
    }
}
