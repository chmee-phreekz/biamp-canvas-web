/*
 * Gemeinsame Bausteine der Bedienelemente (canvas.js, controls.js): Elemente anlegen,
 * Ziehen mit Maus und mehreren Fingern, gedrosseltes Senden. ES5, ohne Frameworks.
 */
(function (global) {
    'use strict';

    function el(tag, cls, parent, text) {
        var e = document.createElement(tag);
        if (cls) { e.className = cls; }
        if (text !== undefined && text !== null) { e.textContent = text; }
        if (parent) { parent.appendChild(e); }
        return e;
    }

    function clamp(v, a, b) { return Math.max(a, Math.min(b, v)); }

    /** Wert eines Schalters: true, false oder null (unbekannt) */
    function toBool(v) { return v === null || v === undefined ? null : v === true || v === 'true' || v === 1; }

    /**
     * Ziehen mit Maus oder Finger. Jedes Element folgt nur dem Finger, der es berührt hat,
     * so lassen sich mehrere Fader gleichzeitig bewegen. handlers: start(p), move(p), end().
     * Liefert eine Funktion, die ein laufendes Ziehen beendet.
     */
    function onDrag(target, handlers) {
        var active = null;   // null, 'mouse' oder Kennung des Fingers

        function finger(ev) {
            for (var i = 0; i < ev.changedTouches.length; i++) {
                if (ev.changedTouches[i].identifier === active) { return ev.changedTouches[i]; }
            }
            return null;
        }
        function point(p) { return { x: p.clientX, y: p.clientY }; }
        function stop() {
            if (active === null) { return; }
            active = null;
            document.removeEventListener('mousemove', mouseMove);
            document.removeEventListener('mouseup', stop);
            handlers.end();
        }
        function mouseMove(ev) {
            ev.preventDefault();
            handlers.move(point(ev));
        }
        target.addEventListener('mousedown', function (ev) {
            if (ev.button !== 0 || active !== null) { return; }
            ev.preventDefault();
            active = 'mouse';
            document.addEventListener('mousemove', mouseMove);
            document.addEventListener('mouseup', stop);
            handlers.start(point(ev));
        });
        // Touch-Ereignisse gehen immer an das Element, auf dem der Finger aufgesetzt hat
        target.addEventListener('touchstart', function (ev) {
            ev.preventDefault();
            if (active !== null) { return; }
            active = ev.changedTouches[0].identifier;
            handlers.start(point(ev.changedTouches[0]));
        }, { passive: false });
        target.addEventListener('touchmove', function (ev) {
            var t = finger(ev);
            if (t) { ev.preventDefault(); handlers.move(point(t)); }
        }, { passive: false });
        function touchEnd(ev) { if (finger(ev)) { stop(); } }
        target.addEventListener('touchend', touchEnd);
        target.addEventListener('touchcancel', touchEnd);
        return stop;
    }

    /** Werte gedrosselt senden (höchstens alle 50 ms, der letzte immer). */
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
        var v = this.value;
        this.last = Date.now();
        this.value = null;
        this.fn(v);
    };

    global.UI = { el: el, clamp: clamp, toBool: toBool, onDrag: onDrag, Throttle: Throttle };
})(window);
