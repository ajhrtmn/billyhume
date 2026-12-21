"use strict";
/**
 * The Support box (OUS_SupportBox): links marked data-bh-support="support|feedback" open a form
 * over the page. They stay mailto: links, so without this script they still work.
 */
(function () {
    const box = document.querySelector('[data-bh-support-box]');
    const form = box === null || box === void 0 ? void 0 : box.querySelector('form');
    const result = box === null || box === void 0 ? void 0 : box.querySelector('.bh-support-result');
    const send = box === null || box === void 0 ? void 0 : box.querySelector('.bh-support-send');
    if (!box || !form || !result || !send || typeof box.showModal !== 'function')
        return;
    const words = JSON.parse(box.dataset.words || '{}');
    let kind = 'support';
    function say(key, state) {
        result.textContent = key ? words[key] || '' : '';
        result.dataset.state = state;
    }
    document.addEventListener('click', function (e) {
        var _a;
        const target = e.target;
        const link = target === null || target === void 0 ? void 0 : target.closest('[data-bh-support]');
        if (link) {
            e.preventDefault();
            kind = link.dataset.bhSupport === 'feedback' ? 'feedback' : 'support';
            box.querySelector('h2').textContent = words[kind + '_heading'] || '';
            box.querySelector('[data-bh-support-message]').textContent = words[kind + '_message'] || '';
            form.hidden = false;
            say('', '');
            box.showModal();
            // Straight to the first empty box: signed-in people already have name and email filled in.
            (_a = Array.from(form.querySelectorAll('input:not([name="website"]), textarea')).find((f) => !f.value)) === null || _a === void 0 ? void 0 : _a.focus();
            return;
        }
        // The X, or a click on the dimmed page (the dialog element itself).
        if (target === box || (target === null || target === void 0 ? void 0 : target.closest('[data-bh-support-close]')))
            box.close();
    });
    form.addEventListener('submit', function (e) {
        var _a;
        e.preventDefault();
        if (!form.checkValidity()) {
            say('missing', 'problem');
            (_a = form.querySelector(':invalid')) === null || _a === void 0 ? void 0 : _a.focus();
            return;
        }
        const data = {};
        new FormData(form).forEach(function (value, key) { data[key] = String(value); });
        send.disabled = true;
        send.textContent = words.sending || '';
        say('', '');
        fetch(box.dataset.url || '', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ ...data, kind, page: location.href.split('#')[0] }),
        })
            .then((r) => r.json())
            .then(function (r) {
            if (r.result === 'sent') {
                form.querySelector('textarea').value = '';
                form.hidden = true;
                // In place of the heading, so the thank-you is all that's left in the box.
                box.querySelector('h2').textContent = words.sent || '';
                say('', 'ok');
            }
            else {
                say(r.result === 'missing' || r.result === 'limit' ? r.result : 'failed', 'problem');
            }
        })
            .catch(() => say('failed', 'problem'))
            .finally(function () {
            send.disabled = false;
            send.textContent = words.send || '';
        });
    });
})();
