/*
 * Module aus einer Tesira-Datei für den Editor aufbereiten: Art, Titel und
 * Gruppen. Namen sind in jedem Projekt anders, deshalb werden nur gleiche
 * Anfänge zusammengefasst; es gibt keine festen Raum- oder Projektnamen.
 */
(function (global) {
    'use strict';

    var KIND = { Level: 'level', AudioMeter: 'meter', SourceSelector: 'select', Router: 'matrix', PresetButton: 'preset' };
    var TYPE_NAMES = {
        Level: tr('Pegel (Level)'), AudioMeter: 'Meter', SourceSelector: tr('Quellwahl'), Router: 'Router', PresetButton: 'Presets',
        'Mixer:standard': 'Standard Mixer', 'Mixer:matrix': 'Matrix Mixer', 'Mixer:auto': tr('Gain-Sharing-Mixer'),
        DanteInput: tr('Dante-Eingang'), DanteOutput: tr('Dante-Ausgang'), Output: tr('Ausgang'), Input: tr('Eingang'),
        ParleMic: tr('Parlé-Mikrofon'), Compressor: tr('Kompressor'), PassFilter: 'Filter'
    };
    var SUFFIX = /[\s_.\-]*(level|lvl|lev|select|selector|sel|meter|mtr)$/i;
    var GENERIC = /^(standard |matrix |auto )?(level|lvl|fader|mixer|router|select|selector|meter|presets?|preset ?buttons?)[\s\-]*\d*$/i;
    var order = typeof Intl !== 'undefined' ? new Intl.Collator('de', { numeric: true, sensitivity: 'base' }).compare
        : function (a, b) { return a < b ? -1 : a > b ? 1 : 0; };

    /** Teile eines Namens mit Endposition: "Nexus_BG2_Lvl" -> Nexus, BG, 2, Lvl */
    function parts(tag) {
        var re = /\d+|[A-ZÄÖÜ]+(?![a-zäöüß])|[A-ZÄÖÜ]?[a-zäöüß]+|[^\s_.\-:\/A-Za-z0-9ÄÖÜäöüß]+/g, m, out = [];
        while ((m = re.exec(tag))) { out.push({ k: m[0].toLowerCase(), end: m.index + m[0].length }); }
        return out;
    }

    /** Gleiche Anfänge zusammenfassen. Liefert [{label, items}], Einzelne zuletzt. */
    function byName(mods) {
        var list = mods.map(function (m) { return { m: m, p: parts(m.tag) }; }), groups = [], singles = [];
        function split(items, depth) {
            var map = {}, keys = [];
            items.forEach(function (it) {
                var k = it.p[depth] ? '$' + it.p[depth].k : '$';
                if (!map[k]) { map[k] = []; keys.push(k); }
                map[k].push(it);
            });
            keys.forEach(function (k) {
                var g = map[k], d = depth + 1;
                if (g.length < 2 || k === '$') { singles = singles.concat(g); return; }
                // gemeinsamen Anfang so weit wie möglich verlängern (AudioMeter statt Audio), Zahlen nicht
                while (g.every(function (it) { return it.p[d] && it.p[d].k === g[0].p[d].k && !/^\d/.test(it.p[d].k); })) { d++; }
                // Projektkürzel vor (fast) allen Namen: eine Ebene tiefer gruppieren
                var next = {}, big = 0;
                g.forEach(function (it) { var n = it.p[d] ? it.p[d].k : ''; next[n] = (next[n] || 0) + 1; if (n && !/^\d/.test(n) && next[n] === 2) { big++; } });
                if (g.length > 12 && g.length > mods.length * 0.6 && big > 1) { split(g, d); return; }
                groups.push({ label: g[0].m.tag.slice(0, g[0].p[d - 1].end), items: g.map(function (it) { return it.m; }) });
            });
        }
        split(list, 0);
        groups.sort(function (a, b) { return order(a.label, b.label); });
        if (singles.length) { groups.push({ label: tr('Einzelne Namen'), single: true, items: singles.map(function (it) { return it.m; }) }); }
        return groups;
    }

    function byType(mods) {
        var map = {}, keys = [], rank = ['Level', 'SourceSelector', 'AudioMeter', 'Mixer:standard', 'Mixer:matrix', 'Router', 'PresetButton'];
        mods.forEach(function (m) {
            var k = m.type + (m.mixer ? ':' + m.mixer : '');
            if (!Object.prototype.hasOwnProperty.call(map, k)) { map[k] = []; keys.push(k); }
            map[k].push(m);
        });
        function r(k) { var i = rank.indexOf(k); return i < 0 ? 99 : i; }
        keys.sort(function (a, b) { return r(a) - r(b) || order(TYPE_NAMES[a] || a, TYPE_NAMES[b] || b); });
        return keys.map(function (k) { return { label: Object.prototype.hasOwnProperty.call(TYPE_NAMES, k) ? TYPE_NAMES[k] : k, items: map[k] }; });
    }

    /** Ergänzt kind, title, info. kind = null: noch kein Bedienfeld vorhanden. */
    function prepare(mods) {
        mods.forEach(function (m) {
            m.label = m.label || '';
            m.kind = m.type === 'Mixer' ? (m.mixer && m.mixer !== 'auto' ? 'matrix' : null) : (KIND[m.type] || null);
            if (m.kind && !(m.channels || m.sources || m.inputs || m.presets)) { m.kind = null; }
            m.info = m.kind === 'level' ? (m.stereo ? tr('Fader + Mute, Stereo') : tr(m.channels.length > 1 ? '{0} Kanäle, Fader + Mute' : '{0} Kanal, Fader + Mute', m.channels.length))
                : m.kind === 'meter' ? tr('{0} Meter', m.channels.length)
                : m.kind === 'select' ? m.sources.join(', ')
                : m.kind === 'matrix' ? m.inputs.length + ' × ' + m.outputs.length
                : m.kind === 'preset' ? m.presets.map(function (p) { return p.name; }).join(', ') : tr('noch kein Bedienfeld');
        });
        mods.sort(function (a, b) { return order(a.tag, b.tag); });
        byName(mods).forEach(function (g) {
            g.items.forEach(function (m) {
                m.group = g.single ? '' : g.label;
                var rest = m.tag.slice(m.group.length), last = /[A-Za-zÄÖÜäöüß]+$/.exec(m.group);
                // "Studio_Aux" + "1_Lvl": die Zahl gehört zum letzten Wort, also "Aux1"
                if (/^\d/.test(rest) && last && last[0].length < m.group.length) { rest = last[0] + rest; }
                rest = rest.replace(/^[\s_.\-:]+/, '').replace(SUFFIX, '');
                var auto = /^\d*$/.test(rest) || rest.replace(/\d+$/, '') === m.type;   // nur durchnummeriert
                m.title = !auto ? rest.replace(/_/g, ' ') : (m.label && !GENERIC.test(m.label) ? m.label : m.kind === 'preset' ? 'Presets' : m.tag);
            });
        });
        return mods;
    }

    global.TesiraModules = { prepare: prepare, byName: byName, byType: byType, order: order };
})(window);
