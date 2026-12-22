<?php
/**
 * Liest Tesira-Dateien (.tmf) und liefert die verbauten Module mit Instance Tag.
 *
 * Dateiaufbau (aus einer Beispieldatei ermittelt, nicht offiziell dokumentiert):
 *   "BSF", 128 Byte Kopf, dann LZMA: Eigenschaften (1 Byte), Wörterbuch (uint32),
 *   Größe (uint64, zählt den 128-Byte-Kopf mit), Daten.
 *   Inhalt: Objektstrom. Strings: 0B + Länge + Text, Versionsangabe: 12 00 10.
 *   DSP-Objekt:  13 + int32 ID, 00 10, uint16 Nummer, 00, 01 (00 und Nummer 0: ohne DSP-Zuordnung,
 *                vermutlich nicht verkabelt), String Instance Tag,
 *                … FFFFFFFF, int32 0, 12 00 10, int32 n, n × float, 12 00 10, 8 × 00,
 *                danach je Modultyp eigene Felder.
 *   Zeichenobjekt danach: 12 00 10, String Typ, int32 Nummer, int32, String, String Beschriftung.
 *   DSP-Objekte können mehrfach vorkommen; maßgeblich ist das, dem ein Zeichenobjekt folgt.
 */
require_once __DIR__ . '/Lzma.php';

class TesiraFile
{
    const VERSION = 2;
    const HEAD = 128;
    const MAX_SIZE = 67108864;
    const VER = "\x12\x00\x10";

    private $d;
    private $p;

    public static function parseFile($path)
    {
        $raw = @file_get_contents($path);
        if ($raw === false) {
            throw new RuntimeException(t('Datei nicht lesbar'));
        }
        return (new self())->parse($raw);
    }

    public static function unpackFile($raw)
    {
        if (strlen($raw) < self::HEAD + 18 || substr($raw, 0, 3) !== 'BSF') {
            throw new RuntimeException(t('Keine Tesira-Datei (.tmf)'));
        }
        $size = unpack('P', substr($raw, self::HEAD + 5, 8))[1] - self::HEAD;
        if ($size < 1 || $size > self::MAX_SIZE) {
            throw new RuntimeException(t('Unerwartete Größe in der Tesira-Datei'));
        }
        return Lzma::decode($raw, self::HEAD + 13, ord($raw[self::HEAD]), $size);
    }

    public function parse($raw)
    {
        $d = $this->d = self::unpackFile($raw);

        // Zeichenobjekte (Typ und Beschriftung) in Dateireihenfolge
        $draw = [];
        preg_match_all('/\x12\x00\x10\x0b[\x03-\x40]([A-Z][A-Za-z0-9]+)/s', $d, $m, PREG_OFFSET_CAPTURE);
        foreach ($m[1] as $k => $hit) {
            $this->p = $m[0][$k][1] + 3;
            $type = $this->str();
            if ($type === null || !preg_match('/^[A-Za-z][A-Za-z0-9]+$/', $type) || $type === 'Link') {
                continue;
            }
            $num = $this->int();
            $this->p += 4;
            $a = $this->str();
            $cap = $a === null ? null : $this->str();
            if ($cap !== null) {
                $draw[] = ['pos' => $m[0][$k][1], 'type' => $type, 'num' => $num, 'cap' => $cap];
            }
        }

        // DSP-Objekte mit Instance Tag
        $found = [];
        preg_match_all('/(?=\x13....\x00\x10..\x00[\x00\x01]\x0b[\x01-\x7f])/s', $d, $m, PREG_OFFSET_CAPTURE);
        $di = 0;
        $n = count($draw);
        foreach ($m[0] as $hit) {
            $pos = $hit[1];
            $this->p = $pos + 11;
            $tag = $this->str();
            if ($tag === null || $tag === '' || !preg_match('/^[\x20-\x7e\x80-\xff]+$/', $tag)) {
                continue;
            }
            while ($di < $n && $draw[$di]['pos'] < $this->p) {
                $di++;
            }
            if ($di >= $n) {
                break;
            }
            // Überschreibt frühere Treffer für dasselbe Zeichenobjekt: das letzte zählt
            $found[$di] = ['tag' => $tag, 'at' => $this->p, 'dsp' => $d[$pos + 10] === "\x01"];
        }

        $modules = [];
        foreach ($found as $i => $f) {
            $mod = [
                'tag' => $f['tag'],
                'type' => $draw[$i]['type'],
                'label' => trim(preg_replace('/\s+/', ' ', $draw[$i]['cap'])),
            ];
            if (!$f['dsp']) {
                $mod['unassigned'] = true;
            }
            $detail = $this->detail($mod['type'], $f['at']);
            $modules[] = $detail ? $mod + $detail : $mod;
        }
        return ['parser' => self::VERSION, 'modules' => $modules];
    }

    /** Kanäle, Quellen usw. je Modultyp; null, wenn der Aufbau nicht passt. */
    private function detail($type, $at)
    {
        $this->p = $at;
        // Nur AEC-Eingänge tragen hier eine Zahl statt FFFFFFFF
        $mark = $type === 'AecInput' ? substr($this->d, $at + 8, 4) : "\xff\xff\xff\xff";
        if (substr($this->d, $at + 8, 8) !== $mark . "\0\0\0\0" || substr($this->d, $at + 16, 3) !== self::VER) {
            return null;
        }
        $this->p = $at + 19;
        $k = $this->int();
        if ($k < 0 || $k > 1024) {
            return null;
        }
        $this->p += 4 * $k;
        if (!$this->ver()) {
            return null;
        }
        $this->p += 8;
        try {
            switch ($type) {
                case 'Level':
                    return $this->level();
                case 'AudioMeter':
                    return $this->meter();
                case 'SourceSelector':
                    return $this->selector();
                case 'Mixer':
                    return $this->mixer();
                case 'Router':
                    return $this->router();
                case 'PresetButton':
                    return $this->presets();
                case 'Mute':
                    return $this->switches(5);
                case 'Invert':
                    return $this->switches(4);
                case 'SignalPrstMeter':
                    return $this->signalMeter();
                case 'Crossover':
                case 'ParametricEQ':
                case 'GraphicEQ':
                case 'FeedbackSuppressor':
                case 'AllPassFilter':
                    $this->p++;
                    return ['bands' => $this->count()];
                case 'PassFilter':
                case 'ShelfFilter':
                    return $this->filter($type);
                case 'Delay':
                    $this->p += 13;              // …, Einheit, Wert, …, dann die maximale Verzögerung in ms
                    $max = $this->int();
                    $this->need($max >= 1 && $max <= 10000);
                    return ['max' => $max];
                case 'AecInput':
                case 'Aec':
                    $this->p++;
                    return ['channels' => $this->numbered($this->count())];
            }
        } catch (UnexpectedValueException $e) {
            return null;
        }
        return null;
    }

    private function level()
    {
        $this->p++;
        $stereo = $this->byte() === 1;   // Kanäle gekoppelt, bedient wird nur Kanal 1
        $this->p += 2;
        $n = $this->count();
        $ch = [];
        $min = $max = null;
        for ($i = 0; $i < $n; $i++) {
            $this->need($this->ver());
            $this->p += 5;               // Mute, Pegel
            $hi = $this->float();
            $lo = $this->float();
            $this->p += 8;
            $ch[] = $this->label();
            $this->need($lo >= -100 && $hi <= 12 && $lo < $hi);
            $min = $min === null ? $lo : min($min, $lo);
            $max = $max === null ? $hi : max($max, $hi);
        }
        return ['stereo' => $stereo, 'channels' => $ch, 'min' => $min, 'max' => $max];
    }

    private function meter()
    {
        $this->p += 5;
        $n = $this->count();
        $ch = [];
        for ($i = 0; $i < $n; $i++) {
            $this->need($this->ver());
            $this->p += 6;
            $ch[] = $this->label();
        }
        return ['channels' => $ch];
    }

    private function selector()
    {
        $this->p++;
        $stereo = $this->byte() === 1;
        $this->p++;
        $n = $this->count();
        $src = [];
        for ($i = 0; $i < $n; $i++) {
            $this->need($this->ver());
            $this->p += 5;               // Pegel, ausgewählt
            $src[] = $this->label();
            $this->p += 9;               // Mute, Maximum, Minimum
        }
        return ['stereo' => $stereo, 'sources' => $src];
    }

    private function mixer()
    {
        $this->p++;
        $in = $this->count();
        $out = $this->count();
        $names = [];
        for ($i = 0; $i < $in + $out; $i++) {
            $this->need($this->ver());
            $this->p += 13;              // Mute, Pegel, Minimum, Maximum
            $names[] = $this->label();
        }
        // Standard Mixer: Größe wiederholt sich vor den Kreuzungspunkten.
        // Gain-Sharing-Automixer: 00, int32, float, dann die Größe. Gating-Automixer: 11 Byte,
        // dann die Größe. Sonst Matrix Mixer.
        $q = $this->p;
        $size = pack('VV', $in, $out);
        if (substr($this->d, $q, 8) === $size) {
            $kind = 'standard';
        } elseif (substr($this->d, $q + 9, 8) === $size) {
            $kind = 'auto';
        } elseif ($out === 1 && substr($this->d, $q + 11, 8) === $size) {
            $kind = 'gating';
        } else {
            $kind = 'matrix';
        }
        return ['mixer' => $kind, 'inputs' => array_slice($names, 0, $in), 'outputs' => array_slice($names, $in)];
    }

    /** Mute- und Invert-Block: $skip Byte Kopf, Anzahl, je Kanal: Zustand, Name */
    private function switches($skip)
    {
        $this->p += $skip;
        $n = $this->count();
        $ch = [];
        for ($i = 0; $i < $n; $i++) {
            $this->need($this->ver());
            $this->p++;
            $ch[] = $this->label();
        }
        return ['channels' => $ch];
    }

    private function signalMeter()
    {
        $this->p++;
        $n = $this->count();
        $ch = [];
        for ($i = 0; $i < $n; $i++) {
            $this->need($this->ver());
            $this->p += 4;               // Schwelle
            $ch[] = $this->label();
            $this->p += 9;               // Verzögerungen, Invert
        }
        return ['channels' => $ch];
    }

    /** Hoch-/Tiefpass und Shelf: Anzahl Kanäle, …, Bypass, Frequenz, …, Art (1 = High) */
    private function filter($type)
    {
        $this->p++;
        $this->count();
        if ($type === 'PassFilter') {
            $this->p += 4;
        }
        $this->need($this->ver());
        $this->p += $type === 'PassFilter' ? 5 : 9;   // Bypass, Frequenz, Gain
        $high = $this->int();
        $this->need($high === 0 || $high === 1);
        return ['high' => $high === 1];
    }

    private function numbered($n)
    {
        return array_map('strval', range(1, $n));
    }

    private function router()
    {
        $this->p++;
        $in = $this->count();
        $out = $this->count();
        $names = [];
        for ($i = 0; $i < $in + $out; $i++) {
            $names[] = $this->label();
        }
        return ['inputs' => array_slice($names, 0, $in), 'outputs' => array_slice($names, $in)];
    }

    private function presets()
    {
        $this->p++;
        $n = $this->count();
        $list = [];
        for ($i = 0; $i < $n; $i++) {
            $this->need($this->ver());
            $id = $this->int();
            $list[] = ['id' => $id, 'name' => $this->label()];
        }
        return ['presets' => $list];
    }

    /* ---------- Lesehilfen ---------- */

    private function need($ok)
    {
        if (!$ok) {
            throw new UnexpectedValueException('Unerwarteter Aufbau');
        }
    }

    private function ver()
    {
        $ok = substr($this->d, $this->p, 3) === self::VER;
        $this->p += 3;
        return $ok;
    }

    private function byte()
    {
        return ord(substr($this->d, $this->p++, 1));
    }

    private function int()
    {
        $s = substr($this->d, $this->p, 4);
        $this->p += 4;
        return strlen($s) === 4 ? unpack('l', $s)[1] : 0;
    }

    private function float()
    {
        $s = substr($this->d, $this->p, 4);
        $this->p += 4;
        return strlen($s) === 4 ? unpack('g', $s)[1] : 0.0;
    }

    private function count()
    {
        $n = $this->int();
        $this->need($n > 0 && $n <= 256);
        return $n;
    }

    /** String oder null. Länge wie in .NET: 7 Bit je Byte. */
    private function str()
    {
        if (substr($this->d, $this->p, 1) !== "\x0b") {
            return null;
        }
        $this->p++;
        $len = 0;
        $shift = 0;
        do {
            $b = $this->byte();
            $len |= ($b & 0x7f) << $shift;
            $shift += 7;
        } while ($b & 0x80 && $shift < 28);
        $s = (string)substr($this->d, $this->p, $len);
        $this->p += $len;
        return $s;
    }

    private function label()
    {
        $s = $this->str();
        $this->need($s !== null);
        return preg_match('//u', $s) ? $s : mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
    }
}
