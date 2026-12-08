/**
 * Text editor Font / Size menus: on text with no font or size of its own, show
 * "Site font" / "Normal" instead of the edit box's own default (e.g. Georgia, 12pt),
 * which isn't what the page uses. Only for editors set up with bhy_labels.
 */
interface BhyLabelListbox { settings: { values?: Array<{ text: string | { raw?: string }; value: string }> }; text(t: string): void; }
interface BhyLabelEditor {
    settings: { bhy_labels?: boolean; bhy_label_font?: string; bhy_label_size?: string };
    on(events: string, cb: () => void): void;
    getBody(): HTMLElement | null;
    selection: { getNode(): Node };
    theme?: { panel?: { find(sel: string): { each(cb: (c: BhyLabelListbox) => void): void } } };
}
interface BhyLabelTinymce { editors: BhyLabelEditor[]; on(e: string, cb: (ev: { editor: BhyLabelEditor }) => void): void; }

(function () {
    const wired = new WeakSet<BhyLabelEditor>();

    function wire(ed: BhyLabelEditor): void {
        if (!ed.settings.bhy_labels || wired.has(ed)) return;
        wired.add(ed);
        const fontLabel = ed.settings.bhy_label_font || '';
        const sizeLabel = ed.settings.bhy_label_size || '';
        function update(): void {
            const body = ed.getBody();
            const panel = ed.theme && ed.theme.panel;
            if (!body || !panel) return;
            let hasFont = false, hasSize = false;
            for (let n: Node | null = ed.selection.getNode(); n && n !== body; n = n.parentNode) {
                const st = (n as HTMLElement).style;
                if (!st) continue;
                if (st.fontFamily && st.fontFamily !== 'inherit') hasFont = true;
                if (st.fontSize && st.fontSize !== '1em') hasSize = true;
            }
            panel.find('listbox').each(function (lb) {
                // The font list keeps its labels as { raw: '…' }, the others as plain text.
                const texts = (lb.settings.values || []).map(function (v) { return typeof v.text === 'string' ? v.text : (v.text.raw || ''); });
                if (!hasFont && fontLabel && texts.indexOf(fontLabel) !== -1) lb.text(fontLabel);
                if (!hasSize && sizeLabel && texts.indexOf(sizeLabel) !== -1) lb.text(sizeLabel);
            });
        }
        // WHY: after TinyMCE's own handler, which sets the box's default font/size first.
        ed.on('NodeChange init', function () { setTimeout(update, 0); });
    }

    const w = window as unknown as { bhyWireEditorLabels?: (ed: BhyLabelEditor) => void; tinymce?: BhyLabelTinymce };
    w.bhyWireEditorLabels = wire;
    // Editors set up in PHP (e.g. the course screen) exist once the page has loaded.
    window.addEventListener('load', function () {
        const tm = w.tinymce;
        if (!tm) return;
        tm.editors.forEach(wire);
        tm.on('AddEditor', function (ev) { wire(ev.editor); });
    });
})();
