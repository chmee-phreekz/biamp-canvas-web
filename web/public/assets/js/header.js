/*
 * Kopfzeile der Bedienoberfläche: Seite wählen, optimierte Ansicht an/aus,
 * Größe (Einpassen / Bildschirm füllen / Breite füllen), Design, Vollbild,
 * Kopfzeile ausblenden. Alle Wahlen gelten pro Gerät (localStorage).
 */
(function (global) {
    'use strict';

    var KEY = 'tw_view_prefs';

    function load() {
        try { return JSON.parse(global.localStorage.getItem(KEY)) || {}; } catch (e) { return {}; }
    }
    function save(p) {
        try { global.localStorage.setItem(KEY, JSON.stringify(p)); } catch (e) { /* privat / voll */ }
    }
    function $(id) { return document.getElementById(id); }

    function CanvasHeader(o) {
        var prefs = load();
        var body = document.body, header = $('header');
        var selView = $('hView'), chkOpt = $('hOptimize'), selMode = $('hMode');
        var raw = null, app = null, lastAspect = 0, lastWidth = 0;

        function optimized() {
            if (raw && raw.editor) { return true; }   // im Editor gebaut, hat nur diese Ansicht
            if (o.forceOptimize !== null && o.forceOptimize !== undefined) { return o.forceOptimize; }
            return typeof prefs.optimize === 'boolean' ? prefs.optimize : o.optimizeDefault;
        }
        function mode() {
            var m = prefs.mode || (optimized() ? 'fill' : 'fit');
            if (m === 'fill' && !optimized()) { m = 'fit'; }   // Füllen braucht die optimierte Ansicht
            return m;
        }
        // Füllen: Bühne hat schon das Seitenverhältnis des Fensters, also auf Breite skalieren
        function appMode() {
            if (mode() !== 'fill') { return mode(); }
            return raw && raw.editor && !flows() ? 'fit' : 'width';   // Editor-Seiten: ganze Seite zeigen
        }
        // Hochformat oder schmal: Karten umbrechen statt winzig skalieren
        function flows() { return aspect() > 0.85 || o.app.clientWidth < 900; }
        function aspect() {
            var r = o.app;
            return r.clientWidth > 0 ? r.clientHeight / r.clientWidth : 0;
        }
        function headerHeight() {
            var hidden = !!prefs.hideHeader;
            body.classList.toggle('has-header', !hidden);
            body.style.setProperty('--cv-header-h', hidden ? '0px' : header.offsetHeight + 'px');
        }

        function build() {
            if (!global.CanvasOptimizer || !optimized()) { return raw; }
            var opts = {};
            if (mode() === 'fill') {
                lastAspect = aspect(); lastWidth = o.app.clientWidth; opts.aspect = lastAspect;
                opts.viewWidth = o.app.clientWidth;
                opts.flow = flows();
            }
            return global.CanvasOptimizer.optimize(raw, opts);
        }

        function rebuild() {
            if (!raw) { return; }
            var data = build();
            if (!app) {
                app = global.canvasApp = new global.CanvasApp(o.app, data, o.conn, {
                    mode: appMode(),
                    onView: function (v) { selView.value = String(v.id); },
                    onResize: resized
                });
            } else {
                app.opts.mode = appMode();
                app.setData(data);
            }
            fillViews(data);
            sync();
        }

        function resized() {
            headerHeight();
            // Im Füll-Modus hängt das Layout vom Seitenverhältnis ab
            if (app && mode() === 'fill' && (Math.abs(aspect() - lastAspect) > 0.02 || o.app.clientWidth !== lastWidth)) { rebuild(); }
            else if (app) { app.fit(); }
        }

        function fillViews(data) {
            selView.innerHTML = '';
            for (var i = 0; i < data.views.length; i++) {
                var op = document.createElement('option');
                op.value = String(data.views[i].id);
                op.textContent = data.views[i].name;
                selView.appendChild(op);
            }
            if (app && app.viewId !== null) { selView.value = String(app.viewId); }
        }

        function sync() {
            chkOpt.checked = optimized();
            chkOpt.parentNode.style.display = raw && raw.editor ? 'none' : '';
            chkOpt.disabled = o.forceOptimize !== null && o.forceOptimize !== undefined;
            selMode.value = mode();
            selMode.querySelector('option[value=fill]').disabled = !optimized();
        }

        selView.addEventListener('change', function () {
            if (app) { app.showView(parseInt(selView.value, 10)); }
        });
        chkOpt.addEventListener('change', function () {
            prefs.optimize = chkOpt.checked; save(prefs); rebuild();
        });
        selMode.addEventListener('change', function () {
            prefs.mode = selMode.value; save(prefs);
            if (selMode.value === 'fill' || lastAspect) { lastAspect = 0; rebuild(); }
            else if (app) { app.setMode(appMode()); sync(); }
        });

        // Vollbild (nicht jedes Gerät kann das, z. B. iPhone-Safari)
        var full = $('hFull');
        var de = document.documentElement;
        var req = de.requestFullscreen || de.webkitRequestFullscreen;
        if (!req) { full.style.display = 'none'; }
        full.addEventListener('click', function () {
            var cur = document.fullscreenElement || document.webkitFullscreenElement;
            if (cur) { (document.exitFullscreen || document.webkitExitFullscreen).call(document); }
            else { req.call(de); }
        });

        $('hHide').addEventListener('click', function () { prefs.hideHeader = true; save(prefs); resized(); });
        $('hShow').addEventListener('click', function () { prefs.hideHeader = false; save(prefs); resized(); });

        headerHeight();
        sync();
        // Kopfzeile kann umbrechen (schmale Geräte, Schriften laden nach)
        if (global.ResizeObserver) {
            var lastH = header.offsetHeight;
            new global.ResizeObserver(function () {
                if (header.offsetHeight !== lastH) { lastH = header.offsetHeight; resized(); }
            }).observe(header);
        }

        return {
            start: function (data) { raw = data; rebuild(); }
        };
    }

    global.CanvasHeader = CanvasHeader;
})(window);
