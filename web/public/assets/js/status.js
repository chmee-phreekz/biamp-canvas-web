/* Verbindungsanzeige oben rechts, für alle Seiten. */
(function (global) {
    'use strict';

    function bindStatus(conn, el) {
        conn.onStatus(function (bridgeOpen, tesiraOk, host, configured) {
            if (!bridgeOpen) {
                el.className = 'status off';
                el.textContent = 'Brücke nicht erreichbar';
            } else if (configured === false) {
                el.className = 'status warn';
                el.innerHTML = '';
                var a = document.createElement('a');
                a.href = 'settings.php';
                a.textContent = 'Tesira-IP einstellen';
                el.appendChild(a);
            } else if (!tesiraOk) {
                el.className = 'status warn';
                el.textContent = 'Warte auf Tesira' + (host ? ' (' + host + ')' : '');
            } else {
                el.className = 'status on';
                el.textContent = 'Verbunden mit ' + host;
            }
        });
    }

    global.bindStatus = bindStatus;

    // Auf Seiten ohne eigene Verbindung (z. B. Einstellungen) selbst verbinden
    var el = document.getElementById('status');
    if (el && !global.TESIRA_PAGE_HAS_CONNECTION) {
        bindStatus(new global.TesiraConnection(), el);
    }
})(window);
