/* Startet die Bedienoberfläche (index.php): Verbindung, Kopfzeile, Layout laden. */
(function () {
    'use strict';

    var conn = new TesiraConnection();
    var app = document.getElementById('app'), message = document.getElementById('message');
    var dots = [document.getElementById('status'), document.getElementById('status2')];

    conn.onStatus(function (state, text) {
        for (var i = 0; i < dots.length; i++) { dots[i].className = 'cv-status ' + state; dots[i].title = text; }
        app.classList.toggle('is-offline', state !== 'on');
    });

    var set = document.body.dataset;
    var ui = CanvasHeader({ app: app, conn: conn, optimizeDefault: set.optimize === '1',
        forceOptimize: set.forceOptimize ? set.forceOptimize === '1' : null });

    var xhr = new XMLHttpRequest();
    xhr.open('GET', 'api/canvas.php');
    xhr.onload = function () {
        var data = null;
        try { data = JSON.parse(xhr.responseText); } catch (e) { /* Meldung unten */ }
        if (xhr.status !== 200 || !data || !data.views) {
            message.textContent = (data && data.error) || tr('Oberfläche konnte nicht geladen werden.');
            message.appendChild(document.createElement('br'));
            var a = document.createElement('a');
            a.href = 'canvas.php';
            a.textContent = tr('Canvas-Datei hochladen');
            message.appendChild(a);
            return;
        }
        message.parentNode.removeChild(message);
        ui.start(data);
    };
    xhr.onerror = function () { message.textContent = tr('Server nicht erreichbar'); };
    xhr.send();
})();
