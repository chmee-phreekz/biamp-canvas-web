/*
 * "Oberfläche optimieren": bereitet die gelesene Canvas-Datei für die Bedienung
 * auf Tablet und Bildschirm auf. Die Originaldatei bleibt unverändert, es wird
 * nur eine Kopie der Daten angepasst, bevor sie dargestellt wird.
 *
 *  1. Leere Seiten (nur Rahmen/Beschriftung, nichts zu bedienen) werden ausgeblendet.
 *  2. Kanten, die fast übereinander liegen (bis 4 px), werden bündig ausgerichtet.
 *  3. Der Inhalt jeder Seite wird vergrößert, bis er die Fläche unter der
 *     Seitenwahl ausfüllt (höchstens 1,6-fach, Seitenverhältnis bleibt).
 *  4. Schriften werden mitvergrößert, mindestens 11 px.
 *  5. Der große Rahmen um die Seite entfällt.
 *  Touch-Flächen (Fader-Knopf, LEDs, Taster) vergrößert canvas.css über .is-optimized.
 */
(function (global) {
    'use strict';

    var SNAP = 4, MAX_SCALE = 1.6, MARGIN = 16, MIN_FONT = 11;
    var INTERACTIVE = { fader: 1, toggle: 1, edit: 1, editspin: 1, meter: 1, grid: 1, matrix: 1, button: 1 };

    function copy(o) { return JSON.parse(JSON.stringify(o)); }

    function isFullFrame(o, data) {
        return o.t === 'frame' && o.x <= 2 && o.y <= 2 && o.w >= data.width - 10 && o.h >= data.height - 10;
    }

    /** Werte, die nah beieinander liegen, auf den häufigsten Wert der Gruppe setzen. */
    function snapValues(values) {
        var sorted = values.slice().sort(function (a, b) { return a - b; });
        var map = {}, group = [], i;
        function flush() {
            if (!group.length) { return; }
            var count = {}, best = group[0], bestN = 0;
            for (var k = 0; k < group.length; k++) {
                count[group[k]] = (count[group[k]] || 0) + 1;
                if (count[group[k]] > bestN) { bestN = count[group[k]]; best = group[k]; }
            }
            for (k = 0; k < group.length; k++) { map[group[k]] = best; }
            group = [];
        }
        for (i = 0; i < sorted.length; i++) {
            if (group.length && sorted[i] - group[0] > SNAP) { flush(); }
            group.push(sorted[i]);
        }
        flush();
        return map;
    }

    function alignView(objects) {
        var list = [], i;
        for (i = 0; i < objects.length; i++) {
            if (objects[i].t !== 'pager' && objects[i].t !== 'frame') { list.push(objects[i]); }
        }
        var lefts = [], rights = [], tops = [], bottoms = [];
        for (i = 0; i < list.length; i++) {
            var o = list[i];
            lefts.push(o.x); rights.push(o.x + o.w); tops.push(o.y); bottoms.push(o.y + o.h);
        }
        // linke und rechte Kanten gemeinsam ausrichten (z. B. Fader unter Mute-Taste)
        var mx = snapValues(lefts.concat(rights)), my = snapValues(tops.concat(bottoms));
        for (i = 0; i < list.length; i++) {
            var p = list[i];
            var l = mx[p.x], r = mx[p.x + p.w], t = my[p.y], b = my[p.y + p.h];
            if (r - l >= 4) { p.x = l; p.w = r - l; }
            if (b - t >= 4) { p.y = t; p.h = b - t; }
        }
    }

    function fitView(view, data) {
        var pagerBottom = 0, i, o;
        var content = [];
        for (i = 0; i < view.objects.length; i++) {
            o = view.objects[i];
            if (o.t === 'pager') { pagerBottom = Math.max(pagerBottom, o.y + o.h); }
            else { content.push(o); }
        }
        if (!content.length) { return; }
        var minX = Infinity, minY = Infinity, maxX = -Infinity, maxY = -Infinity;
        for (i = 0; i < content.length; i++) {
            o = content[i];
            minX = Math.min(minX, o.x); minY = Math.min(minY, o.y);
            maxX = Math.max(maxX, o.x + o.w); maxY = Math.max(maxY, o.y + o.h);
        }
        var areaX = MARGIN, areaY = pagerBottom + MARGIN;
        var areaW = data.width - 2 * MARGIN, areaH = data.height - areaY - MARGIN;
        var bw = maxX - minX, bh = maxY - minY;
        if (bw <= 0 || bh <= 0) { return; }
        var s = Math.min(areaW / bw, areaH / bh, MAX_SCALE);
        if (s < 0.5) { s = 0.5; }
        var offX = areaX + (areaW - bw * s) / 2;
        var offY = areaY + Math.max(0, (areaH - bh * s) / 2) * 0.4; // eher oben als mittig
        for (i = 0; i < content.length; i++) {
            o = content[i];
            var x1 = offX + (o.x - minX) * s, y1 = offY + (o.y - minY) * s;
            var x2 = offX + (o.x + o.w - minX) * s, y2 = offY + (o.y + o.h - minY) * s;
            o.x = Math.round(x1); o.y = Math.round(y1);
            o.w = Math.round(x2) - o.x; o.h = Math.round(y2) - o.y;
            if (o.font) { o.font.s = Math.max(MIN_FONT, Math.round(o.font.s * Math.min(s, 1.35))); }
        }
        view.scale = s;
    }

    /**
     * opts.aspect (optional): Höhe/Breite des Bildschirms. Die Bühne bekommt dann
     * dieses Seitenverhältnis (Breite bleibt), damit die Seite den Bildschirm füllt.
     */
    function optimize(input, opts) {
        var data = copy(input);
        opts = opts || {};
        var keep = {}, views = [], i, j;

        for (i = 0; i < data.views.length; i++) {
            var v = data.views[i], useful = false;
            for (j = 0; j < v.objects.length; j++) {
                if (INTERACTIVE[v.objects[j].t]) { useful = true; break; }
            }
            if (useful) { keep[v.id] = true; views.push(v); }
        }
        if (!views.length) { return data; }
        data.views = views;
        var frameRef = { width: data.width, height: data.height };
        if (opts.aspect > 0) {
            data.height = Math.max(600, Math.min(4000, Math.round(data.width * opts.aspect)));
        }

        for (i = 0; i < views.length; i++) {
            var list = [];
            for (j = 0; j < views[i].objects.length; j++) {
                var o = views[i].objects[j];
                if (isFullFrame(o, frameRef)) { continue; }
                if (o.t === 'pager' && o.pages) {
                    o.pages = o.pages.filter(function (p) { return keep[p.id]; });
                    o.x = 0; o.w = data.width;
                }
                if (o.font && o.font.s < MIN_FONT && o.t !== 'meter' && o.t !== 'fader') { o.font.s = MIN_FONT; }
                list.push(o);
            }
            views[i].objects = list;
            alignView(list);
            fitView(views[i], data);
        }
        data.optimized = true;
        return data;
    }

    global.CanvasOptimizer = { optimize: optimize };
})(window);
