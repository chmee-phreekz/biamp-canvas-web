<?php
// Bedienoberfläche: zeigt die aktive Canvas-Datei.
header('Content-Type: text/html; charset=utf-8');
$v = '?v=3';
?><!DOCTYPE html>
<html lang="de" data-theme="canvas">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, user-scalable=no">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<title>Tesira Web</title>
<link rel="stylesheet" href="assets/css/canvas.css<?php echo $v; ?>">
<link rel="stylesheet" id="theme-css" href="assets/css/themes/canvas.css<?php echo $v; ?>">
<script>
// Theme: ?theme=name oder zuletzt gewählt (localStorage), Standard "canvas"
(function () {
    var m = /[?&]theme=([A-Za-z0-9_-]+)/.exec(location.search), t = null;
    try { t = m ? m[1] : localStorage.getItem('tesiraTheme'); if (m) { localStorage.setItem('tesiraTheme', m[1]); } } catch (e) {}
    if (t && t !== 'canvas') {
        document.documentElement.setAttribute('data-theme', t);
        document.getElementById('theme-css').href = 'assets/css/themes/' + t + '.css<?php echo $v; ?>';
    }
})();
</script>
</head>
<body class="cv-body">
<div id="app" class="cv-root">
    <div id="message" class="cv-message">Lade Oberfläche …</div>
</div>
<div class="cv-toolbar">
    <span id="status" class="cv-status off" title="Verbindung">●</span>
    <a href="canvas.php" class="cv-menu" title="Canvas-Dateien und Einstellungen">☰</a>
</div>

<script src="assets/js/tesira.js<?php echo $v; ?>"></script>
<script src="assets/js/canvas.js<?php echo $v; ?>"></script>
<script>
(function () {
    var conn = new TesiraConnection();
    var statusEl = document.getElementById('status');
    var app = document.getElementById('app');
    conn.onStatus(function (open, ok, host, configured) {
        statusEl.className = 'cv-status ' + (!open ? 'off' : (configured === false || !ok ? 'warn' : 'on'));
        statusEl.title = !open ? 'Brücke nicht erreichbar' : (configured === false ? 'Tesira-IP nicht eingestellt'
            : (ok ? 'Verbunden mit ' + host : 'Warte auf Tesira ' + (host || '')));
        app.className = 'cv-root' + (open && ok ? '' : ' is-offline');
    });

    var xhr = new XMLHttpRequest();
    xhr.open('GET', 'api/canvas.php');
    xhr.onload = function () {
        var data = null;
        try { data = JSON.parse(xhr.responseText); } catch (e) {}
        var msg = document.getElementById('message');
        if (xhr.status !== 200 || !data || !data.views) {
            msg.innerHTML = '';
            msg.appendChild(document.createTextNode((data && data.error) || 'Oberfläche konnte nicht geladen werden.'));
            msg.appendChild(document.createElement('br'));
            var a = document.createElement('a');
            a.href = 'canvas.php';
            a.textContent = 'Canvas-Datei hochladen';
            msg.appendChild(a);
            return;
        }
        msg.parentNode.removeChild(msg);
        window.canvasApp = new CanvasApp(app, data, conn);
    };
    xhr.onerror = function () { document.getElementById('message').textContent = 'Server nicht erreichbar.'; };
    xhr.send();
})();
</script>
</body>
</html>
