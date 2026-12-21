/*
 * Design-Auswahl in der Kopfzeile: wechselt sofort und merkt sich die Wahl
 * pro Gerät (Cookie, ein Jahr). "Standard" nimmt das Design aus den Einstellungen.
 */
(function () {
    'use strict';
    var sel = document.getElementById('themePick');
    var link = document.getElementById('theme-css');
    if (!sel) { return; }

    function apply(id, url, mode) {
        if (!link) {
            link = document.createElement('link');
            link.rel = 'stylesheet';
            link.id = 'theme-css';
            document.head.appendChild(link);
        }
        link.href = url;
        document.documentElement.setAttribute('data-theme', id);
        document.documentElement.setAttribute('data-theme-mode', mode);
        var meta = document.querySelector('meta[name=color-scheme]');
        if (meta) { meta.setAttribute('content', mode === 'light' ? 'light' : 'dark'); }
    }

    sel.addEventListener('change', function () {
        var opt = sel.options[sel.selectedIndex];
        if (sel.value) {
            document.cookie = 'tw_theme=' + encodeURIComponent(sel.value) + '; path=/; max-age=31536000; SameSite=Lax';
            apply(sel.value, opt.getAttribute('data-url'), opt.getAttribute('data-mode'));
        } else {
            document.cookie = 'tw_theme=; path=/; max-age=0; SameSite=Lax';
            apply(sel.getAttribute('data-default-id') || '', sel.getAttribute('data-default-url') || '',
                sel.getAttribute('data-default-mode') || 'dark');
        }
    });
})();
