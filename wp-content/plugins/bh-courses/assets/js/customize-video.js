"use strict";
(function () {
    const wpNs = window.wp;
    const api = wpNs === null || wpNs === void 0 ? void 0 : wpNs.customize;
    const apiFetch = wpNs === null || wpNs === void 0 ? void 0 : wpNs.apiFetch;
    if (!api || !apiFetch)
        return;
    function idIn(text) {
        const m = /[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}/i.exec(text || '');
        return m ? m[0].toLowerCase() : '';
    }
    function make(tag, cls, text = '') {
        const node = document.createElement(tag);
        if (cls)
            node.className = cls;
        if (text)
            node.textContent = text;
        return node;
    }
    function button(cls, text, onClick) {
        const b = make('button', cls, text);
        b.type = 'button';
        b.addEventListener('click', onClick);
        return b;
    }
    const load = (page, search) => apiFetch({ path: '/bhc/v1/bunny/videos?page=' + page + '&search=' + encodeURIComponent(search) });
    function setup(root) {
        if (root.dataset.ready || !root.dataset.browse)
            return;
        root.dataset.ready = '1';
        const words = JSON.parse(root.dataset.words || '{}');
        const lessons = JSON.parse(root.dataset.lessons || '[]');
        const ui = root.querySelector('[data-bhc-picker-ui]');
        const titles = {};
        const w = (key) => words[key] || '';
        api(root.dataset.settingId || '', function (setting) {
            const current = make('p', 'bhc-vp-current');
            const choose = button('button', '', open);
            const remove = button('button-link bhc-vp-remove', w('remove'), () => setting.set(''));
            const tools = make('div', 'bhc-vp-tools');
            tools.append(choose, remove);
            ui.append(current, tools);
            function show() {
                const id = idIn(setting.get());
                current.textContent = id ? titles[id] || id : w('none');
                choose.textContent = id ? w('change') : w('choose');
                remove.hidden = !id;
            }
            setting.bind(show);
            show();
            // The setting only holds the ID; look its name up once.
            if (idIn(setting.get())) {
                load(1, '').then(function (r) {
                    r.items.forEach((v) => { titles[v.guid.toLowerCase()] = v.title; });
                    show();
                }).catch(() => undefined); // the ID still shows
            }
            function open() {
                const dialog = make('dialog', 'bhc-vp-dialog');
                dialog.setAttribute('aria-label', w('title'));
                const head = make('div', 'bhc-vp-head');
                head.append(make('h2', '', w('title')), button('button', w('close'), () => dialog.close()));
                const search = make('input', 'bhc-vp-search');
                search.type = 'search';
                search.placeholder = w('search');
                search.setAttribute('aria-label', w('search'));
                const note = make('p', 'bhc-vp-note');
                note.setAttribute('role', 'status');
                const grid = make('div', 'bhc-vp-grid');
                const more = button('button', w('more'), () => fetchPage(page + 1));
                more.hidden = true;
                dialog.append(head, search, note, grid, more);
                document.body.append(dialog);
                dialog.addEventListener('close', () => dialog.remove());
                let page = 1;
                let request = 0;
                let timer = 0;
                function card(v) {
                    const id = v.guid.toLowerCase();
                    titles[id] = v.title;
                    const b = button('bhc-vp-card', '', function () {
                        setting.set(id);
                        dialog.close();
                    });
                    if (id === idIn(setting.get()))
                        b.setAttribute('aria-current', 'true');
                    if (v.thumbnail) {
                        const img = make('img', '');
                        img.src = v.thumbnail;
                        img.alt = '';
                        img.addEventListener('error', () => img.remove());
                        b.append(img);
                    }
                    b.append(make('strong', '', v.title || v.guid));
                    const playable = v.status === 3 || v.status === 4;
                    b.append(make('span', '', playable ? Math.floor(v.length / 60) + ':' + String(v.length % 60).padStart(2, '0') : w('processing')));
                    if (lessons.includes(id))
                        b.append(make('em', '', w('in_lesson')));
                    return b;
                }
                function fetchPage(next) {
                    // WHY the counter: a slow answer to an old search must not replace a newer one.
                    const mine = ++request;
                    note.textContent = w('loading');
                    more.hidden = true;
                    load(next, search.value.trim()).then(function (r) {
                        if (mine !== request)
                            return;
                        page = next;
                        if (next === 1)
                            grid.textContent = '';
                        grid.append(...r.items.map(card));
                        note.textContent = grid.childElementCount ? '' : w('empty');
                        more.hidden = !r.items.length || grid.childElementCount >= r.totalItems;
                    }).catch(function (e) {
                        if (mine !== request)
                            return;
                        note.textContent = w('error') + (e && e.message ? ' ' + e.message : '');
                    });
                }
                search.addEventListener('input', function () {
                    window.clearTimeout(timer);
                    timer = window.setTimeout(() => fetchPage(1), 250);
                });
                dialog.showModal();
                fetchPage(1);
            }
        });
    }
    api.bind('ready', function () {
        document.querySelectorAll('[data-bhc-bunny-picker]').forEach(setup);
    });
})();
