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

    var SNAP = 4, MAX_SCALE = 1.6, MARGIN = 16, MIN_FONT = 11, CARD_PAD = 10, CARD_HEAD = 30, GAP = 18;
    var INTERACTIVE = { fader: 1, toggle: 1, edit: 1, editspin: 1, meter: 1, grid: 1, matrix: 1, button: 1, lamp: 1, graph: 1 };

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

    /* ---------- Karten: zusammengehörige Elemente (Kanalzug, Gruppe) ---------- */

    function gap(a, b) {
        return {
            x: Math.max(0, Math.max(a.x, b.x) - Math.min(a.x + a.w, b.x + b.w)),
            y: Math.max(0, Math.max(a.y, b.y) - Math.min(a.y + a.h, b.y + b.h)),
            ox: Math.min(a.x + a.w, b.x + b.w) - Math.max(a.x, b.x)
        };
    }
    function inside(o, c) {
        var cx = o.x + o.w / 2, cy = o.y + o.h / 2;
        return o !== c && cx > c.x && cx < c.x + c.w && cy > c.y && cy < c.y + c.h && o.w * o.h < c.w * c.h;
    }
    function isContainer(o) { return o.t === 'group' || (o.t === 'frame'); }

    /**
     * Fasst Elemente zu Karten zusammen:
     *  - alles innerhalb einer Gruppe/eines Rahmens gehört zu dessen Karte,
     *  - Elemente, die sich berühren (bis 6 px), oder die untereinander in einer
     *    Spalte stehen (bis 40 px Abstand), gehören zusammen.
     * Gruppen-Beschriftungen werden zum Kartentitel.
     * strict: Inhalte verschiedener Gruppen bleiben getrennt, auch wenn sie dicht beieinander liegen.
     */
    function buildCards(objects, strict) {
        var n = objects.length, parent = [], i, j;
        for (i = 0; i < n; i++) { parent.push(i); }
        function find(i) { while (parent[i] !== i) { parent[i] = parent[parent[i]]; i = parent[i]; } return i; }
        function unite(a, b) { parent[find(a)] = find(b); }

        var boxed = {};
        // Gruppen/Rahmen, die nichts enthalten, sind nur Beschriftungen
        for (i = 0; i < n; i++) {
            var c = objects[i];
            c._box = false;
            if (isContainer(c)) {
                for (j = 0; j < n; j++) { if (inside(objects[j], c)) { unite(i, j); c._box = true; boxed[j] = 1; } }
            }
        }
        for (i = 0; i < n; i++) {
            for (j = i + 1; j < n; j++) {
                var a = objects[i], b = objects[j];
                if (a._box || b._box) { continue; }
                if (strict && (boxed[i] || boxed[j]) && find(i) !== find(j)) { continue; }
                var g = gap(a, b);
                var oy = Math.min(a.y + a.h, b.y + b.h) - Math.max(a.y, b.y);
                if ((g.x <= 6 && g.y <= 6) ||
                    (g.ox >= 0.5 * Math.min(a.w, b.w) && g.y <= 40) ||               // untereinander
                    (oy >= 0.5 * Math.min(a.h, b.h) && g.x <= 2 * CARD_PAD + 4)) {     // dicht nebeneinander
                    unite(i, j);
                }
            }
        }
        var map = {}, cards = [];
        for (i = 0; i < n; i++) {
            var r = find(i);
            if (!map[r]) { map[r] = { members: [], title: '', container: null }; cards.push(map[r]); }
            map[r].members.push(objects[i]);
        }
        for (i = 0; i < cards.length; i++) {
            var card = cards[i], members = [], box = null, interactive = false;
            // größter Container = Karte, seine Beschriftung = Titel
            for (j = 0; j < card.members.length; j++) {
                var m = card.members[j];
                if (m._box && (!card.container || m.w * m.h > card.container.w * card.container.h)) { card.container = m; }
            }
            var capBox = null;
            for (j = 0; j < card.members.length; j++) {
                m = card.members[j];
                if (m._box && m.t === 'group' && m.cap && (!capBox || m.w * m.h > capBox.w * capBox.h)) { capBox = m; }
            }
            if (capBox) { card.title = capBox.cap; }
            for (j = 0; j < card.members.length; j++) {
                m = card.members[j];
                if (m === card.container || m === capBox) { continue; }
                if (m._box && (m.t === 'frame' || !m.cap)) { continue; }   // Rahmen werden zur Karte
                members.push(m);
                if (INTERACTIVE[m.t]) { interactive = true; }
            }
            card.members = members;
            card.plain = !interactive;
            for (j = 0; j < members.length; j++) {
                m = members[j];
                if (!box) { box = { x: m.x, y: m.y, r: m.x + m.w, b: m.y + m.h }; continue; }
                box.x = Math.min(box.x, m.x); box.y = Math.min(box.y, m.y);
                box.r = Math.max(box.r, m.x + m.w); box.b = Math.max(box.b, m.y + m.h);
            }
            if (!box) { card.members = []; continue; }
            card.x = box.x; card.y = box.y; card.w = box.r - box.x; card.h = box.b - box.y;
        }
        cards = cards.filter(function (c) { return c.members.length; });
        // Innenabstand und Titelzeile: Inhalt wird innerhalb der Karte verschoben
        for (i = 0; i < cards.length; i++) {
            var k = cards[i];
            k.pad = k.plain ? 0 : CARD_PAD;
            k.head = k.title ? CARD_HEAD : 0;
            k.cx = k.x; k.cy = k.y;                 // Ursprung des Inhalts
            k.ix = 0;                               // Einrückung des Inhalts (breiter Titel)
            if (k.title) {
                var need = k.title.length * 9 + 32 - 2 * k.pad;
                if (k.w < need) { k.ix = (need - k.w) / 2; k.x -= k.ix; k.w = need; }
            }
            k.x -= k.pad; k.y -= k.pad + k.head;
            k.w += 2 * k.pad; k.h += 2 * k.pad + k.head;
        }
        return cards;
    }

    /** Karte samt Inhalt verschieben/skalieren. */
    function placeCard(card, x, y, s) {
        for (var i = 0; i < card.members.length; i++) {
            var o = card.members[i];
            var x1 = x + (card.pad + card.ix + (o.x - card.cx)) * s, y1 = y + (card.pad + card.head + (o.y - card.cy)) * s;
            var x2 = x1 + o.w * s, y2 = y1 + o.h * s;
            o.x = Math.round(x1); o.y = Math.round(y1);
            o.w = Math.round(x2) - o.x; o.h = Math.round(y2) - o.y;
            if (o.font && !o._fs) { o.font.s = Math.max(MIN_FONT, Math.round(o.font.s * Math.min(s, 1.35))); o._fs = 1; }
        }
        card.x = Math.round(x); card.y = Math.round(y);
        card.w = Math.round(card.w * s); card.h = Math.round(card.h * s);
        card.cx = card.x; card.cy = card.y;
        card.head = Math.round(card.head * s); card.pad = Math.round(card.pad * s);
        // Positionen der Mitglieder sind jetzt absolut; cx/cy so setzen, dass placeCard erneut ginge
        card.ix = Math.round(card.ix * s);
        card.cx = card.x + card.pad + card.ix; card.cy = card.y + card.pad + card.head;
    }

    /** Ausgabeformat für den Renderer */
    function cardOut(c) {
        return { x: c.x, y: c.y, w: c.w, h: c.h, title: c.title, head: c.head, plain: c.plain };
    }

    function pagerBottom(view) {
        var pb = 0;
        for (var i = 0; i < view.objects.length; i++) {
            var o = view.objects[i];
            if (o.t === 'pager') { pb = Math.max(pb, o.y + o.h); }
        }
        return pb;
    }

    /** Anordnung wie im Original, als Ganzes auf die freie Fläche skaliert. */
    function layoutKeep(view, cards, data) {
        if (!cards.length) { return; }
        // Platz für Innenabstand und Titel schaffen, ohne die Anordnung zu ändern:
        // Karten bleiben möglichst an ihrer Stelle und rücken nur so weit nach unten
        // bzw. rechts, dass zu Nachbarn darüber/links immer GAP Abstand bleibt.
        var i, c, j, d;
        for (i = 0; i < cards.length; i++) {
            c = cards[i];
            c.cw = c.w - 2 * c.pad - 2 * c.ix; c.ch = c.h - 2 * c.pad - c.head;
            c.ox = c.x; c.oy = c.y;   // gewünschte Lage (Original)
        }
        var byY = cards.slice().sort(function (p, q) { return p.cy - q.cy; });
        for (i = 0; i < byY.length; i++) {
            c = byY[i];
            for (j = 0; j < i; j++) {
                d = byY[j];
                var xo = d.ox < c.ox + c.w + GAP && c.ox < d.ox + d.w + GAP;
                if (xo && d.cy + d.ch <= c.cy) { c.y = Math.max(c.y, d.y + d.h + GAP); }
            }
        }
        var byX = cards.slice().sort(function (p, q) { return p.cx - q.cx; });
        for (i = 0; i < byX.length; i++) {
            c = byX[i];
            for (j = 0; j < i; j++) {
                d = byX[j];
                var yo = d.y < c.y + c.h + GAP && c.y < d.y + d.h + GAP;
                if (yo && d.cx + d.cw <= c.cx) { c.x = Math.max(c.x, d.x + d.w + GAP); }
            }
        }
        var minX = Infinity, minY = Infinity, maxX = -Infinity, maxY = -Infinity;
        for (i = 0; i < cards.length; i++) {
            c = cards[i];
            minX = Math.min(minX, c.x); minY = Math.min(minY, c.y);
            maxX = Math.max(maxX, c.x + c.w); maxY = Math.max(maxY, c.y + c.h);
        }
        var areaY = pagerBottom(view) + MARGIN;
        var areaW = data.width - 2 * MARGIN, areaH = data.height - areaY - MARGIN;
        var bw = maxX - minX, bh = maxY - minY;
        var s = Math.max(0.5, Math.min(areaW / bw, areaH / bh, MAX_SCALE));
        var offX = MARGIN + (areaW - bw * s) / 2;
        var offY = areaY + Math.max(0, (areaH - bh * s) / 2) * 0.4;
        for (i = 0; i < cards.length; i++) {
            c = cards[i];
            placeCard(c, offX + (c.x - minX) * s, offY + (c.y - minY) * s, s);
        }
        view.scale = s;
    }

    /** Karten in Lesereihenfolge */
    function readingOrder(cards) {
        var rest = cards.slice().sort(function (a, b) { return a.y - b.y; }), out = [];
        while (rest.length) {
            var top = rest[0], band = [], keep = [];
            for (var i = 0; i < rest.length; i++) {
                var c = rest[i];
                if (c.y < top.y + top.h * 0.5) { band.push(c); } else { keep.push(c); }
            }
            band.sort(function (a, b) { return a.x - b.x; });
            out = out.concat(band);
            rest = keep;
        }
        return out;
    }

    /** Zeilenweise packen; liefert Positionen und Höhe für Breite W */
    function pack(cards, W, s) {
        var x = 0, y = 0, rowH = 0, rows = [], row = [], pos = [];
        for (var i = 0; i < cards.length; i++) {
            var w = cards[i].w * s, h = cards[i].h * s;
            if (x > 0 && x + w > W) { rows.push({ items: row, w: x - GAP, y: y }); y += rowH + GAP; x = 0; rowH = 0; row = []; }
            row.push({ c: cards[i], x: x });
            x += w + GAP; rowH = Math.max(rowH, h);
        }
        if (row.length) { rows.push({ items: row, w: x - GAP, y: y }); y += rowH; }
        for (i = 0; i < rows.length; i++) {
            var shift = (W - rows[i].w) / 2;   // Zeilen mittig
            for (var j = 0; j < rows[i].items.length; j++) {
                pos.push({ c: rows[i].items[j].c, x: rows[i].items[j].x + shift, y: rows[i].y });
            }
        }
        return { pos: pos, height: y };
    }

    /** Umbrechen für Hochformat/Handy: Karten fließen in Zeilen, senkrecht scrollbar. */
    function layoutFlow(view, cards, data, availH, normal) {
        if (!cards.length) { return; }
        var order = readingOrder(cards), top = pagerBottom(view) + MARGIN;
        var W = data.width - 2 * MARGIN, widest = 0, i, best = null;
        for (i = 0; i < order.length; i++) { widest = Math.max(widest, order[i].w); }
        var maxS = Math.min(MAX_SCALE, W / widest);
        // größte Skalierung, bei der alles ohne Scrollen passt; sonst 1 (bzw. so breit wie möglich)
        for (var s = maxS; s >= 0.7; s -= 0.05) {
            var p = pack(order, W, s);
            if (top + p.height + MARGIN <= availH) { best = { s: s, p: p }; break; }
        }
        if (!best) { var s1 = Math.min(normal || 1, maxS); best = { s: s1, p: pack(order, W, s1) }; }
        for (i = 0; i < best.p.pos.length; i++) {
            var q = best.p.pos[i];
            placeCard(q.c, MARGIN + q.x, top + q.y, best.s);
        }
        data.height = Math.max(availH, Math.round(top + best.p.height + MARGIN));
        view.height = data.height;
        view.scale = best.s;
    }

    /**
     * Oberfläche aus dem Editor: Karten und Abstände stehen schon fest und bleiben,
     * wie sie gebaut wurden. Nur im Hochformat/auf dem Handy brechen die Karten um.
     */
    function editorLayout(data, opts) {
        data.optimized = true;
        if (!opts.flow) { return data; }
        var baseW = data.width, maxH = 0;
        data.width = Math.max(640, Math.min(baseW, Math.round(opts.viewWidth / 0.62)));
        var baseH = Math.max(600, Math.min(4000, Math.round(data.width * opts.aspect)));
        for (var i = 0; i < data.views.length; i++) {
            var view = data.views[i], cards = [], j, o;
            for (j = 0; j < (view.cards || []).length; j++) {
                var c = view.cards[j];
                cards.push({ x: c.x, y: c.y, w: c.w, h: c.h, title: c.title, head: c.head || 0, pad: 0, ix: 0,
                    cx: c.x, cy: c.y + (c.head || 0), plain: !!c.plain, members: [] });
            }
            for (j = 0; j < view.objects.length; j++) {
                o = view.objects[j];
                if (o.t === 'pager') {
                    o.rows = Math.ceil(o.pages.length / Math.max(1, Math.floor(data.width / 150)));
                    o.x = 0; o.y = 0; o.w = data.width; o.h = 50 * o.rows;
                } else if (cards[o.panel]) { cards[o.panel].members.push(o); }
            }
            data.height = view.height = baseH;
            layoutFlow(view, cards, data, baseH);
            view.cards = cards.map(cardOut);
            maxH = Math.max(maxH, data.height);
        }
        data.height = maxH;
        return data;
    }

    /**
     * opts.aspect (optional): Höhe/Breite des Bildschirms. Die Bühne bekommt dann
     * dieses Seitenverhältnis (Breite bleibt), damit die Seite den Bildschirm füllt.
     */
    function optimize(input, opts) {
        var data = copy(input);
        opts = opts || {};
        if (data.editor) { return editorLayout(data, opts); }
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
        var flow = !!opts.flow;
        if (flow) {
            // schmaler Bildschirm: Bühnenbreite so wählen, dass Bedienelemente groß genug bleiben
            data.width = Math.max(640, Math.min(frameRef.width, Math.round(opts.viewWidth / 0.62)));
        }
        if (opts.aspect > 0) {
            data.height = Math.max(600, Math.min(4000, Math.round(data.width * opts.aspect)));
        }
        var baseH = data.height, maxH = baseH;

        for (i = 0; i < views.length; i++) {
            var list = [], pager = [];
            for (j = 0; j < views[i].objects.length; j++) {
                var o = views[i].objects[j];
                if (isFullFrame(o, frameRef)) { continue; }
                if (o.font && o.font.s < MIN_FONT && o.t !== 'meter' && o.t !== 'fader') { o.font.s = MIN_FONT; }
                if (o.t === 'pager' && o.pages) {
                    o.pages = o.pages.filter(function (p) { return keep[p.id]; });
                    o.x = 0; o.w = data.width;
                    // Reiter in mehreren Zeilen, wenn sie nicht nebeneinander passen
                    var perRow = Math.max(1, Math.floor(data.width / 150));
                    o.rows = Math.ceil(o.pages.length / perRow);
                    o.y = 0; o.h = 50 * o.rows;
                    pager.push(o);
                    continue;
                }
                list.push(o);
            }
            alignView(list);
            // Viel zu breite Seite (alles nebeneinander, ohne Rahmen): umbrechen statt winzig zeigen
            var wide = (views[i].width || 0) > frameRef.width * 1.5;
            var cards = buildCards(list, wide);
            views[i].objects = pager.slice();
            data.height = baseH;
            delete views[i].width; delete views[i].height;
            if (flow || wide) { layoutFlow(views[i], cards, data, baseH, wide && !flow ? 1.35 : 1); }
            else { layoutKeep(views[i], cards, data); }
            maxH = Math.max(maxH, data.height);
            views[i].cards = [];
            for (j = 0; j < cards.length; j++) {
                views[i].cards.push(cardOut(cards[j]));
                for (var k = 0; k < cards[j].members.length; k++) {
                    var m = cards[j].members[k];
                    delete m._fs; delete m._box;
                    m.panel = j;   // Karte des Elements (der Editor übernimmt sie als Bedienfeld)
                    if (!cards[j].plain) { m.card = true; }
                    views[i].objects.push(m);
                }
            }
        }
        // Bühne so hoch wie die längste Seite; kürzere Seiten bekommen ihre eigene Höhe
        data.height = maxH;
        data.optimized = true;
        return data;
    }

    global.CanvasOptimizer = { optimize: optimize };
})(window);
