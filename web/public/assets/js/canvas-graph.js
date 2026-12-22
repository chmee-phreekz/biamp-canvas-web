/*
 * Kurven-Element (t: "graph") für Equalizer, Filter, Feedback Suppressor und Crossover.
 * Zeigt den Frequenzgang, berechnet aus den Werten des Tesira (Frequenz, Gain, Bandbreite …).
 * Diese Attribute lassen sich nicht abonnieren, sie werden alle POLL Sekunden abgefragt.
 * Reine Anzeige: idealisierte Filterformeln, Bessel wird wie Butterworth gezeichnet.
 *
 * o.eq: peq, geq, fbs, lp, hp, lowshelf, highshelf, allpass, xover
 */
(function (global) {
    'use strict';

    var POLL = 20, F1 = 20, F2 = 20000, POINTS = 160, NS = 'http://www.w3.org/2000/svg';
    var el = global.CanvasApp.el;

    function db(x) { return 10 * Math.log(Math.max(x, 1e-12)) / Math.LN10; }   // Leistung -> dB

    var shape = {
        peak: function (f, f0, gain, bw) {
            var x = f / f0, A = Math.pow(10, gain / 40), sh = Math.LN2 / 2 * bw, k = Math.exp(sh) - Math.exp(-sh);   // 1/Q
            var a = Math.pow(1 - x * x, 2);
            return db((a + Math.pow(x * A * k, 2)) / (a + Math.pow(x * k / A, 2)));
        },
        shelf: function (f, f0, gain, high) {
            var x = high ? f0 / f : f / f0, A = Math.pow(10, gain / 40), m = Math.sqrt(2 * A) * x;
            return db(A * A * (Math.pow(A - x * x, 2) + m * m) / (Math.pow(1 - A * x * x, 2) + m * m));
        },
        pass: function (f, f0, slope, type, high) {
            var x = high ? f0 / f : f / f0, n = Math.max(1, slope / 6);
            if (String(type).indexOf('LINKWITZ') === 0) { return -2 * db(1 + Math.pow(x, n)); }
            return -db(1 + Math.pow(x, 2 * n));
        }
    };

    /** Mittenfrequenz und Bandbreite eines grafischen EQ mit 10, 15 oder 31 Bändern */
    function geqBand(i, n) {
        if (n === 31) { return [1000 * Math.pow(2, (i - 18) / 3), 1 / 3]; }
        if (n === 15) { return [1000 * Math.pow(2, (i - 9) * 2 / 3), 2 / 3]; }
        return [1000 * Math.pow(2, i - 6), 1];
    }

    function svg(tag, attrs, parent) {
        var e = document.createElementNS(NS, tag);
        for (var k in attrs) { if (attrs.hasOwnProperty(k)) { e.setAttribute(k, attrs[k]); } }
        parent.appendChild(e);
        return e;
    }

    global.CanvasApp.builders.graph = function (o, node, ctx) {
        var eq = o.eq, W = Math.max(60, o.w), H = Math.max(40, o.h);
        var cut = eq === 'lp' || eq === 'hp' || eq === 'xover', top = cut ? 6 : 18, bottom = cut ? -36 : -18;
        if (eq === 'fbs') { top = 6; bottom = -24; }
        var s = svg('svg', { viewBox: '0 0 ' + W + ' ' + H, 'class': 'cv-graph-svg', 'aria-hidden': 'true' }, node);
        function px(f) { return Math.log(f / F1) / Math.log(F2 / F1) * W; }
        function py(v) { return (top - Math.max(bottom, Math.min(top, v))) / (top - bottom) * H; }
        [50, 100, 200, 500, 1000, 2000, 5000, 10000].forEach(function (f) {
            svg('line', { x1: px(f), x2: px(f), y1: 0, y2: H, 'class': 'cv-graph-grid' }, s);
            if (/^1/.test(f) && H > 90) { svg('text', { x: px(f) + 3, y: H - 4, 'class': 'cv-graph-text' }, s).textContent = f < 1000 ? f : f / 1000 + 'k'; }
        });
        for (var g = Math.ceil(bottom / 6) * 6; g <= top; g += 6) {
            svg('line', { x1: 0, x2: W, y1: py(g), y2: py(g), 'class': 'cv-graph-grid' + (g === 0 ? ' is-zero' : '') }, s);
            if (g > bottom && g < top && g % 12 === 0 && H > 90) { svg('text', { x: 3, y: py(g) - 3, 'class': 'cv-graph-text' }, s).textContent = (g > 0 ? '+' : '') + g; }
        }
        if (o.kind || o.cap) { el('span', 'cv-graph-title', node, o.cap || o.kind); }

        var val = {}, bands = 0, paths = [], timer = null, unsubs = [];
        function num(k) { return typeof val[k] === 'number' ? val[k] : null; }
        function on(k) { return val[k] === true || val[k] === 'true'; }
        function watch(attr, idx, fn) {
            unsubs.push(ctx.bind({ tag: o.tag, attr: attr, ch: idx, poll: POLL }, function (v) {
                val[attr + idx] = v;
                if (fn) { fn(v); }
                if (!timer) { timer = setTimeout(draw, 60); }
            }));
        }

        /** Verstärkung (dB) der Kurve c bei f; null = noch keine Werte */
        function gainAt(f, c) {
            var sum = 0, any = false, i, f0, gn;
            if (eq === 'lp' || eq === 'hp') {
                return num('frequency') === null || num('slope') === null ? null
                    : on('bypass') ? 0 : shape.pass(f, num('frequency'), num('slope'), val.filterType, eq === 'hp');
            }
            if (eq === 'lowshelf' || eq === 'highshelf') {
                return num('frequency') === null || num('gain') === null ? null
                    : on('bypass') ? 0 : shape.shelf(f, num('frequency'), num('gain'), eq === 'highshelf');
            }
            if (eq === 'xover') {
                for (i = 1; i <= 2; i++) {            // Filter 1: untere Grenze (Hochpass), 2: obere
                    var ix = c + ' ' + i;
                    f0 = num('frequency' + ix);
                    if (f0 === null || num('slope' + ix) === null || f0 <= F1 || f0 >= F2) { continue; }
                    any = true;
                    sum += shape.pass(f, f0, num('slope' + ix), val['filterType' + ix], i === 1);
                }
                return any ? sum : null;
            }
            for (i = 1; i <= bands; i++) {
                gn = num('gain' + i);
                if (gn === null) { continue; }
                any = true;
                if (!gn || on('bypass' + i) || on('bypassAll')) { continue; }
                var b = eq === 'geq' ? geqBand(i, bands) : [num('frequency' + i), num('bandwidth' + i)];
                if (b[0] && b[1]) { sum += shape.peak(f, b[0], gn, b[1]); }
            }
            return any ? sum : null;
        }
        function draw() {
            timer = null;
            var n = eq === 'xover' ? bands : 1;
            while (paths.length < n) { paths.push(svg('path', { 'class': 'cv-graph-line is-band-' + (paths.length + 1) }, s)); }
            for (var c = 1; c <= n; c++) {
                var d = '';
                for (var i = 0; i <= POINTS; i++) {
                    var f = F1 * Math.pow(F2 / F1, i / POINTS), v = gainAt(f, c);
                    if (v === null) { d = ''; break; }
                    d += (i ? 'L' : 'M') + (i / POINTS * W).toFixed(1) + ' ' + py(v).toFixed(1);
                }
                paths[c - 1].setAttribute('d', d);
            }
        }

        if (eq === 'lp' || eq === 'hp') {
            ['frequency', 'slope', 'filterType', 'bypass'].forEach(function (a) { watch(a, ''); });
        } else if (eq === 'lowshelf' || eq === 'highshelf') {
            ['frequency', 'gain', 'bypass'].forEach(function (a) { watch(a, ''); });
        } else if (eq === 'allpass') {
            el('span', 'cv-graph-note', node, tr('Pegel bleibt gleich, nur die Phase ändert sich'));
            svg('path', { 'class': 'cv-graph-line', d: 'M0 ' + py(0) + 'L' + W + ' ' + py(0) }, s);
        } else if (eq === 'peq' || eq === 'geq' || eq === 'fbs' || eq === 'xover') {
            if (eq !== 'xover') { watch('bypassAll', ''); }
            watch('numBands', '', function (v) {
                var n = Math.min(64, parseInt(v, 10) || 0);
                while (bands < n) {
                    bands++;
                    if (eq === 'xover') {
                        for (var i = 1; i <= 2; i++) {
                            watch('frequency', bands + ' ' + i);
                            watch('slope', bands + ' ' + i);
                            watch('filterType', bands + ' ' + i);
                        }
                        continue;
                    }
                    watch('gain', String(bands));
                    watch('bypass', String(bands));
                    if (eq !== 'geq') { watch('frequency', String(bands)); watch('bandwidth', String(bands)); }
                }
            });
        }
        return function () {
            clearTimeout(timer);
            for (var i = 0; i < unsubs.length; i++) { unsubs[i](); }
        };
    };
})(window);
