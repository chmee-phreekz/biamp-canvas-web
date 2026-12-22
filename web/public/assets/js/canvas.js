/*
 * Darstellung einer Biamp-Canvas-Datei im Browser und Live-Bindung an den Tesira.
 * ES5, ohne Frameworks. Alle Elemente haben semantische Klassen (cv-*), Farben
 * kommen aus CSS-Variablen des Themes. Farben aus der Canvas-Datei werden als
 * --f-* Variablen mitgegeben; ein Theme kann sie nutzen oder ignorieren.
 */
(function (global) {
    'use strict';

    var METER_LOW = -64, METER_HIGH = 36;

    function el(tag, cls, parent, text) {
        var e = document.createElement(tag);
        if (cls) { e.className = cls; }
        if (text !== undefined && text !== null) { e.textContent = text; }
        if (parent) { parent.appendChild(e); }
        return e;
    }
    function clamp(v, a, b) { return Math.max(a, Math.min(b, v)); }
    function fmt(v, digits) {
        if (typeof v !== 'number' || isNaN(v)) { return '–'; }
        return v.toFixed(digits === undefined ? 1 : digits);
    }
    function addClass(e, c) { if ((' ' + e.className + ' ').indexOf(' ' + c + ' ') < 0) { e.className += ' ' + c; } }
    function removeClass(e, c) { e.className = (' ' + e.className + ' ').replace(' ' + c + ' ', ' ').replace(/^\s+|\s+$/g, ''); }
    function toggleClass(e, c, on) { if (on) { addClass(e, c); } else { removeClass(e, c); } }

    /** Pointer-Ereignisse vereinheitlichen (Maus, Touch). */
    function onDrag(target, handlers) {
        function point(ev) {
            var t = ev.touches && ev.touches.length ? ev.touches[0] : (ev.changedTouches && ev.changedTouches.length ? ev.changedTouches[0] : ev);
            return { x: t.clientX, y: t.clientY };
        }
        var active = false;
        function down(ev) {
            if (ev.button !== undefined && ev.button !== 0 && !ev.touches) { return; }
            ev.preventDefault();
            active = true;
            handlers.start(point(ev));
            document.addEventListener('mousemove', move);
            document.addEventListener('mouseup', up);
            document.addEventListener('touchmove', move, { passive: false });
            document.addEventListener('touchend', up);
            document.addEventListener('touchcancel', up);
        }
        function move(ev) {
            if (!active) { return; }
            ev.preventDefault();
            handlers.move(point(ev));
        }
        function up(ev) {
            if (!active) { return; }
            active = false;
            handlers.end(point(ev));
            document.removeEventListener('mousemove', move);
            document.removeEventListener('mouseup', up);
            document.removeEventListener('touchmove', move);
            document.removeEventListener('touchend', up);
            document.removeEventListener('touchcancel', up);
        }
        target.addEventListener('mousedown', down);
        target.addEventListener('touchstart', down, { passive: false });
        return function () { up({}); };
    }

    /** Werte gedrosselt senden (max. alle 50 ms, letzter Wert immer). */
    function Throttle(fn) {
        this.fn = fn; this.last = 0; this.timer = null; this.value = null;
    }
    Throttle.prototype.push = function (v) {
        var self = this, now = Date.now();
        this.value = v;
        if (now - this.last >= 50) { this.flush(); }
        else if (!this.timer) { this.timer = setTimeout(function () { self.flush(); }, 50 - (now - this.last)); }
    };
    Throttle.prototype.flush = function () {
        if (this.timer) { clearTimeout(this.timer); this.timer = null; }
        if (this.value === null) { return; }
        this.last = Date.now();
        this.fn(this.value);
        this.value = null;
    };

    /* ------------------------------------------------------------------ */

    var builders = {};

    function scaleTicks(min, max, approx, steps, anchorMax) {
        var range = max - min, step = 50;
        steps = steps || [5, 10, 20, 25, 50];
        for (var i = 0; i < steps.length; i++) { if (range / steps[i] <= approx) { step = steps[i]; break; } }
        var ticks = [max];
        // Fader: an 0 ausgerichtet, Meter (Schritte 9 usw.): am Maximum
        var start = anchorMax ? max - step : Math.floor(max / step) * step;
        for (var v = start; v > min + step * 0.6; v -= step) {
            if (max - v >= step * 0.8) { ticks.push(v); }
        }
        ticks.push(min);
        return ticks;
    }

    function addScale(parent, cls, min, max, ticks) {
        var s = el('div', 'cv-scale ' + cls, parent);
        for (var i = 0; i < ticks.length; i++) {
            var t = el('span', 'cv-tick', s, (ticks[i] > 0 ? '+' : '') + ticks[i]);
            t.style.top = ((max - ticks[i]) / (max - min) * 100) + '%';
        }
        return s;
    }

    /* Fader: relatives Ziehen (kein Springen beim Antippen), Mausrad. */
    builders.fader = function (o, node, ctx) {
        var min = typeof o.min === 'number' ? o.min : -100;
        var max = typeof o.max === 'number' ? o.max : 12;
        var vertical = o.h >= o.w;
        addClass(node, vertical ? 'is-vertical' : 'is-horizontal');
        var body = el('div', 'cv-fader-body', node);
        var ticks = scaleTicks(min, max, Math.max(3, Math.floor((vertical ? o.h : o.w) / 34)));
        if (vertical && o.w >= 60) { addScale(body, 'cv-scale-left', min, max, ticks); }
        var track = el('div', 'cv-fader-track', body);
        var fill = el('div', 'cv-fader-fill', track);
        var thumb = el('div', 'cv-fader-thumb', track);
        if (vertical && o.w < 52) { thumb.style.setProperty('--t-thumb-w', Math.max(14, Math.min(ctx.optimized ? 48 : 15, o.w - 6)) + 'px'); }
        var bubble = el('div', 'cv-fader-bubble', thumb);
        if (vertical && o.w >= 60 && !ctx.optimized) { addScale(body, 'cv-scale-right', min, max, ticks); }
        var value = null, dragging = false, startVal = 0, startPt = null;
        var sender = new Throttle(function (v) { ctx.conn.set(o.tag, o.attr, o.ch, v); });

        function render() {
            var r = value === null ? 0 : clamp((value - min) / (max - min), 0, 1);
            if (vertical) { thumb.style.bottom = (r * 100) + '%'; fill.style.height = (r * 100) + '%'; }
            else { thumb.style.left = (r * 100) + '%'; fill.style.width = (r * 100) + '%'; }
            node.setAttribute('data-value', fmt(value));
            bubble.textContent = fmt(value);
        }
        function setLocal(v) {
            value = Math.round(clamp(v, min, max) * 10) / 10;
            render();
            sender.push(value);
        }
        var stopDrag = onDrag(node, {
            start: function (p) { dragging = true; startPt = p; startVal = value === null ? min : value; addClass(node, 'is-active'); },
            move: function (p) {
                var rect = track.getBoundingClientRect();
                var len = vertical ? rect.height : rect.width;
                var delta = vertical ? (startPt.y - p.y) : (p.x - startPt.x);
                setLocal(startVal + delta / Math.max(len, 1) * (max - min));
            },
            end: function () { dragging = false; removeClass(node, 'is-active'); sender.flush(); }
        });
        node.addEventListener('wheel', function (ev) {
            ev.preventDefault();
            setLocal((value === null ? min : value) + (ev.deltaY < 0 ? 1 : -1) * (ev.shiftKey ? 0.1 : 1));
        }, { passive: false });
        render();
        var unsub = ctx.bind(o, function (v) {
            if (!dragging && typeof v === 'number') { value = v; render(); }
        });
        return function () { stopDrag(); unsub(); };
    };

    /* Toggle-Button (z. B. Mute) */
    builders.toggle = function (o, node, ctx) {
        node.setAttribute('role', 'button');
        el('span', 'cv-label', node, o.cap || '');
        var state = null;
        function render() {
            toggleClass(node, 'is-on', state === true);
            toggleClass(node, 'is-unknown', state === null);
        }
        node.addEventListener('click', function () {
            if (!o.tag) { return; }
            state = !state;
            render();
            ctx.conn.set(o.tag, o.attr, o.ch, state);
        });
        render();
        return ctx.bind(o, function (v) { state = (v === true || v === 'true' || v === 1); render(); });
    };

    /* Taster: ruft ein Preset auf (o.preset = ID oder o.presetName); ohne Zuordnung ohne Funktion */
    builders.button = function (o, node, ctx) {
        el('span', 'cv-label', node, o.cap || '');
        var preset = parseInt(o.preset, 10);
        if (preset > 0 || o.presetName) {
            var timer = null, cmd = 'DEVICE recallPreset ' + preset;
            if (!(preset > 0)) {
                // aus der Canvas-Datei: Name statt ID (die IDs dort weichen von denen im Tesira ab)
                preset = String(o.presetName);
                cmd = 'DEVICE recallPresetByName "' + preset.replace(/["\\\r\n]/g, '') + '"';
            }
            node.setAttribute('role', 'button');
            node.title = 'Preset ' + preset;
            node.addEventListener('click', function () {
                removeClass(node, 'is-error');
                addClass(node, 'is-on');
                clearTimeout(timer);
                timer = setTimeout(function () { removeClass(node, 'is-on'); }, 700);
                ctx.conn.raw(cmd, function (ok, value, line) {
                    toggleClass(node, 'is-error', !ok);
                    node.title = ok ? 'Preset ' + preset : 'Preset ' + preset + ': ' + (line || tr('nicht ausgeführt'));
                });
            });
            return function () { clearTimeout(timer); };
        }
        addClass(node, 'is-disabled');
        return null;
    };

    /* Zahlenfeld: zeigt den Wert, Antippen zum Eingeben */
    function numberField(o, node, ctx, spin) {
        var min = typeof o.min === 'number' ? o.min : -100;
        var max = typeof o.max === 'number' ? o.max : 12;
        var step = o.step || 1, digits = max - min >= 1000 ? 0 : 1;
        var input = el('input', 'cv-edit-input', node);
        input.type = 'text';
        input.setAttribute('inputmode', 'decimal');
        input.setAttribute('autocomplete', 'off');
        var value = null, editing = false;
        function render() { if (!editing) { input.value = fmt(value, digits && value !== null && Math.abs(value) >= 1000 ? 0 : digits); } }
        function commit(v) {
            if (isNaN(v)) { render(); return; }
            value = Math.round(clamp(step > 1 ? Math.round(v / step) * step : v, min, max) * 10) / 10;
            render();
            ctx.conn.set(o.tag, o.attr, o.ch, value);
        }
        input.addEventListener('focus', function () { editing = true; input.select(); });
        input.addEventListener('blur', function () { editing = false; render(); });
        input.addEventListener('keydown', function (ev) {
            if (ev.key === 'Enter') { editing = false; commit(parseFloat(input.value.replace(',', '.'))); input.blur(); }
            else if (ev.key === 'Escape') { editing = false; input.blur(); }
        });
        if (spin) {
            var up = el('button', 'cv-spin cv-spin-up', node, '▲');
            var down = el('button', 'cv-spin cv-spin-down', node, '▼');
            up.type = down.type = 'button';
            up.addEventListener('click', function () { commit((value === null ? min : value) + step); });
            down.addEventListener('click', function () { commit((value === null ? min : value) - step); });
        }
        render();
        return ctx.bind(o, function (v) { if (typeof v === 'number') { value = v; render(); } });
    }
    builders.edit = function (o, node, ctx) { return numberField(o, node, ctx, false); };
    builders.editspin = function (o, node, ctx) { return numberField(o, node, ctx, true); };

    /* Pegelanzeige */
    builders.meter = function (o, node, ctx) {
        // Eigener Bereich, z. B. Absenkung eines Levelers (gainReduction): -30 bis 0 dB
        var METER_MIN = typeof o.min === 'number' ? o.min : METER_LOW, METER_MAX = typeof o.max === 'number' ? o.max : METER_HIGH;
        var vertical = o.h >= o.w;
        addClass(node, vertical ? 'is-vertical' : 'is-horizontal');
        var body = el('div', 'cv-meter-body', node);
        var bar = el('div', 'cv-meter-bar', body);
        var mask = el('div', 'cv-meter-mask', bar);
        var peak = el('div', 'cv-meter-peak', bar);
        if (vertical && o.w >= 36) {
            addScale(body, 'cv-scale-right', METER_MIN, METER_MAX,
                scaleTicks(METER_MIN, METER_MAX, Math.max(3, Math.floor(o.h / 14)), [5, 9, 18, 25, 50], true));
        }
        var label = el('div', 'cv-meter-value', node, '–');
        var value = null, peakVal = null, peakTime = 0, dirty = false;
        function render() {
            var r = value === null ? 0 : clamp((value - METER_MIN) / (METER_MAX - METER_MIN), 0, 1);
            var p = peakVal === null ? 0 : clamp((peakVal - METER_MIN) / (METER_MAX - METER_MIN), 0, 1);
            if (vertical) { mask.style.height = ((1 - r) * 100) + '%'; peak.style.bottom = (p * 100) + '%'; }
            else { mask.style.width = ((1 - r) * 100) + '%'; peak.style.left = (p * 100) + '%'; }
            label.textContent = fmt(value);
        }
        render();
        ctx.onFrame(function () { if (dirty) { dirty = false; render(); } });
        return ctx.bind(o, function (v) {
            if (typeof v !== 'number') { return; }
            value = v;
            var now = Date.now();
            if (peakVal === null || v >= peakVal || now - peakTime > 1500) { peakVal = v; peakTime = now; }
            dirty = true;
        }, true);
    };

    /* Quellauswahl als Raster mit LEDs */
    builders.grid = function (o, node, ctx) {
        var items = o.items || [];
        var rows = o.rows || items.length || 1, cols = o.cols || 1;
        node.style.gridTemplateRows = 'repeat(' + rows + ', minmax(0, 1fr))';
        node.style.gridTemplateColumns = 'repeat(' + cols + ', minmax(0, 1fr))';
        var cells = [], selected = null;
        for (var i = 0; i < rows * cols; i++) {
            (function (idx) {
                var cell = el('div', 'cv-grid-item', node);
                cell.setAttribute('role', 'button');
                el('span', 'cv-grid-label', cell, items[idx] !== undefined ? items[idx] : '');
                el('span', 'cv-led', cell);
                cell.addEventListener('click', function () {
                    selected = idx + 1;
                    render();
                    ctx.conn.set(o.tag, o.attr, '', selected);
                });
                cells.push(cell);
            })(i);
        }
        function render() {
            for (var k = 0; k < cells.length; k++) { toggleClass(cells[k], 'is-on', selected === k + 1); }
        }
        return ctx.bind({ tag: o.tag, attr: o.attr, ch: '' }, function (v) {
            selected = typeof v === 'number' ? v : parseInt(v, 10);
            render();
        });
    };

    /*
     * Kreuzungspunkt-Raster (Standard Mixer, Matrix Mixer, Router).
     * Zeilen = Eingänge, Spalten = Ausgänge (Busse), Index "Eingang Ausgang", 1-basiert.
     * Mixer: crosspoint / crosspointLevelState je Punkt (true/false).
     * Router: input je Ausgang = Nummer des Eingangs (0 = keiner).
     */
    builders.matrix = function (o, node, ctx) {
        var mx = o.mx;
        if (!mx || !o.tag) {
            el('span', 'cv-label', node, 'Matrix ' + (o.tag || '') + ' (' + tr('nicht lesbar') + ')');
            return null;
        }
        var R = mx.rows.length, C = mx.cols.length, r, c;
        var headH = Math.min(mx.head, o.h / 3);
        node.style.gridTemplateColumns = Math.min(mx.labelW, o.w / 3) + 'px repeat(' + C + ', minmax(0, 1fr))';
        node.style.gridTemplateRows = (headH / 2) + 'px ' + (headH / 2) + 'px repeat(' + R + ', minmax(0, 1fr))';
        var corner = el('div', 'cv-mx-corner', node, mx.rowTitle || '');
        corner.style.gridRow = '1 / span 2';
        var ct = el('div', 'cv-mx-title', node, mx.colTitle || '');
        ct.style.gridColumn = '2 / span ' + C;
        for (c = 0; c < C; c++) { el('div', 'cv-mx-col', node, mx.cols[c]); }
        var cells = [], unsubs = [];
        for (r = 0; r < R; r++) {
            el('div', 'cv-mx-row', node, mx.rows[r]);
            cells.push([]);
            for (c = 0; c < C; c++) {
                var cell = el('div', 'cv-mx-cell is-unknown', node);
                cell.setAttribute('role', 'button');
                cell.title = mx.rows[r] + ' → ' + mx.cols[c];
                cells[r].push(cell);
            }
        }
        function show(cell, on) {
            removeClass(cell, 'is-unknown');
            toggleClass(cell, 'is-on', on);
        }
        function isOn(v) { return v === true || v === 'true' || v === 1; }

        if (mx.mode === 'router') {
            var sel = [];
            for (c = 0; c < C; c++) {
                (function (c) {
                    sel[c] = null;
                    function render() { for (var r2 = 0; r2 < R; r2++) { show(cells[r2][c], sel[c] === r2 + 1); } }
                    for (var r1 = 0; r1 < R; r1++) {
                        (function (r1) {
                            cells[r1][c].addEventListener('click', function () {
                                sel[c] = sel[c] === r1 + 1 ? 0 : r1 + 1;   // nochmal tippen = trennen
                                render();
                                ctx.conn.set(o.tag, o.attr, String(c + 1), sel[c]);
                            });
                        })(r1);
                    }
                    unsubs.push(ctx.bind({ tag: o.tag, attr: o.attr, ch: String(c + 1) }, function (v) {
                        sel[c] = typeof v === 'number' ? v : parseInt(v, 10) || 0;
                        render();
                    }));
                })(c);
            }
        } else {
            for (r = 0; r < R; r++) {
                for (c = 0; c < C; c++) {
                    (function (cell, idx) {
                        var state = null;
                        cell.addEventListener('click', function () {
                            state = !state;
                            show(cell, state);
                            ctx.conn.set(o.tag, o.attr, idx, state);
                        });
                        unsubs.push(ctx.bind({ tag: o.tag, attr: o.attr, ch: idx, poll: o.poll }, function (v) {
                            state = isOn(v);
                            show(cell, state);
                        }));
                    })(cells[r][c], mx.mode === 'auto' ? String(r + 1) : (r + 1) + ' ' + (c + 1));
                }
            }
        }
        return function () { for (var i = 0; i < unsubs.length; i++) { unsubs[i](); } };
    };

    /* LED: Signal vorhanden, Übersteuerung, Begrenzer aktiv */
    builders.lamp = function (o, node, ctx) {
        el('span', 'cv-lamp-dot', node);
        if (o.attr === 'peak' || o.attr === 'activeLED') { addClass(node, 'is-alert'); }
        if (o.cap) { el('span', 'cv-label', node, o.cap); }
        return ctx.bind(o, function (v) { toggleClass(node, 'is-on', v === true || v === 'true' || v === 1); });
    };

    /* Im Tesira Text Protocol nicht erreichbar (z. B. Threshold des Kompressors): nur Platzhalter */
    builders.na = function (o, node) {
        el('span', 'cv-label', node, o.cap || '–');
        addClass(node, 'is-na');
        return null;
    };

    builders.static = function (o, node) {
        el('span', 'cv-label', node, o.cap || '');
        return null;
    };
    builders.group = builders.static;
    builders.frame = function () { return null; };

    /* Textfeld aus dem Editor: mehrzeilig, o.align left|center|right */
    builders.text = function (o, node) {
        node.style.textAlign = o.align || 'left';
        el('div', 'cv-text-body', node, o.cap || '');
        return null;
    };

    builders.pager = function (o, node, ctx) {
        var pages = o.pages || [];
        if (o.rows > 1) { addClass(node, 'is-wrap'); node.style.setProperty('--rows', o.rows); }
        for (var i = 0; i < pages.length; i++) {
            (function (p) {
                var b = el('button', 'cv-page', node, p.name);
                b.type = 'button';
                if (p.id === ctx.viewId) { addClass(b, 'is-active'); }
                b.addEventListener('click', function () { ctx.showView(p.id); });
            })(pages[i]);
        }
        return null;
    };

    /* ------------------------------------------------------------------ */

    /**
     * opts.mode: 'fit'   ganze Seite sichtbar (Ränder möglich)
     *            'width' Breite füllen, senkrecht scrollen
     * opts.maxScale: größte Vergrößerung (Standard 2)
     */
    function CanvasApp(root, data, conn, opts) {
        this.root = root;
        this.conn = conn;
        this.opts = opts || {};
        this.cleanup = [];
        this.frameFns = [];
        this.viewId = null;
        var self = this;

        this.stage = el('div', 'cv-stage', root);
        this.setData(data, true);

        var timer = null;
        window.addEventListener('resize', function () {
            clearTimeout(timer);
            timer = setTimeout(function () {
                if (self.opts.onResize) { self.opts.onResize(); } else { self.fit(); }
            }, 120);
        });

        var raf = global.requestAnimationFrame || function (f) { return setTimeout(f, 40); };
        function loop() {
            for (var i = 0; i < self.frameFns.length; i++) { self.frameFns[i](); }
            raf(loop);
        }
        raf(loop);

        window.addEventListener('hashchange', function () {
            var id = self.viewFromHash();
            if (id !== null && id !== self.viewId) { self.showView(id); }
        });
        var start = this.viewFromHash();
        if (start === null || !this.findView(start)) { start = this.firstView(); }
        if (start !== null) { this.showView(start); }
    }

    CanvasApp.prototype.firstView = function () {
        var views = this.data.views;
        for (var i = 0; i < views.length; i++) {
            if (views[i].objects.length > 2) { return views[i].id; }   // Main ist oft leer
        }
        return views.length ? views[0].id : null;
    };

    /** Neue Daten (z. B. optimiert/original) übernehmen, aktuelle Seite bleibt. */
    CanvasApp.prototype.setData = function (data, initial) {
        this.data = data;
        toggleClass(this.root, 'is-optimized', !!data.optimized);
        this.stage.style.width = data.width + 'px';
        this.stage.style.height = data.height + 'px';
        this.root.style.setProperty('--f-stage-bg', data.background || '');
        this.fit();
        if (!initial) {
            var id = this.findView(this.viewId) ? this.viewId : this.firstView();
            if (id !== null) { this.showView(id); }
        }
    };

    CanvasApp.prototype.setMode = function (mode) {
        this.opts.mode = mode;
        this.fit();
    };

    CanvasApp.prototype.fit = function () {
        var rw = this.root.clientWidth, rh = this.root.clientHeight;
        var d = { width: parseFloat(this.stage.style.width) || this.data.width, height: parseFloat(this.stage.style.height) || this.data.height };
        var max = this.opts.maxScale || 2;
        var width = this.opts.mode === 'width';
        var s = width ? rw / d.width : Math.min(rw / d.width, rh / d.height);
        // Seite ohne Rahmen, viel breiter als die Fläche: Höhe füllen und waagerecht scrollen
        var wide = !width && d.width > this.data.width * 1.5;
        if (wide) { s = rh / d.height; }
        s = Math.min(s, max);
        toggleClass(this.root, 'is-scroll-x', wide);
        var left = Math.max(0, (rw - d.width * s) / 2);
        var top = width ? 0 : Math.max(0, (rh - d.height * s) / 2);
        this.stage.style.left = left + 'px';
        this.stage.style.top = top + 'px';
        this.stage.style.transform = 'scale(' + s + ')';
        toggleClass(this.root, 'is-scroll', width && d.height * s > rh + 1);
        this.scale = s;
    };

    CanvasApp.prototype.viewFromHash = function () {
        var m = /view=(\d+)/.exec(location.hash);
        return m ? parseInt(m[1], 10) : null;
    };

    CanvasApp.prototype.findView = function (id) {
        for (var i = 0; i < this.data.views.length; i++) {
            if (this.data.views[i].id === id) { return this.data.views[i]; }
        }
        return null;
    };

    CanvasApp.prototype.showView = function (id) {
        var view = this.findView(id);
        if (!view) { return; }
        var i;
        for (i = 0; i < this.cleanup.length; i++) { this.cleanup[i](); }
        this.cleanup = [];
        this.frameFns = [];
        this.stage.innerHTML = '';
        this.viewId = id;
        if (location.hash !== '#view=' + id) {
            if (history.replaceState) { history.replaceState(null, '', '#view=' + id); }
            else { location.hash = 'view=' + id; }
        }
        document.title = view.name + ' – Tesira Web';
        if (this.opts.onView) { this.opts.onView(view); }

        var self = this;
        var ctx = {
            conn: this.conn,
            viewId: id,
            showView: function (vid) { self.showView(vid); },
            optimized: !!this.data.optimized,
            onFrame: function (fn) { self.frameFns.push(fn); },
            bind: function (o, fn) {
                if (!o.tag || !o.attr) { return function () {}; }
                return self.conn.subscribe(o.tag, o.attr, o.ch === undefined ? '' : o.ch, fn, undefined, o.poll);
            }
        };

        // Seiten können unterschiedlich groß sein (umgebrochene Ansicht, Seite ohne Rahmen)
        var vh = (view.height || this.data.height) + 'px', vw = (view.width || this.data.width) + 'px';
        if (this.stage.style.height !== vh || this.stage.style.width !== vw) {
            this.stage.style.height = vh; this.stage.style.width = vw; this.fit();
        }

        var layer = el('div', 'cv-view', this.stage);
        layer.setAttribute('data-view', view.name);
        // Karten (optimierte Ansicht): Hintergrund für zusammengehörige Elemente
        var cards = view.cards || [];
        for (i = 0; i < cards.length; i++) {
            var cd = cards[i];
            if (cd.plain) { continue; }
            var card = el('div', 'cv-card', layer);
            card.style.left = cd.x + 'px'; card.style.top = cd.y + 'px';
            card.style.width = cd.w + 'px'; card.style.height = cd.h + 'px';
            if (cd.title) {
                var ttl = el('div', 'cv-card-title', card);
                el('span', '', ttl, cd.title);
                ttl.style.height = cd.head + 'px';
                addClass(card, 'has-title');
                if (cd.w < 140) { addClass(card, 'is-narrow'); }
            }
        }
        var n = view.objects.length;
        for (i = 0; i < n; i++) {
            var o = view.objects[i];
            var b = o.na ? builders.na : builders[o.t];
            if (!b) { continue; }
            var node = el('div', 'cv cv-' + o.t, layer);
            // Schalter und Felder in Karten: ringsum etwas Abstand innerhalb ihrer Fläche
            var pad = o.card && /^(toggle|button|edit|editspin)$/.test(o.t) ? Math.min(4, o.w * 0.04, o.h * 0.08) : 0;
            node.style.left = o.x + pad + 'px';
            node.style.top = o.y + pad + 'px';
            node.style.width = o.w - 2 * pad + 'px';
            node.style.height = o.h - 2 * pad + 'px';
            node.style.zIndex = n - i; // frühere Objekte liegen oben
            if (o.font) {
                node.style.setProperty('--f-size', o.font.s + 'px');
                if (o.font.b) { addClass(node, 'is-bold'); }
            }
            if (o.angle === 270 || o.angle === 90) { addClass(node, 'is-vertical-text'); }
            if (o.style) { addClass(node, 'is-style-' + o.style); }
            // Kanalname hinter einem Meter gehört nach oben, einzeilige Beschriftung nicht umbrechen
            if (o.t === 'static' && !o.angle && o.h > 3 * o.w) { addClass(node, 'is-style-4'); }
            if (o.t === 'group' && !o.angle && o.font && o.h < 2.4 * o.font.s) { addClass(node, 'is-oneline'); }
            if (o.col) {
                for (var k in o.col) {
                    if (o.col.hasOwnProperty(k) && o.col[k]) { node.style.setProperty('--f-' + k, o.col[k]); }
                }
            }
            if (o.card) { addClass(node, 'in-card'); }
            if (o.attr === 'mute') { addClass(node, 'is-mute'); }
            if (o.tag) { node.setAttribute('data-tag', o.tag + (o.ch ? ' ' + o.ch : '')); }
            node.title = o.tag ? o.tag + (o.attr ? ' ' + o.attr : '') + (o.ch ? ' ' + o.ch : '') : '';
            if (o.na) { node.title = (o.tag ? o.tag + ': ' : '') + tr('im Tesira Text Protocol nicht verfügbar'); }
            var c = b(o, node, ctx);
            if (typeof c === 'function') { this.cleanup.push(c); }
        }
        if (ctx.optimized) {
            fitLabels(layer);
            // Schrift des Designs kann später geladen sein und breiter ausfallen
            if (document.fonts && document.fonts.ready) { document.fonts.ready.then(function () { fitLabels(layer); }); }
        }
    };

    /* Optimierte Ansicht: Beschriftung, die breiter als ihr Feld ist, verkleinern (höchstens auf 55 %) */
    function fitLabels(layer) {
        var labels = layer.querySelectorAll('.cv:not(.is-vertical-text) > .cv-label'), todo = [], i;
        for (i = 0; i < labels.length; i++) { labels[i].parentNode.style.fontSize = ''; }
        for (i = 0; i < labels.length; i++) {
            var node = labels[i].parentNode, w = node.clientWidth, need = labels[i].scrollWidth;
            if (w > 0 && need > w) {
                todo.push([node, parseFloat(window.getComputedStyle(node).fontSize) * Math.max(0.55, w / need * 0.97)]);
            }
        }
        for (i = 0; i < todo.length; i++) { todo[i][0].style.fontSize = todo[i][1] + 'px'; }
    }

    CanvasApp.builders = builders;   // canvas-graph.js ergänzt die Kurven
    CanvasApp.el = el;
    global.CanvasApp = CanvasApp;
})(window);
