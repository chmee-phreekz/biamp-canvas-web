<?php
/**
 * TesiraClient – hält eine dauerhafte TTP-Verbindung (Tesira Text Protocol)
 * per Telnet zum Tesira-Server. Nicht blockierend, wird aus der
 * Hauptschleife (stream_select) bedient.
 *
 * - beantwortet die Telnet-Optionsverhandlung (lehnt alles ab)
 * - schickt Befehle der Reihe nach ($maxInFlight gleichzeitig offen, Standard 1);
 *   Befehle mit niedriger Priorität (Vorab-Abos) gehen nur raus, wenn sonst nichts ansteht,
 *   und immer einzeln, damit der Tesira nicht überlastet wird. Antworten
 *   kommen in derselben Reihenfolge zurück (FIFO)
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
    private $queue = [];             // wartende Befehle: [cmd, callback]
    private $lowQueue = [];          // niedrige Priorität: cmd => [cmd, callback]
    private $inFlight = [];          // gesendet, Antwort offen: [cmd, callback, sentAt]
    private $nextConnectAt = 0;
    private $connectStartedAt = 0;
    private $lastActivity = 0;
    private $readyAt = 0;
    private $lastReplyAt = 0;

    public $commandTimeout = 5.0;
    public $reconnectDelay = 3.0;
    public $keepAliveInterval = 30.0;
    /** Befehle, die gleichzeitig unterwegs sein dürfen (TTP antwortet der Reihe nach) */
    public $maxInFlight = 1;

    /** @var callable|null function(bool $connected) */
    public $onStatus = null;
    /** @var callable|null function(string $token, mixed $value, string $line) */
    public $onPublish = null;
    /** @var callable|null function(string $msg) */
    public $onLog = null;
    /**
     * Meldet, bevor die Brücke wegen eines Problems trennt.
     * @var callable|null function(string $reason, string|null $cmd)  reason: timeout|closed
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
        $this->nextConnectAt = 0;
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

    /**
     * Befehl einreihen. Callback: function(bool $ok, mixed $value, string $line)
     */
    public function send($cmd, $callback = null, $low = false)
    {
        $cmd = str_replace(["\r", "\n"], ' ', trim($cmd));
        if ($cmd === '') {
            return;
        }
        if ($low) {
            $this->lowQueue[$cmd] = [$cmd, $callback];
        } else {
            $this->queue[] = [$cmd, $callback];
        }
        $this->pump();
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
            $this->log('Verbindungsaufbau Zeitüberschreitung');
            $this->disconnect();
            return;
        }
        // Falls keine Willkommensmeldung kommt, trotzdem nach 3 s loslegen.
        if ($this->stream && !$this->connecting && !$this->ready && $now - $this->connectStartedAt > 3) {
            $this->markReady();
        }
        // Zeitüberschreitung erst, wenn seit dem Senden UND seit der letzten Antwort nichts kam
        // (ein beschäftigter Tesira arbeitet eine lange Schlange langsam, aber stetig ab)
        if ($this->inFlight && $now - max($this->inFlight[0][2], $this->lastReplyAt) > $this->commandTimeout) {
            $cmd = $this->inFlight[0][0];
            $this->log('Keine Antwort auf: ' . $cmd . ' (' . count($this->inFlight) . ' offen)');
            if ($this->onTrouble) {
                call_user_func($this->onTrouble, 'timeout', $cmd);
            }
            $this->disconnect();
            return;
        }
        if ($this->ready && !$this->inFlight && empty($this->queue) && empty($this->lowQueue)
            && $now - $this->lastActivity > $this->keepAliveInterval) {
            $this->send('DEVICE get version');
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
            $this->log('Verbindung zu ' . $this->getHost() . ' fehlgeschlagen');
            $this->disconnect();
            return;
        }
        $this->connecting = false;
        $this->lastActivity = microtime(true);
        $this->log('TCP verbunden mit ' . $this->getHost());
    }

    public function handleReadable()
    {
        $data = @fread($this->stream, 65536);
        if ($data === '' || $data === false) {
            if (feof($this->stream)) {
                $this->log('Verbindung vom Tesira geschlossen');
                if ($this->ready && $this->onTrouble) {
                    call_user_func($this->onTrouble, 'closed', null);
                }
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

    private function connect()
    {
        $this->connectStartedAt = microtime(true);
        $errno = 0;
        $errstr = '';
        $s = @stream_socket_client(
            'tcp://' . $this->host . ':' . $this->port,
            $errno,
            $errstr,
            0,
            STREAM_CLIENT_CONNECT | STREAM_CLIENT_ASYNC_CONNECT
        );
        if (!$s) {
            $this->log("Verbindung zu {$this->getHost()} fehlgeschlagen: $errstr");
            $this->nextConnectAt = microtime(true) + $this->reconnectDelay;
            return;
        }
        stream_set_blocking($s, false);
        $this->stream = $s;
        $this->connecting = true;
        $this->ready = false;
        $this->buffer = '';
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
        $pending = array_merge($this->inFlight, $this->queue, array_values($this->lowQueue));
        $this->queue = [];
        $this->lowQueue = [];
        $this->inFlight = [];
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
            if ($cmd === null) {
                break;
            }
            if ($cmd === self::IAC) {          // escaped 255
                $out .= chr(255);
                $i++;
            } elseif ($cmd === self::DO_ || $cmd === self::DONT || $cmd === self::WILL || $cmd === self::WONT) {
                $opt = ($i + 2 < $len) ? ord($data[$i + 2]) : 0;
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
            $this->lastReplyAt = microtime(true);
            $cur = array_shift($this->inFlight);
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
        $this->log('TTP bereit (' . $this->getHost() . ')');
        if ($this->onStatus) {
            call_user_func($this->onStatus, true);
        }
        $this->pump();
    }

    private function pump()
    {
        if (!$this->ready || !$this->stream) {
            return;
        }
        $out = '';
        while ($this->queue && count($this->inFlight) < $this->maxInFlight) {
            $next = array_shift($this->queue);
            $next[2] = microtime(true);
            $this->inFlight[] = $next;
            $out .= $next[0] . "\n";
        }
        if (!$this->queue && !$this->inFlight && $this->lowQueue) {
            $next = reset($this->lowQueue);
            unset($this->lowQueue[$next[0]]);
            $next[2] = microtime(true);
            $this->inFlight[] = $next;
            $out .= $next[0] . "\n";
        }
        if ($out !== '' && @fwrite($this->stream, $out) === false) {
            $this->disconnect();
        }
    }

    /** Anzahl wartender + offener Befehle (für Statistik/Tests) */
    public function pendingCount()
    {
        return count($this->queue) + count($this->lowQueue) + count($this->inFlight);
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
