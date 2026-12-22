/* Verbindungsanzeige oben rechts auf den Verwaltungsseiten. */
(function (global) {
    'use strict';

    function bindStatus(conn, el) {
        conn.onStatus(function (state, text, info) {
            el.className = 'status ' + state;
            el.textContent = '';
            if (info.configured) { el.textContent = text; return; }
            var a = document.createElement('a');
            a.href = 'settings.php';
            a.textContent = tr('Tesira-IP einstellen');
            el.appendChild(a);
        });
    }

    global.bindStatus = bindStatus;

    // Seiten ohne eigene Verbindung (z. B. Einstellungen); die Testseite meldet sich selbst an
    var el = document.getElementById('status');
    if (el && !el.hasAttribute('data-own')) { bindStatus(new global.TesiraConnection(), el); }
})(window);
