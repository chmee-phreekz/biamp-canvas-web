<?php
/**
 * Kleiner LZMA1-Entpacker in reinem PHP (kein Zusatzpaket nötig), für Tesira-Dateien.
 * Nach der öffentlichen LZMA-Spezifikation (Igor Pavlov, gemeinfrei).
 */
class Lzma
{
    private $in;
    private $pos;
    private $end;
    private $range = 0xFFFFFFFF;
    private $code = 0;

    /**
     * @param string $in    Eingabe
     * @param int    $pos   Beginn der komprimierten Daten (erstes Byte des Range-Coders)
     * @param int    $props Eigenschaften-Byte (lc/lp/pb)
     * @param int    $size  entpackte Größe
     */
    public static function decode($in, $pos, $props, $size)
    {
        return (new self())->run($in, $pos, $props, $size);
    }

    private function fail()
    {
        throw new RuntimeException(t('Datei ist beschädigt (LZMA)'));
    }

    private function bit(array &$p, $i)
    {
        $prob = $p[$i];
        $bound = ($this->range >> 11) * $prob;
        if ($this->code < $bound) {
            $this->range = $bound;
            $p[$i] = $prob + ((2048 - $prob) >> 5);
            $b = 0;
        } else {
            $this->range -= $bound;
            $this->code -= $bound;
            $p[$i] = $prob - ($prob >> 5);
            $b = 1;
        }
        if ($this->range < 0x1000000) {
            if ($this->pos >= $this->end) {
                $this->fail();
            }
            $this->range = ($this->range << 8) & 0xFFFFFFFF;
            $this->code = (($this->code << 8) | ord($this->in[$this->pos++])) & 0xFFFFFFFF;
        }
        return $b;
    }

    private function tree(array &$p, $base, $bits)
    {
        $m = 1;
        for ($i = 0; $i < $bits; $i++) {
            $m = ($m << 1) | $this->bit($p, $base + $m);
        }
        return $m - (1 << $bits);
    }

    private function reverse(array &$p, $base, $bits)
    {
        $m = 1;
        $v = 0;
        for ($i = 0; $i < $bits; $i++) {
            $b = $this->bit($p, $base + $m);
            $m = ($m << 1) | $b;
            $v |= $b << $i;
        }
        return $v;
    }

    private function direct($bits)
    {
        $v = 0;
        while ($bits-- > 0) {
            $this->range >>= 1;
            $b = $this->code >= $this->range ? 1 : 0;
            if ($b) {
                $this->code -= $this->range;
            }
            $v = ($v << 1) | $b;
            if ($this->range < 0x1000000) {
                if ($this->pos >= $this->end) {
                    $this->fail();
                }
                $this->range = ($this->range << 8) & 0xFFFFFFFF;
                $this->code = (($this->code << 8) | ord($this->in[$this->pos++])) & 0xFFFFFFFF;
            }
        }
        return $v;
    }

    /** Längen-Modell: [0] Wahl, [1] Wahl 2, ab 2: low (16×8), mid (16×8), high (256) */
    private function length(array &$p, $posState)
    {
        if (!$this->bit($p, 0)) {
            return 2 + $this->tree($p, 2 + $posState * 8, 3);
        }
        if (!$this->bit($p, 1)) {
            return 10 + $this->tree($p, 130 + $posState * 8, 3);
        }
        return 18 + $this->tree($p, 258, 8);
    }

    private function run($in, $pos, $props, $size)
    {
        $this->in = $in;
        $this->pos = $pos;
        $this->end = strlen($in);
        if ($props >= 225 || $pos + 5 > $this->end || $in[$pos] !== "\0") {
            $this->fail();
        }
        $lc = $props % 9;
        $props = intdiv($props, 9);
        $lpMask = (1 << ($props % 5)) - 1;
        $pbMask = (1 << intdiv($props, 5)) - 1;
        $this->code = unpack('N', substr($in, $pos + 1, 4))[1];
        $this->pos = $pos + 5;

        $lit = array_fill(0, 0x300 * (($lpMask + 1) << $lc), 1024);
        $isMatch = array_fill(0, 192, 1024);
        $isRep = $isRepG0 = $isRepG1 = $isRepG2 = array_fill(0, 12, 1024);
        $isRep0Long = array_fill(0, 192, 1024);
        $slot = array_fill(0, 256, 1024);
        $special = array_fill(0, 128, 1024);
        $align = array_fill(0, 16, 1024);
        $lenP = $repLenP = array_fill(0, 514, 1024);

        $out = '';
        $n = 0;
        $state = $r0 = $r1 = $r2 = $r3 = 0;
        while ($n < $size) {
            $ps = $n & $pbMask;
            $sp = ($state << 4) + $ps;
            if (!$this->bit($isMatch, $sp)) {
                $prev = $n ? ord($out[$n - 1]) : 0;
                $base = 0x300 * ((($n & $lpMask) << $lc) + ($prev >> (8 - $lc)));
                $sym = 1;
                if ($state >= 7) {
                    $mb = ord($out[$n - $r0 - 1]);
                    do {
                        $b1 = ($mb >> 7) & 1;
                        $mb <<= 1;
                        $b = $this->bit($lit, $base + ((1 + $b1) << 8) + $sym);
                        $sym = ($sym << 1) | $b;
                    } while ($b === $b1 && $sym < 0x100);
                }
                while ($sym < 0x100) {
                    $sym = ($sym << 1) | $this->bit($lit, $base + $sym);
                }
                $out .= chr($sym & 0xFF);
                $n++;
                $state = $state < 4 ? 0 : ($state < 10 ? $state - 3 : $state - 6);
                continue;
            }
            if ($this->bit($isRep, $state)) {
                if (!$this->bit($isRepG0, $state)) {
                    if (!$this->bit($isRep0Long, $sp)) {
                        if ($r0 >= $n) {
                            $this->fail();
                        }
                        $out .= $out[$n - $r0 - 1];
                        $n++;
                        $state = $state < 7 ? 9 : 11;
                        continue;
                    }
                } else {
                    if (!$this->bit($isRepG1, $state)) {
                        $d = $r1;
                    } else {
                        if (!$this->bit($isRepG2, $state)) {
                            $d = $r2;
                        } else {
                            $d = $r3;
                            $r3 = $r2;
                        }
                        $r2 = $r1;
                    }
                    $r1 = $r0;
                    $r0 = $d;
                }
                $len = $this->length($repLenP, $ps);
                $state = $state < 7 ? 8 : 11;
            } else {
                $r3 = $r2;
                $r2 = $r1;
                $r1 = $r0;
                $len = $this->length($lenP, $ps);
                $state = $state < 7 ? 7 : 10;
                $s = $this->tree($slot, min($len - 2, 3) << 6, 6);
                if ($s < 4) {
                    $r0 = $s;
                } else {
                    $bits = ($s >> 1) - 1;
                    $r0 = (2 | ($s & 1)) << $bits;
                    if ($s < 14) {
                        $r0 += $this->reverse($special, $r0 - $s, $bits);
                    } else {
                        $r0 += $this->direct($bits - 4) << 4;
                        $r0 += $this->reverse($align, 0, 4);
                    }
                }
                if ($r0 === 0xFFFFFFFF) {
                    break;   // Endmarke
                }
            }
            if ($r0 >= $n) {
                $this->fail();
            }
            $len = min($len, $size - $n);
            $d = $r0 + 1;
            $chunk = substr($out, $n - $d, min($len, $d));
            if ($d < $len) {
                $chunk = substr(str_repeat($chunk, intdiv($len, $d) + 1), 0, $len);
            }
            $out .= $chunk;
            $n += $len;
        }
        return $out;
    }
}
