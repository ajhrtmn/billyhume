/**
 * The Support box (OUS_SupportBox): links marked data-bh-support="support|feedback" open a form
 * over the page. They stay mailto: links, so without this script they still work.
 */
(function () {
    const box = document.querySelector<HTMLDialogElement>('[data-bh-support-box]');
    const form = box?.querySelector('form');
    const result = box?.querySelector<HTMLElement>('.bh-support-result');
    const send = box?.querySelector<HTMLButtonElement>('.bh-support-send');
    if (!box || !form || !result || !send || typeof box.showModal !== 'function') return;

    const words = JSON.parse(box.dataset.words || '{}') as Record<string, string>;
    let kind = 'support';

    function say(key: string, state: 'ok' | 'problem' | '') {
        result!.textContent = key ? words[key] || '' : '';
        result!.dataset.state = state;
    }

    document.addEventListener('click', function (e) {
        const target = e.target as HTMLElement | null;
        const link = target?.closest<HTMLElement>('[data-bh-support]');
        if (link) {
            e.preventDefault();
            kind = link.dataset.bhSupport === 'feedback' ? 'feedback' : 'support';
            box.querySelector('h2')!.textContent = words[kind + '_heading'] || '';
            box.querySelector('[data-bh-support-message]')!.textContent = words[kind + '_message'] || '';
            form.hidden = false;
            say('', '');
            box.showModal();
            // Straight to the first empty box: signed-in people already have name and email filled in.
            Array.from(form.querySelectorAll<HTMLInputElement | HTMLTextAreaElement>('input:not([name="website"]), textarea')).find((f) => !f.value)?.focus();
            return;
        }
        // The X, or a click on the dimmed page (the dialog element itself).
        if (target === box || target?.closest('[data-bh-support-close]')) box.close();
    });

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (!form.checkValidity()) {
            say('missing', 'problem');
            form.querySelector<HTMLElement>(':invalid')?.focus();
            return;
        }
        const data: Record<string, string> = {};
        new FormData(form).forEach(function (value, key) { data[key] = String(value); });
        send.disabled = true;
        send.textContent = words.sending || '';
        say('', '');
        fetch(box.dataset.url || '', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ ...data, kind, page: location.href.split('#')[0] }),
        })
            .then((r) => r.json() as Promise<{ result?: string }>)
            .then(function (r) {
                if (r.result === 'sent') {
                    form.querySelector('textarea')!.value = '';
                    form.hidden = true;
                    // In place of the heading, so the thank-you is all that's left in the box.
                    box.querySelector('h2')!.textContent = words.sent || '';
                    say('', 'ok');
                } else {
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
