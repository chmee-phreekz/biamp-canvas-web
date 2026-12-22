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
    [['Mixer:gating', tr('Gating-Automixer')], ['AecInput', tr('AEC-Eingang')], ['Aec', 'AEC'], ['Mute', 'Mute'], ['Invert', tr('Phase drehen (Invert)')],
        ['SignalPrstMeter', tr('Signalanzeige')], ['Leveler', 'Leveler'], ['NoiseGate', 'Noise Gate'], ['PeakLimiter', 'Peak Limiter'],
        ['Ducker', 'Ducker'], ['AGC', 'AGC'], ['Delay', 'Delay'], ['Crossover', 'Crossover'], ['ParametricEQ', tr('Parametrischer EQ')],
        ['GraphicEQ', tr('Grafischer EQ')], ['FeedbackSuppressor', 'Feedback Suppressor'], ['ShelfFilter', 'Shelf-Filter'],
        ['AllPassFilter', tr('Allpassfilter')], ['UberFilter', 'Uber Filter'],
        ['AecRef', tr('AEC-Referenz')], ['AINoiseReduction', 'AI Noise Reduction'], ['AutoMixerCombiner', 'Auto Mixer Combiner'],
        ['CommandString', 'Command String'], ['EventScheduler', 'Event Scheduler'], ['FrequencyShift', 'Frequency Shift'],
        ['ParleProcessing', 'Parlé Processing']].forEach(function (t) { TYPE_NAMES[t[0]] = t[1]; });

    /*
     * Bedienfelder aus Einzelteilen (kind "params"): je Modulart die Elemente mit TTP-Attribut.
     * Quelle: Attributtabellen des Tesira Text Protocol. poll = Attribut ohne Subscription,
     * die Brücke fragt es regelmäßig ab. Nur Attribute, die dort beschrieben sind.
     */
    function num(cap, attr, min, max, more) { return ext({ t: 'editspin', cap: cap, attr: attr, min: min, max: max, poll: true }, more); }
    function tog(cap, attr, more) { return ext({ t: 'toggle', cap: cap, attr: attr, poll: true }, more); }
    function lvl(attr, more) { return ext({ t: 'fader', attr: attr, min: -100, max: 12, poll: true }, more); }
    function ext(o, more) { for (var k in more) { if (more.hasOwnProperty(k)) { o[k] = more[k]; } } return o; }
    var SUB = { poll: undefined };   // abonnierbar
    function strip(title, items, ch) {
        items.forEach(function (i) { if (i.ch === undefined) { i.ch = ch; } });
        return { title: title, items: items };
    }
    function gainRed() { return { t: 'meter', cap: 'GR', attr: 'gainReduction', ch: 1, min: -30, max: 0 }; }

    /** m = Modul, ch = gewählte Kanäle. Liefert {cols: [{title, items}], eq: Kurvenart} oder null. */
    function panelSpec(m, ch) {
        function each(fn) { return ch.map(function (c) { return strip(m.channels[c - 1], fn(c), c); }); }
        var i, cols;
        switch (m.type) {
        case 'Mute': return { cols: each(function () { return [tog('Mute', 'mute', SUB)]; }) };
        case 'Invert': return { cols: each(function () { return [tog('Invert', 'invert', SUB)]; }) };
        case 'SignalPrstMeter': return { cols: each(function () { return [{ t: 'lamp', attr: 'present' }]; }) };
        case 'AecInput': return { cols: each(function () {
            return [{ t: 'lamp', cap: 'Peak', attr: 'peak' }, num('Gain (dB)', 'gain', 0, 66, { step: 6 }), tog('48 V', 'phantomPower', SUB)]; }) };
        case 'Aec': return { cols: each(function () { return [tog('Mute', 'mute', SUB), lvl('level', SUB)]; }) };
        case 'Mixer':
            if (m.mixer !== 'auto' && m.mixer !== 'gating') { return null; }
            var gating = m.mixer === 'gating', p = gating ? {} : SUB;
            cols = each(function () { return [tog('On', 'crosspoint', p), tog('Mute', 'inputMute', p), lvl(gating ? 'inputLevel' : 'channelLevel', p)]; });
            cols.push(strip(m.outputs[0] || 'Mix', [tog('Mute', 'outputMute', p), lvl('outputLevel', p)], ''));
            return { cols: cols };
        case 'Crossover':
            cols = [strip(tr('Eingang'), [tog('Mute', 'inputMute'), tog('Sync', 'synchronize'), lvl('inputLevel')], '')];
            for (i = 1; i <= m.bands; i++) {
                cols.push(strip(tr('Band {0}', i), [tog('Mute', 'outputMute'), tog('Invert', 'outputInvert'), lvl('outputLevel')], i));
            }
            return { eq: 'xover', cols: cols };
        case 'Leveler': return one([gainRed()], [num('Threshold (dBu)', 'threshold', -60, 24), num('Response (ms)', 'responseTime', 0.1, 40000, { step: 10 }), tog('Bypass', 'bypass')]);
        case 'NoiseGate': return one([gainRed()], [num('Threshold (dBu)', 'threshold', -60, 24), num('Attack (ms)', 'attackTime', 0.1, 2000),
            num('Release (ms)', 'releaseTime', 0.1, 40000, { step: 10 }), tog('Bypass', 'bypass')]);
        case 'Compressor': return one([gainRed()], [num('Attack (ms)', 'attackTime', 1, 2000), num('Release (ms)', 'releaseTime', 5, 10000, { step: 10 }),
            num('Make-up (dB)', 'makeupGain', 0, 12), tog('Bypass', 'bypass')]);
        case 'PeakLimiter': return one([{ t: 'lamp', cap: 'Limit', attr: 'activeLED', ch: 1 }, num('Threshold (dB)', 'threshold', -20, 28),
            num('Release (ms)', 'releaseTime', 1, 10000, { step: 10 }), tog('Bypass', 'bypass')]);
        case 'Ducker': return one([tog('Input Mute', 'inputMute'), lvl('inputLevel', { min: -100, max: 12 })], [tog('Sense Mute', 'senseMute'), lvl('senseLevel')],
            [num('Threshold (dBu)', 'threshold', -60, 24), num('Ducking (dB)', 'duckingLevel', -100, 0), num('Attack (ms)', 'attackTime', 0.1, 2000),
                num('Release (ms)', 'releaseTime', 0.1, 40000, { step: 10 }), tog('Bypass', 'bypass')]);
        case 'AGC': return one([num('Target (dB)', 'targetLevel', -20, 20), num('Max Gain (dB)', 'maxGain', 0, 30), num('Max Att. (dB)', 'maxAtten', 0, 30),
            num('Threshold (dBu)', 'minThreshold', -30, 20), tog('Limiter', 'limiter'), tog('Bypass', 'bypass')]);
        case 'Delay': return one([num('Delay (ms)', 'delay', 0, m.max || 2000), tog('Bypass', 'bypass')]);
        case 'PassFilter': return withEq(m.high ? 'hp' : 'lp', [num(tr('Frequenz (Hz)'), 'frequency', 20, 20000, { step: 10 }), tog('Bypass', 'bypass')]);
        case 'ShelfFilter': return withEq(m.high ? 'highshelf' : 'lowshelf', [num(tr('Frequenz (Hz)'), 'frequency', 20, 20000, { step: 10 }), num('Gain (dB)', 'gain', -30, 15), tog('Bypass', 'bypass')]);
        case 'ParametricEQ': return withEq('peq', [tog('Bypass', 'bypassAll')]);
        case 'GraphicEQ': return withEq('geq', [tog('Bypass', 'bypassAll')]);
        case 'FeedbackSuppressor': return withEq('fbs', [tog('Bypass', 'bypassAll')]);
        case 'AllPassFilter': case 'UberFilter': return one([tog('Bypass', 'bypassAll')]);
        }
        return null;
    }
    function one() { return { cols: [].map.call(arguments, function (items) { return strip('', items, ''); }) }; }
    function withEq(eq, items) { var s = one(items); s.eq = eq; return s; }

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
        var map = {}, keys = [], rank = ['Level', 'SourceSelector', 'AudioMeter', 'Mixer:standard', 'Mixer:matrix', 'Mixer:gating', 'Mixer:auto', 'Router', 'PresetButton', 'Mute'];
        mods.forEach(function (m) {
            var k = m.type + (m.mixer ? ':' + m.mixer : '');
            if (!Object.prototype.hasOwnProperty.call(map, k)) { map[k] = []; keys.push(k); }
            map[k].push(m);
        });
        function r(k) { var i = rank.indexOf(k); return i < 0 ? 99 : i; }
        keys.sort(function (a, b) { return r(a) - r(b) || order(TYPE_NAMES[a] || a, TYPE_NAMES[b] || b); });
        return keys.map(function (k) { return { label: Object.prototype.hasOwnProperty.call(TYPE_NAMES, k) ? TYPE_NAMES[k] : k, items: map[k] }; });
    }

    /** Kurztext für die Liste, z. B. "4 Kanäle · Mute, Pegel" */
    function describe(m, spec) {
        var seen = {}, list = [];
        if (spec.eq) { list.push(tr('Kurve')); }
        spec.cols.forEach(function (c) { c.items.forEach(function (i) {
            var cap = i.t === 'fader' ? tr('Pegel') : i.t === 'lamp' && !i.cap ? tr('Signal-LED') : i.cap.replace(/ \(.*/, '');
            if (!seen[cap]) { seen[cap] = 1; list.push(cap); }
        }); });
        return (m.channels ? tr(m.channels.length > 1 ? '{0} Kanäle' : '{0} Kanal', m.channels.length) + ' · ' : '') + list.join(', ');
    }

    /** Ergänzt kind, title, info. kind = null: noch kein Bedienfeld vorhanden. */
    function prepare(mods) {
        mods.forEach(function (m) {
            m.label = m.label || '';
            var auto = m.mixer === 'auto' || m.mixer === 'gating', spec = null;
            m.kind = m.type === 'Mixer' ? (m.mixer && !auto ? 'matrix' : null) : (KIND[m.type] || null);
            if (m.kind && !(m.channels || m.sources || m.inputs || m.presets)) { m.kind = null; }
            if (m.kind === 'preset') {
                m.presets = m.presets.filter(function (p) { return p.id > 0; });   // nicht belegte Tasten
                if (!m.presets.length) { m.kind = null; }
            } else if (!m.kind && !KIND[m.type]) {
                if (auto) { m.channels = m.inputs; }
                // Ohne gelesene Kanäle/Bänder kein Feld (unbekannter Dateiaufbau)
                if (!(m.type === 'Crossover' && !m.bands || /^(Mute|Invert|SignalPrstMeter|AecInput|Aec|Mixer)$/.test(m.type) && !m.channels
                    || /^(PassFilter|ShelfFilter)$/.test(m.type) && m.high === undefined)) { spec = panelSpec(m, m.channels ? [1] : []); }
                if (spec) { m.kind = 'params'; }
            }
            m.info = m.kind === 'level' ? (m.stereo ? tr('Fader + Mute, Stereo') : tr(m.channels.length > 1 ? '{0} Kanäle, Fader + Mute' : '{0} Kanal, Fader + Mute', m.channels.length))
                : m.kind === 'meter' ? tr('{0} Meter', m.channels.length)
                : m.kind === 'select' ? m.sources.join(', ')
                : m.kind === 'matrix' ? m.inputs.length + ' × ' + m.outputs.length
                : m.kind === 'preset' ? m.presets.map(function (p) { return p.name; }).join(', ')
                : spec ? describe(m, spec) : tr('noch kein Bedienfeld');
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

    global.TesiraModules = { prepare: prepare, byName: byName, byType: byType, order: order, spec: panelSpec };
})(window);
