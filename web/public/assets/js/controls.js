/*
 * Bedienelemente: Fader, Toggle-Button (Mute), Meter.
 * ES5, Maus und Touch, ohne Frameworks.
 */
(function (global) {
    'use strict';

    function el(tag, cls, parent) {
        var e = document.createElement(tag);
        if (cls) { e.className = cls; }
        if (parent) { parent.appendChild(e); }
        return e;
    }

    function clamp(v, a, b) { return Math.max(a, Math.min(b, v)); }

    function fmtDb(v) {
        if (typeof v !== 'number') { return '–'; }
        return (v > 0 ? '+' : '') + v.toFixed(1) + ' dB';
    }

    /* ---------------- Fader ---------------- */
    function Fader(conn, container, opts) {
        var self = this;
        this.conn = conn;
        this.opts = opts;
        this.min = typeof opts.min === 'number' ? opts.min : -100;
        this.max = typeof opts.max === 'number' ? opts.max : 12;
        this.value = null;
        this.dragging = false;
        this.lastSent = 0;
        this.sendTimer = null;

        this.root = el('div', 'fader', container);
        this.label = el('div', 'fader-value', this.root);
        this.track = el('div', 'fader-track', this.root);
        this.fill = el('div', 'fader-fill', this.track);
        this.knob = el('div', 'fader-knob', this.track);
        this.render();

        function pos(ev) {
            var t = ev.touches && ev.touches.length ? ev.touches[0] : ev;
            var r = self.track.getBoundingClientRect();
            var ratio = 1 - (t.clientY - r.top) / r.height;
            return self.min + clamp(ratio, 0, 1) * (self.max - self.min);
        }
        function start(ev) {
            ev.preventDefault();
            self.dragging = true;
            self.root.className = 'fader active';
            self.setLocal(pos(ev));
        }
        function move(ev) {
            if (!self.dragging) { return; }
            ev.preventDefault();
            self.setLocal(pos(ev));
        }
        function end() {
            if (!self.dragging) { return; }
            self.dragging = false;
            self.root.className = 'fader';
            self.flush();
        }
        this.track.addEventListener('mousedown', start);
        this.track.addEventListener('touchstart', start, { passive: false });
        document.addEventListener('mousemove', move);
        document.addEventListener('touchmove', move, { passive: false });
        document.addEventListener('mouseup', end);
        document.addEventListener('touchend', end);
        document.addEventListener('touchcancel', end);
        this.cleanupEvents = function () {
            document.removeEventListener('mousemove', move);
            document.removeEventListener('touchmove', move);
            document.removeEventListener('mouseup', end);
            document.removeEventListener('touchend', end);
            document.removeEventListener('touchcancel', end);
        };

        // Mausrad / Pfeiltasten für Feineinstellung
        this.track.addEventListener('wheel', function (ev) {
            ev.preventDefault();
            var step = ev.shiftKey ? 0.1 : 1;
            self.setLocal((self.value || 0) + (ev.deltaY < 0 ? step : -step));
            self.flush();
        }, { passive: false });

        this.unsubscribe = conn.subscribe(opts.tag, opts.attr || 'level', opts.index, function (v) {
            if (!self.dragging && typeof v === 'number') {
                self.value = v;
                self.render();
            }
        });
    }

    Fader.prototype.setLocal = function (v) {
        this.value = Math.round(clamp(v, this.min, this.max) * 10) / 10;
        this.render();
        // während des Ziehens höchstens alle 50 ms senden
        var self = this;
        var now = Date.now();
        if (now - this.lastSent >= 50) {
            this.flush();
        } else if (!this.sendTimer) {
            this.sendTimer = setTimeout(function () { self.flush(); }, 50 - (now - this.lastSent));
        }
    };

    Fader.prototype.flush = function () {
        if (this.sendTimer) { clearTimeout(this.sendTimer); this.sendTimer = null; }
        if (this.value === null) { return; }
        this.lastSent = Date.now();
        this.conn.set(this.opts.tag, this.opts.attr || 'level', this.opts.index, this.value);
    };

    Fader.prototype.setRange = function (min, max) {
        if (typeof min === 'number' && typeof max === 'number' && max > min) {
            this.min = min;
            this.max = max;
            this.render();
        }
    };

    Fader.prototype.render = function () {
        var ratio = this.value === null ? 0 : (this.value - this.min) / (this.max - this.min);
        ratio = clamp(ratio, 0, 1);
        this.knob.style.bottom = (ratio * 100) + '%';
        this.fill.style.height = (ratio * 100) + '%';
        this.label.textContent = fmtDb(this.value);
    };

    Fader.prototype.destroy = function () {
        this.unsubscribe();
        this.cleanupEvents();
        if (this.root.parentNode) { this.root.parentNode.removeChild(this.root); }
    };

    /* ---------------- Toggle-Button (z. B. Mute) ---------------- */
    function ToggleButton(conn, container, opts) {
        var self = this;
        this.conn = conn;
        this.opts = opts;
        this.state = null;
        this.root = el('button', 'toggle', container);
        this.root.type = 'button';
        this.root.textContent = opts.text || 'Mute';
        this.root.addEventListener('click', function () {
            var next = !self.state;
            self.state = next;
            self.render();
            conn.set(opts.tag, opts.attr || 'mute', opts.index, next);
        });
        this.unsubscribe = conn.subscribe(opts.tag, opts.attr || 'mute', opts.index, function (v) {
            self.state = (v === true || v === 'true' || v === 1);
            self.render();
        });
        this.render();
    }

    ToggleButton.prototype.render = function () {
        this.root.className = 'toggle' + (this.state ? ' on' : '') + (this.state === null ? ' unknown' : '');
    };

    ToggleButton.prototype.destroy = function () {
        this.unsubscribe();
        if (this.root.parentNode) { this.root.parentNode.removeChild(this.root); }
    };

    /* ---------------- Meter ---------------- */
    function Meter(conn, container, opts) {
        var self = this;
        this.min = typeof opts.min === 'number' ? opts.min : -60;
        this.max = typeof opts.max === 'number' ? opts.max : 0;
        this.value = null;
        this.peak = null;
        this.peakTime = 0;
        this.root = el('div', 'meter', container);
        this.bar = el('div', 'meter-bar', this.root);
        this.peakEl = el('div', 'meter-peak', this.root);
        this.label = el('div', 'meter-value', container);
        this.label.textContent = '–';
        this.dirty = false;
        this.unsubscribe = conn.subscribe(opts.tag, opts.attr || 'level', opts.index, function (v) {
            if (typeof v === 'number') {
                self.value = v;
                var now = Date.now();
                if (self.peak === null || v >= self.peak || now - self.peakTime > 1500) {
                    self.peak = v;
                    self.peakTime = now;
                }
                self.dirty = true;
            }
        }, opts.rate);
        // Zeichnen im Takt des Bildschirms, nicht bei jeder Nachricht
        var raf = global.requestAnimationFrame || function (f) { return setTimeout(f, 40); };
        var caf = global.cancelAnimationFrame || clearTimeout;
        function loop() {
            if (self.dirty) { self.render(); self.dirty = false; }
            self.frame = raf(loop);
        }
        this.frame = raf(loop);
        this.stopLoop = function () { caf(self.frame); };
    }

    Meter.prototype.render = function () {
        var r = clamp((this.value - this.min) / (this.max - this.min), 0, 1);
        var p = clamp((this.peak - this.min) / (this.max - this.min), 0, 1);
        this.bar.style.height = (r * 100) + '%';
        this.peakEl.style.bottom = (p * 100) + '%';
        this.label.textContent = fmtDb(this.value);
    };

    Meter.prototype.destroy = function () {
        this.unsubscribe();
        this.stopLoop();
        if (this.root.parentNode) { this.root.parentNode.removeChild(this.root); }
        if (this.label.parentNode) { this.label.parentNode.removeChild(this.label); }
    };

    global.Controls = { Fader: Fader, ToggleButton: ToggleButton, Meter: Meter, fmtDb: fmtDb };
})(window);
