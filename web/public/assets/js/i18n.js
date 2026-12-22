/*
 * Texte in der gewählten Sprache (<html lang>, siehe bridge/src/Lang.php).
 * Schlüssel ist der deutsche Text aus dem Code; fehlt eine Übersetzung, bleibt er stehen.
 * tr('Seite {0}', 2) setzt weitere Werte für {0}, {1} … ein.
 */
(function (global) {
    'use strict';

    var EN = {
        'Verbindung zur Brücke getrennt': 'Connection to the bridge lost',
        'Keine Verbindung zur Brücke': 'No connection to the bridge',
        'Brücke nicht erreichbar': 'Bridge not reachable',
        'Tesira-IP einstellen': 'Set the Tesira IP',
        'Warte auf Tesira {0}': 'Waiting for Tesira {0}',
        'Verbunden mit {0}': 'Connected to {0}',
        'Tesira-IP nicht eingestellt': 'Tesira IP not set',
        'Oberfläche konnte nicht geladen werden.': 'The interface could not be loaded.',
        'Canvas-Datei hochladen': 'Upload a canvas file',
        'Server nicht erreichbar': 'Server not reachable',
        'nicht ausgeführt': 'not executed',
        'nicht lesbar': 'not readable',
        'Fehler': 'Error',
        'Bereich {0}': 'Range of {0}',
        'Subscribe fehlgeschlagen': 'Subscribe failed',
        'Keine Antwort vom Tesira': 'No response from the Tesira',
        'Pegel (Level)': 'Level',
        'Quellwahl': 'Source selection',
        'Dante-Eingang': 'Dante input',
        'Dante-Ausgang': 'Dante output',
        'Ausgang': 'Output',
        'Eingang': 'Input',
        'Parlé-Mikrofon': 'Parlé microphone',
        'Kompressor': 'Compressor',
        'Gain-Sharing-Mixer': 'Gain-sharing mixer',
        'Einzelne Namen': 'Single names',
        'Fader + Mute, Stereo': 'Fader + mute, stereo',
        'noch kein Bedienfeld': 'no control panel yet',
        '{0} Kanäle, Fader + Mute': '{0} channels, fader + mute',
        '{0} Meter': '{0} meters',
        '{0} Kanal, Fader + Mute': '{0} channel, fader + mute',
        'Seite umbenennen, verschieben, löschen': 'Rename, move or delete page',
        'Neue Seite': 'New page',
        'Verbinde …': 'Connecting …',
        'Nicht gespeichert': 'Not saved',
        'Gespeichert': 'Saved',
        'Kein Platz an dieser Stelle': 'No room at this position',
        'Kein Platz mehr auf dieser Seite': 'No room left on this page',
        'Alles schon platziert': 'Everything is already placed',
        'schon platziert': 'already placed',
        'Lade oben eine Tesira-Datei (.tmf) hoch. Danach stehen hier alle Module mit Instance Tag.': 'Load a Tesira file (.tmf) above. All modules with an instance tag are then listed here.',
        'Kein Modul gefunden.': 'No module found.',
        'Alle platzieren': 'Place all',
        'Diese Gruppe automatisch auf der Seite anordnen': 'Arrange this group on the page automatically',
        'Seite': 'Page',
        'Name': 'Name',
        'Nach links': 'Move left',
        'Nach rechts': 'Move right',
        'Seite löschen': 'Delete page',
        'Schließen': 'Close',
        'Dieses Modul gibt es in der gewählten Tesira-Datei nicht (mehr).': 'This module does not exist in the selected Tesira file (any more).',
        'Titel': 'Title',
        'Mute-Taste': 'Mute button',
        'Wert anzeigen': 'Show value',
        'Kanäle': 'Channels',
        'Löschen': 'Delete',
        'Abbrechen': 'Cancel',
        'Neue Oberfläche': 'New interface',
        'Keine Tesira-Datei': 'No Tesira file',
        'Ansehen': 'View',
        'Aktivieren': 'Activate',
        'Die Änderungen sind noch nicht gespeichert.': 'The changes have not been saved yet.',
        'Verwerfen': 'Discard',
        'Speichern': 'Save',
        'Name der Oberfläche': 'Name of the interface',
        'Oberfläche': 'Interface',
        'Anders benennen': 'Rename',
        'Überschreiben': 'Overwrite',
        'Seite {0}': 'Page {0}',
        'Auf dieser Seite ist kein Platz mehr für {0}': 'No room left on this page for {0}',
        '{0} Module platziert': '{0} modules placed',
        '{0} passten nicht mehr auf die Seite': '{0} did not fit on the page',
        'evtl. nicht verkabelt': 'possibly not wired',
        'Die Tesira-Datei „{0}“ ist nicht mehr vorhanden.': 'The Tesira file “{0}” no longer exists.',
        'Bereich aus Tesira: {0} bis {1} dB': 'Range from Tesira: {0} to {1} dB',
        'L/R gekoppelt': 'L/R linked',
        'aktiv': 'active',
        'fehlt': 'missing',
        'Überschreiben? Die vorherige Fassung bleibt als Sicherung erhalten.': 'Overwrite? The previous version is kept as a backup.',
        'Lese {0} …': 'Reading {0} …',
        '{0} Module gelesen': '{0} modules read'
    };
    var dict = document.documentElement.lang === 'en' ? EN : {};

    global.tr = function (key) {
        var args = arguments;
        var s = Object.prototype.hasOwnProperty.call(dict, key) ? dict[key] : key;
        return s.replace(/\{(\d)\}/g, function (m, i) { return args[+i + 1]; });
    };
})(window);
