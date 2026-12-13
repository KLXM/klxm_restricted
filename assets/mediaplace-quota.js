/* Download-Kontingent einer Datei im Detailfenster von mediaplace speichern (rex-api klxm_restricted_file_quota) */
(function () {
    'use strict';

    function send(box, action) {
        var input = box.querySelector('.klxm-restricted-quota-max');
        var msg = box.querySelector('.klxm-restricted-quota-msg');
        var state = box.querySelector('.klxm-restricted-quota-state');
        var reset = box.querySelector('[data-klxm-quota="reset"]');
        var data = new FormData();
        data.append('file', box.getAttribute('data-file') || '');
        data.append('action', action);
        data.append('max', input && input.value !== '' ? input.value : '0');
        msg.classList.remove('is-error');
        msg.textContent = 'Wird gespeichert …';
        fetch(box.getAttribute('data-api'), { method: 'POST', body: data, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                msg.textContent = res.message || '';
                msg.classList.toggle('is-error', !res.ok);
                if (!res.ok) { return; }
                if (state && res.text) { state.textContent = res.text; }
                box.classList.toggle('is-exhausted', !!res.exhausted);
                if (reset) { reset.hidden = !(input && parseInt(input.value, 10) > 0); }
            })
            .catch(function () {
                msg.textContent = 'Speichern fehlgeschlagen. Bitte erneut versuchen.';
                msg.classList.add('is-error');
            });
    }

    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-klxm-quota]');
        if (!btn) { return; }
        var box = btn.closest('.klxm-restricted-quota');
        if (!box) { return; }
        e.preventDefault();
        var action = btn.getAttribute('data-klxm-quota');
        if (action === 'reset' && !window.confirm('Zähler zurücksetzen? Bisherige Downloads zählen dann nicht mehr zum Kontingent. Die Statistik bleibt erhalten.')) {
            return;
        }
        send(box, action);
    });

    // Enter im Zahlenfeld speichert das Kontingent statt das Formular von mediaplace abzuschicken
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter' || !e.target.classList || !e.target.classList.contains('klxm-restricted-quota-max')) { return; }
        e.preventDefault();
        send(e.target.closest('.klxm-restricted-quota'), 'set');
    });
}());
