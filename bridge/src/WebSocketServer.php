<?php
/**
 * Minimaler WebSocket-Server (RFC 6455) ohne externe Bibliotheken.
 * Nur Textnachrichten, wird aus der Hauptschleife (stream_select) bedient.
 *
 * - nimmt Verbindungen nur von der eigenen Webseite an (Origin), sonst könnte jede
 *   beliebige Internetseite im Browser eines Nutzers den Tesira bedienen
 * - fragt regelmäßig nach (Ping) und trennt Geräte, die nicht mehr antworten
 */
class WebSocketServer
{
    const MAX_MESSAGE = 65536;       // größte Nachricht eines Browsers
    const MAX_BACKLOG = 4194304;     // so viel Ungesendetes je Browser, dann trennen
    const PING_INTERVAL = 30;
    const TIMEOUT = 90;              // s ohne Lebenszeichen
    const HANDSHAKE_TIMEOUT = 10;

    private $server;
    private $nextPing = 0;
    /** @var array<int, array> id => [stream, buffer, open, fragments, out, seen] */
    private $clients = [];
    private $nextId = 1;

    /** @var callable|null function(int $id) */
    public $onOpen = null;
    /** @var callable|null function(int $id, string $text) */
    public $onMessage = null;
    /** @var callable|null function(int $id) */
    public $onClose = null;

    public function __construct($address)
    {
        $errno = 0;
        $errstr = '';
        $this->server = @stream_socket_server('tcp://' . $address, $errno, $errstr);
        if (!$this->server) {
            throw new RuntimeException("WebSocket-Server auf $address nicht startbar: $errstr");
        }
        stream_set_blocking($this->server, false);
    }

    /** Alle Streams, die gelesen werden sollen. */
    public function getStreams()
    {
        $list = [$this->server];
        foreach ($this->clients as $c) {
            $list[] = $c['stream'];
        }
        return $list;
    }

    public function count()
    {
        $n = 0;
        foreach ($this->clients as $c) {
            if ($c['open']) {
                $n++;
            }
        }
        return $n;
    }

    /** Verarbeitet einen lesbaren Stream; false, wenn er nicht zu diesem Server gehört. */
    public function handleReadable($stream)
    {
        if ($stream === $this->server) {
            $conn = @stream_socket_accept($this->server, 0);
            if ($conn) {
                stream_set_blocking($conn, false);
                $id = $this->nextId++;
                $this->clients[$id] = [
                    'stream' => $conn, 'buffer' => '', 'open' => false,
                    'fragments' => '', 'out' => '', 'seen' => microtime(true),
                ];
            }
            return true;
        }
        foreach ($this->clients as $id => $c) {
            if ($c['stream'] === $stream) {
                $this->readClient($id);
                return true;
            }
        }
        return false;
    }

    public function send($id, $text)
    {
        if (!isset($this->clients[$id]) || !$this->clients[$id]['open']) {
            return;
        }
        $this->write($id, self::encodeFrame($text, 0x1));
    }

    public function broadcast($text)
    {
        $frame = self::encodeFrame($text, 0x1);
        foreach ($this->clients as $id => $c) {
            if ($c['open']) {
                $this->write($id, $frame);
            }
        }
    }

    public function close($id)
    {
        if (!isset($this->clients[$id])) {
            return;
        }
        $wasOpen = $this->clients[$id]['open'];
        @fclose($this->clients[$id]['stream']);
        unset($this->clients[$id]);
        if ($wasOpen && $this->onClose) {
            call_user_func($this->onClose, $id);
        }
    }

    /** Regelmäßig aufrufen: Pings schicken, tote Verbindungen trennen. */
    public function tick()
    {
        $now = microtime(true);
        if ($now < $this->nextPing) {
            return;
        }
        $this->nextPing = $now + self::PING_INTERVAL;
        foreach ($this->clients as $id => $c) {
            if ($now - $c['seen'] > ($c['open'] ? self::TIMEOUT : self::HANDSHAKE_TIMEOUT)) {
                $this->close($id);
            } elseif ($c['open']) {
                $this->write($id, self::encodeFrame('', 0x9));
            }
        }
    }

    /** Streams mit ausstehenden Schreibdaten. */
    public function getWriteStreams()
    {
        $list = [];
        foreach ($this->clients as $c) {
            if ($c['out'] !== '') {
                $list[] = $c['stream'];
            }
        }
        return $list;
    }

    public function handleWritable($stream)
    {
        foreach ($this->clients as $id => $c) {
            if ($c['stream'] === $stream) {
                $this->flush($id);
                return;
            }
        }
    }

    private function write($id, $data)
    {
        $this->clients[$id]['out'] .= $data;
        // Langsamer Client (z. B. eingeschlafenes Tablet): nicht unbegrenzt puffern
        if (strlen($this->clients[$id]['out']) > self::MAX_BACKLOG) {
            $this->close($id);
            return;
        }
        $this->flush($id);
    }

    private function flush($id)
    {
        if (!isset($this->clients[$id])) {
            return;
        }
        $c = &$this->clients[$id];
        if ($c['out'] === '') {
            return;
        }
        $n = @fwrite($c['stream'], $c['out']);
        if ($n === false) {
            unset($c);
            $this->close($id);
            return;
        }
        $c['out'] = (string)substr($c['out'], $n);
        unset($c);
    }

    private function readClient($id)
    {
        $c = &$this->clients[$id];
        $data = @fread($c['stream'], 65536);
        if ($data === '' || $data === false) {
            if (feof($c['stream'])) {
                unset($c);
                $this->close($id);
            }
            return;
        }
        $c['buffer'] .= $data;
        $c['seen'] = microtime(true);

        if (!$c['open']) {
            $end = strpos($c['buffer'], "\r\n\r\n");
            if ($end === false) {
                if (strlen($c['buffer']) > 16384) {
                    unset($c);
                    $this->close($id);
                }
                return;
            }
            $head = substr($c['buffer'], 0, $end);
            $c['buffer'] = (string)substr($c['buffer'], $end + 4);
            $isWs = preg_match('/^Sec-WebSocket-Key:\s*(\S+)/mi', $head, $m);
            if (!$isWs || !self::originAllowed($head)) {
                @fwrite($c['stream'], 'HTTP/1.1 ' . ($isWs ? '403 Forbidden' : '400 Bad Request') . "\r\nContent-Length: 0\r\n\r\n");
                unset($c);
                $this->close($id);
                return;
            }
            $accept = base64_encode(sha1($m[1] . '258EAFA5-E914-47DA-95CA-C5AB0DC85B11', true));
            $c['out'] .= "HTTP/1.1 101 Switching Protocols\r\n"
                . "Upgrade: websocket\r\nConnection: Upgrade\r\n"
                . "Sec-WebSocket-Accept: $accept\r\n\r\n";
            $c['open'] = true;
            unset($c);
            $this->flush($id);
            if ($this->onOpen) {
                call_user_func($this->onOpen, $id);
            }
            if (!isset($this->clients[$id])) {
                return;
            }
            $c = &$this->clients[$id];
        }

        // Frames auswerten
        while (isset($this->clients[$id])) {
            $frame = self::decodeFrame($c['buffer']);
            if ($frame === null) {
                break;
            }
            if ($frame === false) {
                unset($c);
                $this->close($id);
                return;
            }
            list($fin, $opcode, $payload) = $frame;
            if ($opcode === 0x8) {               // close
                $this->write($id, self::encodeFrame('', 0x8));
                unset($c);
                $this->close($id);
                return;
            } elseif ($opcode === 0x9) {         // ping
                $this->write($id, self::encodeFrame($payload, 0xA));
            } elseif ($opcode === 0x1 || $opcode === 0x0 || $opcode === 0x2) {
                $c['fragments'] .= $payload;
                if (strlen($c['fragments']) > self::MAX_MESSAGE) {
                    unset($c);
                    $this->close($id);
                    return;
                }
                if ($fin) {
                    $text = $c['fragments'];
                    $c['fragments'] = '';
                    if ($this->onMessage) {
                        call_user_func($this->onMessage, $id, $text);
                    }
                }
            }
        }
        unset($c);
    }

    /**
     * Kommt die Anfrage von einer Seite dieses Servers? Verglichen wird nur der Rechnername,
     * damit Reverse-Proxys mit anderem Port gehen. Ohne Origin (kein Browser) erlaubt.
     */
    private static function originAllowed($head)
    {
        if (!preg_match('/^Origin:\s*(\S+)/mi', $head, $m)) {
            return true;
        }
        preg_match_all('/^(?:X-Forwarded-)?Host:\s*(.+?)\s*$/mi', $head, $h);
        return RequestGuard::sameHost($m[1], explode(',', implode(',', $h[1])));
    }

    /**
     * Liefert [fin, opcode, payload], null (unvollständig) oder false (Fehler)
     * und kürzt den Puffer um den gelesenen Frame.
     */
    private static function decodeFrame(&$buf)
    {
        $len = strlen($buf);
        if ($len < 2) {
            return null;
        }
        $b0 = ord($buf[0]);
        $b1 = ord($buf[1]);
        $fin = ($b0 & 0x80) !== 0;
        $opcode = $b0 & 0x0F;
        $masked = ($b1 & 0x80) !== 0;
        $plen = $b1 & 0x7F;
        $off = 2;
        if ($plen === 126) {
            if ($len < 4) {
                return null;
            }
            $plen = unpack('n', substr($buf, 2, 2))[1];
            $off = 4;
        } elseif ($plen === 127) {
            if ($len < 10) {
                return null;
            }
            $plen = unpack('J', substr($buf, 2, 8))[1];
            $off = 10;
        }
        // Browser maskieren immer (RFC 6455, 5.1); 64-Bit-Längen können negativ ankommen
        if (!$masked || $plen < 0 || $plen > self::MAX_MESSAGE) {
            return false;
        }
        if ($len < $off + 4 + $plen) {
            return null;
        }
        $payload = substr($buf, $off + 4, $plen) ^ str_repeat(substr($buf, $off, 4), intdiv($plen, 4) + 1);
        $buf = (string)substr($buf, $off + 4 + $plen);
        return [$fin, $opcode, $payload];
    }

    private static function encodeFrame($payload, $opcode)
    {
        $len = strlen($payload);
        $head = chr(0x80 | $opcode);
        if ($len < 126) {
            $head .= chr($len);
        } elseif ($len < 65536) {
            $head .= chr(126) . pack('n', $len);
        } else {
            $head .= chr(127) . pack('J', $len);
        }
        return $head . $payload;
    }
}
