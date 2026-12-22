<?php
/**
 * Liest Biamp-Canvas-Dateien (.bcv) und liefert die Views mit ihren
 * Steuerelementen als Array (für JSON).
 *
 * Dateiaufbau (aus Beispieldateien ermittelt, nicht offiziell dokumentiert):
 *   1 Byte 0xA1, uint32 LE entpackte Größe, danach zlib-Daten.
 *   Inhalt ist eine MFC-Serialisierung (CArchive). Jedes Steuerelement beginnt mit
 *   einer Klassenangabe (neu: FFFF + Schema + Name, bekannt: 0x8000|Index),
 *   gefolgt von 82 39 31 31, Name und Rechteck (4 × int32: links, oben, rechts, unten).
 *   Views: [Name][uint16 ID][uint16 Anzahl Objekte][4 Byte], danach die Objekte.
 */
class CanvasParser
{
    const VERSION = 3;

    const MARK = "\x82\x39\x31\x31";

    private static $types = [
        'CCtrlFaderOb'        => 'fader',
        'CCtrlToggleButtonOb' => 'toggle',
        'CCtrlButtonOb'       => 'button',
        'CCtrlEditOb'         => 'edit',
        'CCtrlEditSpinOb'     => 'editspin',
        'CCtrlMeterOb'        => 'meter',
        'CCtrlStaticOb'       => 'static',
        'CCtrlFrameOb'        => 'frame',
        'CCtrlPagerOb'        => 'pager',
        'CCtrlGridOb'         => 'grid',
        'CCtrlLEDOb'          => 'lamp',
        'CCtrlGraphOb'        => 'graph',
    ];

    /**
     * Attribut-Codes aus der Datei => TTP-Attribut. Der Blocktyp steht ebenfalls im Objekt
     * (202 Standard Mixer, 503 4-Way Crossover …); Ausnahmen je Blocktyp in attribute().
     */
    private static $attrCodes = [
        200  => 'inputLevel',
        201  => 'outputLevel',
        202  => 'inputMute',
        203  => 'outputMute',
        307  => 'bypass',
        312  => 'synchronize',
        401  => 'threshold',
        405  => 'responseTime',
        418  => 'gainReduction',
        500  => 'mute',
        600  => 'level',
        601  => 'delay',
        700  => 'invert',
        701  => 'gain',
        702  => 'phantomPower',
        708  => 'peak',
        2000 => 'sourceSelection',
        2001 => 'sourceLevel',
        65291 => 'mute',            // gekoppelte Kanäle (Stereo)
        65292 => 'level',
    ];

    /** Attribute ohne Subscription im TTP: werden regelmäßig abgefragt ("poll"). */
    private static $pollAttrs = ['bypass', 'synchronize', 'threshold', 'responseTime', 'delay', 'gain', 'outputInvert'];

    /** Kurven-Objekte: Blocktyp => Art; Filter nach Beschriftung (Low/High) */
    private static $graphTypes = [
        301 => 'peq', 302 => 'geq', 303 => 'fbs', 401 => 'hp', 402 => 'lp', 403 => 'highshelf', 404 => 'lowshelf',
        405 => 'allpass', 501 => 'xover', 502 => 'xover', 503 => 'xover',
    ];

    private $d;
    public $warnings = [];

    public static function parseFile($path)
    {
        $raw = @file_get_contents($path);
        if ($raw === false) {
            throw new RuntimeException(t('Datei nicht lesbar'));
        }
        return (new self())->parse($raw);
    }

    public function parse($raw)
    {
        if (strlen($raw) < 6 || ord($raw[0]) !== 0xA1) {
            throw new RuntimeException(t('Keine Biamp-Canvas-Datei (.bcv)'));
        }
        $size = unpack('V', substr($raw, 1, 4))[1];
        $d = @gzuncompress(substr($raw, 5));
        if ($d === false) {
            throw new RuntimeException(t('Datei konnte nicht entpackt werden'));
        }
        if (strlen($d) !== $size) {
            $this->warnings[] = 'Unerwartete Dateigröße';
        }
        $this->d = $d;

        $objects = $this->scanObjects();
        $views = $this->findViews($objects);
        $result = [
            'width' => 1920,
            'height' => 1080,
            'background' => $this->findBackground(),
            'views' => [],
            'warnings' => &$this->warnings,
        ];

        $count = count($objects);
        foreach ($views as $v) {
            $list = [];
            foreach ($objects as $i => $o) {
                if ($o['pos'] > $v['pos'] && $o['pos'] < $v['end'] && isset(self::$types[$o['class']])) {
                    $next = ($i + 1 < $count) ? $objects[$i + 1]['pos'] : strlen($d);
                    $parsed = $this->parseObject($o, substr($d, $o['pos'], $next - $o['pos']));
                    if ($parsed) {
                        $list[] = $parsed;
                    }
                }
            }
            if (count($list) !== $v['count']) {
                $this->warnings[] = "View {$v['name']}: " . count($list) . " von {$v['count']} Objekten gelesen";
            }
            // Größe aus dem größten Rahmen übernehmen
            foreach ($list as $o) {
                if ($o['t'] === 'frame' && $o['x'] === 0 && $o['y'] === 0) {
                    $result['width'] = max($result['width'], $o['w']);
                    $result['height'] = max($result['height'], $o['h']);
                }
            }
            // Seite ohne Rahmen, die über die Fläche hinausreicht: eigene Größe
            $view = ['id' => $v['id'], 'name' => $v['name']];
            $right = $bottom = 0;
            foreach ($list as $o) {
                $right = max($right, $o['x'] + $o['w']);
                $bottom = max($bottom, $o['y'] + $o['h']);
            }
            if ($right > $result['width'] || $bottom > $result['height']) {
                $view['width'] = max($result['width'], $right + 20);
                $view['height'] = max($result['height'], $bottom + 20);
            }
            $result['views'][] = $view + ['objects' => $list];
        }
        unset($result['warnings']);
        $result['warnings'] = $this->warnings;
        return $result;
    }

    /** Findet alle Objekte samt Klassenname über die MFC-Klassentabelle. */
    private function scanObjects()
    {
        $d = $this->d;
        $items = [];
        preg_match_all('/\xff\xff..(..)(C[A-Za-z]+Ob)\x82911/s', $d, $m, PREG_OFFSET_CAPTURE);
        foreach ($m[2] as $k => $hit) {
            $items[] = ['pos' => $m[0][$k][1], 'new' => $hit[0], 'body' => $hit[1] + strlen($hit[0]) + 4];
        }
        $off = 0;
        while (preg_match('/(?<!\xff)[\x00-\xff][\x80-\xfe]\x82911/s', $d, $mm, PREG_OFFSET_CAPTURE, $off)) {
            $p = $mm[0][1];
            $items[] = ['pos' => $p, 'ref' => unpack('v', substr($d, $p, 2))[1] & 0x7fff, 'body' => $p + 6];
            $off = $p + 6;
        }
        usort($items, function ($a, $b) {
            return $a['pos'] - $b['pos'];
        });

        $classes = [];
        $idx = 1;
        $objects = [];
        foreach ($items as $it) {
            if (isset($it['new'])) {
                $classes[$idx++] = $it['new'];
                $idx++;
                $class = $it['new'];
            } else {
                $class = isset($classes[$it['ref']]) ? $classes[$it['ref']] : null;
                $idx++;
            }
            if ($class === null) {
                continue;
            }
            $b = $it['body'];
            $len = ord($d[$b]);
            $name = substr($d, $b + 1, $len);
            $r = unpack('l4', substr($d, $b + 1 + $len, 16));
            $objects[] = [
                'pos' => $it['pos'], 'class' => $class, 'name' => self::text($name),
                'rect' => [$r[1], $r[2], $r[3], $r[4]], 'after' => $b + 1 + $len + 16,
            ];
        }
        return $objects;
    }

    /** View-Köpfe anhand der Seitenliste des ersten Pagers finden. */
    private function findViews(array $objects)
    {
        $d = $this->d;
        $pages = [];
        foreach ($objects as $o) {
            if ($o['class'] === 'CCtrlPagerOb') {
                $pages = $this->pagerPages(substr($d, $o['pos'], 4000));
                break;
            }
        }
        $views = [];
        foreach ($pages as $p) {
            $needle = chr(strlen($p['raw'])) . $p['raw'] . pack('v', $p['id']);
            $off = 0;
            while (($pos = strpos($d, $needle, $off)) !== false) {
                $off = $pos + 1;
                if ($pos >= 4 && substr($d, $pos - 4, 4) === self::MARK) {
                    continue; // Eintrag einer Pager-Liste
                }
                $count = unpack('v', substr($d, $pos + strlen($needle), 2))[1];
                $views[] = ['pos' => $pos, 'id' => $p['id'], 'name' => $p['name'], 'count' => $count];
                break;
            }
        }
        if (!$views) {
            // Fallback: alles als eine View
            $views[] = ['pos' => 0, 'id' => 1, 'name' => 'View', 'count' => -1];
        }
        usort($views, function ($a, $b) {
            return $a['pos'] - $b['pos'];
        });
        foreach ($views as $i => $v) {
            $views[$i]['end'] = isset($views[$i + 1]) ? $views[$i + 1]['pos'] : strlen($d);
        }
        // Die letzte View endet vor dem abschließenden HyperView-Objekt
        $hv = strrpos($d, 'CDaVinciHyperViewOb');
        if ($hv !== false && $views[count($views) - 1]['pos'] < $hv) {
            $views[count($views) - 1]['end'] = $hv;
        }
        return $views;
    }

    /** Seitenliste eines Pagers: (82 39 31 31)(len)(Name) 01 00 (uint16 ID) */
    private function pagerPages($seg)
    {
        $pages = [];
        if (preg_match_all('/\x82911([\x01-\x7f])/s', $seg, $m, PREG_OFFSET_CAPTURE)) {
            foreach ($m[1] as $hit) {
                $len = ord($hit[0]);
                $p = $hit[1] + 1;
                $name = substr($seg, $p, $len);
                $tail = substr($seg, $p + $len, 4);
                if (strlen($tail) === 4 && $tail[0] === "\x01" && $tail[1] === "\x00"
                    && preg_match('/^[\x20-\xff]+$/', $name)) {
                    $id = unpack('v', substr($tail, 2, 2))[1];
                    $pages[] = ['raw' => $name, 'name' => self::text($name), 'id' => $id];
                }
            }
        }
        return $pages;
    }

    private function findBackground()
    {
        $p = strrpos($this->d, 'CDaVinciHyperViewOb');
        if ($p !== false) {
            $c = substr($this->d, $p + strlen('CDaVinciHyperViewOb') + 4, 4);
            if (strlen($c) === 4 && $c[3] === "\x00") {
                return self::color($c);
            }
        }
        return '#2f0100';
    }

    private function parseObject(array $o, $seg)
    {
        $type = self::$types[$o['class']];
        list($l, $t, $r, $b) = $o['rect'];
        $obj = [
            't' => $type, 'n' => $o['name'],
            'x' => $l, 'y' => $t, 'w' => $r - $l, 'h' => $b - $t,
        ];

        // Schrift: 82 39 31 31, Höhe, Gewicht, kursiv, unterstr., Familie, Name
        if (!preg_match('/\x82911(.{4})(.{4})(.)(.)(.)([\x01-\x20])([\x20-\x7e]+)/s', $seg, $fm, PREG_OFFSET_CAPTURE)) {
            $this->warnings[] = "Keine Schrift bei {$o['name']}";
            return $obj;
        }
        $fontPos = $fm[0][1];
        $nameLen = ord($fm[6][0]);
        $fontName = substr($seg, $fm[7][1], $nameLen);
        $obj['font'] = [
            's' => abs(unpack('l', $fm[1][0])[1]),
            'b' => unpack('l', $fm[2][0])[1] >= 600,
            'i' => ord($fm[3][0]) !== 0,
            'f' => $fontName,
        ];

        // Beschriftung und Typname stehen direkt vor der Schrift
        list($caption, $typeName) = $this->captionBefore($seg, $fontPos);
        $obj['cap'] = $caption;

        // Farben vor der Beschriftung (Rahmen, Hilite, Schatten) …
        $pre = strpos($seg, "\x00\x00\x00\x00\x00\x00\x39\x40");
        $colors = [];
        if ($pre !== false && $pre < $fontPos) {
            $c = substr($seg, $pre + 8, 12);
            $colors['border'] = self::color(substr($c, 0, 4));
            $colors['hilite'] = self::color(substr($c, 4, 4));
            $colors['shadow'] = self::color(substr($c, 8, 4));
            // Schriftwinkel (Zehntelgrad oder Grad), z. B. 270 = senkrecht
            $angle = unpack('l', substr($seg, $pre + 24, 4))[1];
            if ($angle) {
                $obj['angle'] = $angle > 360 ? intdiv($angle, 10) : $angle;
            }
        }
        // … und danach (Text, Hintergrund, Daumen/weitere)
        $after = $fm[7][1] + $nameLen;
        $style = substr($seg, $after + 1, 3);
        $obj['style'] = strlen($style) === 3 ? ord($style[2]) : 0;
        $c = substr($seg, $after + 4, 12);
        $colors['text'] = self::color(substr($c, 0, 4));
        $colors['back'] = self::color(substr($c, 4, 4));
        $colors['thumb'] = self::color(substr($c, 8, 4));
        $obj['col'] = array_filter($colors);

        // DSP-Zuordnung: xx 80, int32, Länge, Instance Tag
        $dsp = $after + 4 + 12 + 4;
        if (strlen($seg) > $dsp + 7 && $seg[$dsp + 1] === "\x80") {
            $tagLen = ord($seg[$dsp + 6]);
            $tag = substr($seg, $dsp + 7, $tagLen);
            if ($tag !== '' && $type !== 'static' && $type !== 'frame' && $type !== 'pager') {
                $obj['tag'] = self::text($tag);
            }
            $dspBody = substr($seg, $dsp + 7 + $tagLen);
        } else {
            $dspBody = substr($seg, $after);
        }

        // Blocktyp: Marke, int32 Typ, Nullen, 48000 (Abtastrate)
        $block = 0;
        if (preg_match('/\x82911(..\x00\x00)\x00{29,37}\x80\xbb\x00\x00/s', $dspBody, $bm)) {
            $block = unpack('V', $bm[1])[1];
            $obj['block'] = $block;
        }

        // Kanal und Attribut-Code am Ende des Objekts; danach die Aktion (nur Taster)
        $code = 0;
        $action = 0;
        if (preg_match_all('/(.{4})(.{4})\xff{8}(..\x00\x00)\x82911\x82911/s', $seg, $em, PREG_SET_ORDER)) {
            $end = $em[count($em) - 1];
            $code = unpack('l', $end[1])[1];
            $ch = unpack('l', $end[2])[1];
            $action = unpack('V', $end[3])[1];
            if ($type !== 'graph' && $type !== 'button') {
                $obj['code'] = $code;
                if ($ch >= 0 && $ch < 1000) {
                    $obj['ch'] = $ch + 1;
                }
            }
        }
        if (isset($obj['tag']) && in_array($type, ['fader', 'edit', 'editspin', 'toggle', 'meter', 'lamp'], true)) {
            $this->attribute($obj, $code, $block);
        }

        switch ($type) {
            case 'fader':
            case 'edit':
            case 'editspin':
                $this->parseRange($obj, $dspBody);
                break;
            case 'button':
                $this->parseButton($obj, $seg, $action);
                break;
            case 'graph':
                $obj['eq'] = isset(self::$graphTypes[$block]) ? self::$graphTypes[$block] : '';
                break;
            case 'grid':
                if ($code !== 210 && $code !== 218) {
                    $this->parseGrid($obj, $dspBody);
                }
                if (!isset($obj['items'])) {
                    // Raster auf Mixer/Router: Kreuzungspunkte
                    $obj['t'] = 'matrix';
                    $this->parseMatrix($obj, $dspBody);
                } else {
                    $obj['attr'] = 'sourceSelection';
                }
                break;
            case 'pager':
                $obj['pages'] = array_map(function ($p) {
                    return ['name' => $p['name'], 'id' => $p['id']];
                }, $this->pagerPages($seg));
                break;
            case 'static':
                if ($obj['style'] === 3) {
                    $obj['t'] = 'group';
                }
                break;
        }
        if ($typeName !== '') {
            $obj['kind'] = $typeName;
        }
        return $obj;
    }

    /** Liest zwei Strings (Beschriftung, Typname), die direkt vor $pos enden. */
    private function captionBefore($seg, $pos)
    {
        $type = '';
        $q = $pos;
        for ($len = 1; $len < 64 && $pos - $len - 1 >= 0; $len++) {
            if (ord($seg[$pos - $len - 1]) === $len && self::printable(substr($seg, $pos - $len, $len))) {
                $type = substr($seg, $pos - $len, $len);
                $q = $pos - $len - 1;
                break;
            }
        }
        $cap = '';
        for ($len = 0; $len < 255 && $q - $len - 1 >= 0; $len++) {
            if (ord($seg[$q - $len - 1]) === $len && ($len === 0 || self::printable(substr($seg, $q - $len, $len)))) {
                $cap = substr($seg, $q - $len, $len);
                break;
            }
        }
        return [self::text($cap), self::text($type)];
    }

    /** TTP-Attribut eines Bedienelements; "na" = im Text Protocol nicht vorhanden oder unbekannt. */
    private function attribute(array &$obj, $code, $block)
    {
        $attr = isset(self::$attrCodes[$code]) ? self::$attrCodes[$code] : null;
        $crossover = $block >= 501 && $block <= 503;
        if ($crossover && $code === 700) {
            $attr = 'outputInvert';
        } elseif ($code === 607) {
            $attr = $block === 607 ? 'activeLED' : 'present';   // Peak Limiter / Signal Present Meter
        } elseif ($block === 606) {
            // Kompressor: Threshold und Ratio gibt es im TTP nicht, Bypass gilt für den ganzen Block
            $attr = $code === 307 ? 'bypass' : null;
        }
        if ($attr === null) {
            $obj['na'] = true;
            if ($block !== 606) {
                $this->warnings[] = "{$obj['tag']}: Attribut $code (Block $block) unbekannt";
            }
            return;
        }
        $obj['attr'] = $attr;
        if ($attr === 'bypass') {
            unset($obj['ch']);
        }
        if (in_array($attr, self::$pollAttrs, true)
            || (($crossover || $block === 201) && $code >= 200 && $code <= 203)) {
            $obj['poll'] = true;
        }
        if ($attr === 'gain') {
            $obj['step'] = 6;
        }
        if ($attr === 'gainReduction') {
            $obj['min'] = -30;   // Absenkung in dB
            $obj['max'] = 0;
        }
    }

    /**
     * Taster. Aktion 0x100F = Preset: ID vor dem Endblock, Name danach. Die ID in der Canvas-Datei
     * weicht von der im Tesira ab (Beispiel: 1000 statt 1001), deshalb gilt der Name.
     */
    private function parseButton(array &$obj, $seg, $action)
    {
        if ($action === 0x100F) {
            if (preg_match('/\xff{8}\x0f\x10\x00\x00\x82911\x82911(.)/s', $seg, $m, PREG_OFFSET_CAPTURE)) {
                $name = self::text(substr($seg, $m[1][1] + 1, ord($m[1][0])));
                if ($name !== '') {
                    $obj['presetName'] = $name;
                    if (!isset($obj['cap']) || $obj['cap'] === '' || $obj['cap'] === '?') {
                        $obj['cap'] = $name;
                    }
                }
            }
        } elseif (isset($obj['tag'])) {
            $obj['na'] = true;       // Command String senden, Feedback Suppressor zurücksetzen: nicht im TTP
        }
    }

    /** Minimum/Maximum (float) eines Faders oder Eingabefelds. */
    private function parseRange(array &$obj, $body)
    {
        // Zahlenfelder: Marke, int Nachkommastellen, float Minimum, float Maximum
        $p = strpos($body, self::MARK);
        if ($p !== false && $obj['t'] !== 'fader' && strlen($body) >= $p + 16) {
            $a = unpack('g', substr($body, $p + 8, 4))[1];
            $b = unpack('g', substr($body, $p + 12, 4))[1];
            if (unpack('V', substr($body, $p + 4, 4))[1] <= 6 && is_finite($a) && is_finite($b)
                && $a < $b && abs($a) < 1e6 && abs($b) < 1e6 && ($b - $a) > 0.01) {
                $obj['min'] = round($a, 2);
                $obj['max'] = round($b, 2);
                return;
            }
        }
        // Suche das erste plausible float-Paar min < max
        $n = min(strlen($body) - 8, 200);
        for ($i = 0; $i <= $n; $i += 1) {
            $a = unpack('g', substr($body, $i, 4))[1];
            $b = unpack('g', substr($body, $i + 4, 4))[1];
            if (is_finite($a) && is_finite($b) && $a < $b && $a >= -200 && $b <= 200
                && ($b - $a) >= 1 && floor($a) == $a && floor($b * 100) == $b * 100
                && substr($body, $i, 4) !== "\x00\x00\x00\x00") {
                $obj['min'] = $a;
                $obj['max'] = $b;
                return;
            }
        }
    }

    /**
     * Raster (Quellauswahl): … int, Zeilen, Spalten, Farbe an, Farbe aus,
     * Str, Str, int, int, int, Str, Anzahl, Beschriftungen …
     */
    private function parseGrid(array &$obj, $body)
    {
        $p = strpos($body, self::MARK);
        if ($p === false) {
            return;
        }
        $p += 8; // Marke + Blocktyp
        $rd = function ($n) use ($body, &$p) {
            $s = substr($body, $p, $n);
            $p += $n;
            return $s;
        };
        $int = function () use ($rd) {
            $s = $rd(4);
            return strlen($s) === 4 ? unpack('l', $s)[1] : 0;
        };
        $str = function () use ($rd) {
            $l = ord($rd(1));
            return $rd($l);
        };
        $int();
        $rows = $int();
        $cols = $int();
        $on = $rd(4);
        $off = $rd(4);
        $str();
        $str();
        $int();
        $int();
        $int();
        $str();
        $count = $int();
        if ($rows < 1 || $rows > 64 || $cols < 1 || $cols > 64 || $count < 0 || $count > 256) {
            return;
        }
        $items = [];
        for ($i = 0; $i < $count; $i++) {
            $items[] = self::text($str());
        }
        $obj['rows'] = $rows;
        $obj['cols'] = $cols;
        $obj['items'] = $items;
        $obj['col']['on'] = self::color($on);
        $obj['col']['off'] = self::color($off);
    }

    /**
     * Kreuzungspunkt-Raster auf Standard Mixer, Matrix Mixer und Router.
     * Nach Marke + Blocktyp: int Spalten (Ausgänge), int Zeilen (Eingänge), int ?,
     * Farbe an, Farbe aus, str Spaltentitel ("Bus"), str Zeilentitel ("CH"),
     * int Kopfhöhe, int Beschriftungsbreite, int n + n Spaltennamen, int m + m Zeilennamen.
     * Blocktyp 201 = Auto Mixer, 202 = Standard Mixer, 203 = Matrix Mixer, 701 = Router.
     */
    private function parseMatrix(array &$obj, $body)
    {
        $p = strpos($body, self::MARK);
        if ($p === false) {
            return;
        }
        $p += 4;
        $rd = function ($n) use ($body, &$p) {
            $s = substr($body, $p, $n);
            $p += $n;
            return $s;
        };
        $int = function () use ($rd) {
            $s = $rd(4);
            return strlen($s) === 4 ? unpack('l', $s)[1] : 0;
        };
        $str = function () use ($rd) {
            $l = ord($rd(1));
            return $l ? $rd($l) : '';
        };
        $block = $int();
        $cols = $int();
        $rows = $int();
        $int();
        $on = $rd(4);
        $off = $rd(4);
        $colTitle = $str();
        $rowTitle = $str();
        $head = $int();
        $labelW = $int();
        if ($cols < 1 || $cols > 256 || $rows < 1 || $rows > 256 || $int() !== $cols) {
            return;
        }
        $colNames = [];
        for ($i = 0; $i < $cols; $i++) {
            $colNames[] = self::text($str());
        }
        if ($int() !== $rows) {
            return;
        }
        $rowNames = [];
        for ($i = 0; $i < $rows; $i++) {
            $rowNames[] = self::text($str());
        }
        $kind = isset($obj['kind']) ? $obj['kind'] : '';
        if ($block === 701 || stripos($kind, 'Router') !== false) {
            $mode = 'router';
            $attr = 'input';
        } elseif ($block === 203 || stripos($kind, 'Matrix') !== false) {
            $mode = 'xp';
            $attr = 'crosspointLevelState';
        } else {
            $mode = 'xp';
            $attr = 'crosspoint';
        }
        if ($block === 201) {
            $mode = 'auto';          // Automixer: ein Ausgang, Index ist nur der Kanal
        }
        $obj['attr'] = $attr;
        if ($mode === 'auto') {
            $obj['poll'] = true;
        }
        $obj['mx'] = [
            'mode' => $mode,
            'rowTitle' => self::text($rowTitle),
            'colTitle' => self::text($colTitle),
            'rows' => $rowNames,
            'cols' => $colNames,
            'head' => $head > 0 && $head < 400 ? $head : 40,
            'labelW' => $labelW > 0 && $labelW < 600 ? $labelW : 60,
        ];
        $obj['col']['on'] = self::color($on);
        $obj['col']['off'] = self::color($off);
    }

    private static function color($c)
    {
        if (strlen($c) !== 4 || $c === "\xff\xff\xff\xff" || $c[3] !== "\x00") {
            return null;
        }
        return sprintf('#%02x%02x%02x', ord($c[0]), ord($c[1]), ord($c[2]));
    }

    private static function printable($s)
    {
        return (bool)preg_match('/^[\x20-\x7e\xa0-\xff]+$/', $s);
    }

    /** Windows-1252 -> UTF-8 */
    private static function text($s)
    {
        if (preg_match('//u', $s) && !preg_match('/[\x80-\xff]/', $s)) {
            return $s;
        }
        if (function_exists('mb_convert_encoding')) {
            return mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
        }
        return utf8_encode($s);
    }
}
