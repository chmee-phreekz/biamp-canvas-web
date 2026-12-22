/* Dateiseite: vor dem Löschen nachfragen. */
(function () {
    'use strict';
    var forms = document.querySelectorAll('form[data-confirm]');
    for (var i = 0; i < forms.length; i++) {
        forms[i].addEventListener('submit', function (ev) {
            if (!window.confirm(this.getAttribute('data-confirm'))) { ev.preventDefault(); }
        });
    }
})();
