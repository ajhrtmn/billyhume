/**
 * Customizer side of BHY_Customize_List_Control: rows of fields with Add / Remove /
 * Move up / Move down. The whole list is written to the setting as one JSON string.
 */
interface BhyListField { key: string; label: string; type?: string; }
interface BhyListWords { add: string; remove: string; up: string; down: string; empty: string; }
interface BhyListSetting { get(): string; set(value: string): void; }

(function () {
    const api = (window.wp as unknown as { customize?: { (id: string, cb: (s: BhyListSetting) => void): void; bind(e: string, cb: () => void): void } } | undefined)?.customize;
    if (!api) return;

    function setup(root: HTMLElement) {
        if (root.dataset.ready) return;
        root.dataset.ready = '1';
        const id = root.dataset.settingId || '';
        const fields = JSON.parse(root.dataset.fields || '[]') as BhyListField[];
        const words = JSON.parse(root.dataset.words || '{}') as BhyListWords;
        const rowsEl = root.querySelector('.bhy-cz-list-rows') as HTMLElement;

        api!(id, function (setting) {
            let rows: Record<string, string>[] = [];
            try {
                const parsed = JSON.parse(setting.get() || '[]');
                rows = Array.isArray(parsed) ? parsed : [];
            } catch (e) {
                rows = [];
            }
            const save = () => setting.set(JSON.stringify(rows));

            function button(text: string, cls: string, onClick: () => void): HTMLButtonElement {
                const b = document.createElement('button');
                b.type = 'button';
                b.className = 'button-link ' + cls;
                b.textContent = text;
                b.addEventListener('click', onClick);
                return b;
            }

            function render(openIndex = -1) {
                rowsEl.textContent = '';
                rows.forEach(function (row, i) {
                    const item = document.createElement('details');
                    item.className = 'bhy-cz-list-row';
                    if (i === openIndex) item.open = true;
                    const summary = document.createElement('summary');
                    const first = fields[0] ? row[fields[0].key] || '' : '';
                    summary.textContent = (i + 1) + '. ' + (first.trim() || words.empty);
                    item.appendChild(summary);
                    fields.forEach(function (f) {
                        const label = document.createElement('label');
                        label.className = 'bhy-cz-list-field';
                        const span = document.createElement('span');
                        span.textContent = f.label;
                        const input = f.type === 'textarea' ? document.createElement('textarea') : document.createElement('input');
                        if (input instanceof HTMLTextAreaElement) input.rows = 4;
                        else input.type = 'text';
                        input.value = row[f.key] || '';
                        input.addEventListener('input', function () {
                            row[f.key] = input.value;
                            if (f === fields[0]) summary.textContent = (i + 1) + '. ' + (input.value.trim() || words.empty);
                            save();
                        });
                        label.appendChild(span);
                        label.appendChild(input);
                        item.appendChild(label);
                    });
                    const tools = document.createElement('div');
                    tools.className = 'bhy-cz-list-tools';
                    if (i > 0) tools.appendChild(button(words.up, 'bhy-cz-list-up', function () {
                        const r = rows.splice(i, 1)[0]!;
                        rows.splice(i - 1, 0, r);
                        save();
                        render(i - 1);
                    }));
                    if (i < rows.length - 1) tools.appendChild(button(words.down, 'bhy-cz-list-down', function () {
                        const r = rows.splice(i, 1)[0]!;
                        rows.splice(i + 1, 0, r);
                        save();
                        render(i + 1);
                    }));
                    tools.appendChild(button(words.remove, 'bhy-cz-list-remove', function () {
                        rows.splice(i, 1);
                        save();
                        render();
                    }));
                    item.appendChild(tools);
                    rowsEl.appendChild(item);
                });
                const add = document.createElement('button');
                add.type = 'button';
                add.className = 'button bhy-cz-list-add';
                add.textContent = words.add;
                add.addEventListener('click', function () {
                    const blank: Record<string, string> = {};
                    fields.forEach(function (f) { blank[f.key] = ''; });
                    rows.push(blank);
                    save();
                    render(rows.length - 1);
                });
                rowsEl.appendChild(add);
            }
            render();
        });
    }

    api.bind('ready', function () {
        document.querySelectorAll<HTMLElement>('.bhy-cz-list').forEach(setup);
    });
})();
