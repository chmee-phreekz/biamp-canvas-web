/* Testseite: verbindet Fader, Mute und Meter mit den eingetragenen Instance Tags. */
(function () {
    'use strict';

    var conn = new TesiraConnection();
    var form = document.getElementById('config');
    var statusEl = document.getElementById('status');
    var logEl = document.getElementById('log');
    var current = [];

    function log(text) {
        var time = new Date().toLocaleTimeString();
        logEl.textContent = '[' + time + '] ' + text + '\n' + logEl.textContent.slice(0, 20000);
    }

    conn.onStatus(function (bridgeOpen, tesiraOk, host) {
        if (!bridgeOpen) {
            statusEl.className = 'status off';
            statusEl.textContent = 'Brücke nicht erreichbar';
        } else if (!tesiraOk) {
            statusEl.className = 'status warn';
            statusEl.textContent = 'Warte auf Tesira' + (host ? ' (' + host + ')' : '');
        } else {
            statusEl.className = 'status on';
            statusEl.textContent = 'Verbunden mit ' + host;
        }
    });
    conn.onError(function (msg) { log('Fehler: ' + msg); });

    // gespeicherte Einstellungen laden
    var saved = {};
    try { saved = JSON.parse(localStorage.getItem('tesiraTest') || '{}'); } catch (e) { saved = {}; }
    for (var name in saved) {
        if (saved.hasOwnProperty(name) && form.elements[name]) {
            form.elements[name].value = saved[name];
        }
    }

    function build() {
        var i;
        for (i = 0; i < current.length; i++) { current[i].destroy(); }
        current = [];

        var cfg = {
            levelTag: form.elements.levelTag.value.trim(),
            levelIndex: form.elements.levelIndex.value.trim(),
            meterTag: form.elements.meterTag.value.trim(),
            meterIndex: form.elements.meterIndex.value.trim()
        };
        try { localStorage.setItem('tesiraTest', JSON.stringify(cfg)); } catch (e) { /* privat */ }

        document.getElementById('levelTitle').textContent = cfg.levelTag + ' / ' + cfg.levelIndex;
        document.getElementById('meterTitle').textContent = cfg.meterTag + ' / ' + cfg.meterIndex;

        if (cfg.levelTag) {
            var fader = new Controls.Fader(conn, document.getElementById('faderBox'),
                { tag: cfg.levelTag, attr: 'level', index: cfg.levelIndex });
            current.push(fader);
            current.push(new Controls.ToggleButton(conn, document.getElementById('muteBox'),
                { tag: cfg.levelTag, attr: 'mute', index: cfg.levelIndex, text: 'Mute' }));

            // Bereich des Level-Blocks abfragen
            var range = {};
            var applyRange = function () {
                if (typeof range.min === 'number' && typeof range.max === 'number') {
                    fader.setRange(range.min, range.max);
                    log('Bereich ' + cfg.levelTag + ': ' + range.min + ' … ' + range.max + ' dB');
                }
            };
            conn.get(cfg.levelTag, 'minLevel', cfg.levelIndex, function (ok, v) { if (ok) { range.min = v; applyRange(); } });
            conn.get(cfg.levelTag, 'maxLevel', cfg.levelIndex, function (ok, v) { if (ok) { range.max = v; applyRange(); } });
        }
        if (cfg.meterTag) {
            current.push(new Controls.Meter(conn, document.getElementById('meterBox'),
                { tag: cfg.meterTag, attr: 'level', index: cfg.meterIndex }));
        }
    }

    form.addEventListener('submit', function (ev) {
        ev.preventDefault();
        build();
    });

    // Bereich neu holen, sobald der Tesira (wieder) da ist
    var wasOk = false;
    conn.onStatus(function (open, ok) {
        if (ok && !wasOk) { build(); }
        wasOk = ok;
    });

    document.getElementById('console').addEventListener('submit', function (ev) {
        ev.preventDefault();
        var input = this.elements.cmd;
        var cmd = input.value.trim();
        if (!cmd) { return; }
        log('> ' + cmd);
        conn.raw(cmd, function (ok, value, line) { log((ok ? '' : '✗ ') + line); });
        input.select();
    });

    build();
})();
