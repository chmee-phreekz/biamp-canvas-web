/*
 * Bedienelemente: Fader, Toggle-Button (Mute), Meter.
 * ES5, Maus und Touch, ohne Frameworks.
 */
(function (global) {
    'use strict';

    var el = global.UI.el, clamp = global.UI.clamp;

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
        this.sender = new global.UI.Throttle(function (v) { conn.set(opts.tag, opts.attr || 'level', opts.index, v); });

        this.root = el('div', 'fader', container);
        this.label = el('div', 'fader-value', this.root);
        this.track = el('div', 'fader-track', this.root);
        this.fill = el('div', 'fader-fill', this.track);
        this.knob = el('div', 'fader-knob', this.track);
        this.render();

        function pos(p) {
            var r = self.track.getBoundingClientRect();
            return self.min + clamp(1 - (p.y - r.top) / r.height, 0, 1) * (self.max - self.min);
        }
        this.stopDrag = global.UI.onDrag(this.track, {
            start: function (p) { self.dragging = true; self.root.className = 'fader active'; self.setLocal(pos(p)); },
            move: function (p) { self.setLocal(pos(p)); },
            end: function () { self.dragging = false; self.root.className = 'fader'; self.sender.flush(); }
        });

        // Mausrad / Pfeiltasten für Feineinstellung
        this.track.addEventListener('wheel', function (ev) {
            ev.preventDefault();
            var step = ev.shiftKey ? 0.1 : 1;
            self.setLocal((self.value === null ? self.min : self.value) + (ev.deltaY < 0 ? step : -step));
        }, { passive: false });

        this.unsubscribe = conn.subscribe(opts.tag, opts.attr || 'level', opts.index, function (v) {
            if (!self.dragging && (typeof v === 'number' || v === null)) {
                self.value = v;
                self.render();
            }
        });
    }

    Fader.prototype.setLocal = function (v) {
        this.value = Math.round(clamp(v, this.min, this.max) * 10) / 10;
        this.render();
        this.sender.push(this.value);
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
        this.stopDrag();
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
            self.state = global.UI.toBool(v);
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
