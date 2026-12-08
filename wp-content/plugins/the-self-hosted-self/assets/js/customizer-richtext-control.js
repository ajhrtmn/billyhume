"use strict";
(function () {
    const wpNs = window.wp;
    const api = wpNs === null || wpNs === void 0 ? void 0 : wpNs.customize;
    if (!api)
        return;
    function start(root) {
        var _a, _b;
        if (root.dataset.ready)
            return;
        const editorApi = window.wp.editor;
        const area = root.querySelector('textarea');
        if (!editorApi || !area)
            return;
        root.dataset.ready = '1';
        const settingId = root.dataset.settingId || '';
        const words = JSON.parse(root.dataset.words || '{}');
        // WHY: TinyMCE splits this list on spaces, so spaces inside labels become no-break spaces.
        const sizes = JSON.parse(root.dataset.sizes || '{}');
        const sizeFormats = Object.keys(sizes).map(function (label) { return label.replace(/ /g, '\u00a0') + '=' + sizes[label]; }).join(' ');
        const fonts = JSON.parse(root.dataset.fonts || '{}');
        const fontFormats = Object.keys(fonts).map(function (label) { return label + '=' + fonts[label]; }).join(';');
        // The editor loads every font in its menu so picks show in the box; WordPress's own editor CSS stays.
        // WHY: content_css is comma-separated, so commas in the Google URL are escaped.
        const baseCss = ((_b = (_a = editorApi.getDefaultSettings) === null || _a === void 0 ? void 0 : _a.call(editorApi).tinymce) === null || _b === void 0 ? void 0 : _b.content_css) || '';
        const fontsCss = (root.dataset.fontsCss || '').replace(/,/g, '%2C');
        const contentCss = [baseCss, fontsCss].filter(Boolean).join(',');
        api(settingId, function (setting) {
            editorApi.initialize(area.id, {
                quicktags: true,
                mediaButtons: false,
                tinymce: {
                    wpautop: true,
                    height: 220,
                    toolbar1: 'formatselect,fontselect,fontsizeselect,styleselect,bold,italic,forecolor,bullist,numlist,link,unlink,undo,redo',
                    fontsize_formats: sizeFormats,
                    font_formats: fontFormats,
                    content_css: contentCss,
                    // The "Formats" menu holds line spacing: applies to the paragraphs the cursor/selection is in.
                    style_formats: [{
                            title: words.lineSpacing,
                            items: [
                                { title: words.tight + ' (1.0)', selector: 'p,li,h1,h2,h3,h4', styles: { lineHeight: '1' } },
                                { title: words.snug + ' (1.3)', selector: 'p,li,h1,h2,h3,h4', styles: { lineHeight: '1.3' } },
                                { title: words.normal + ' (1.6)', selector: 'p,li,h1,h2,h3,h4', styles: { lineHeight: '1.6' } },
                                { title: words.relaxed + ' (1.9)', selector: 'p,li,h1,h2,h3,h4', styles: { lineHeight: '1.9' } },
                                { title: words.double + ' (2.2)', selector: 'p,li,h1,h2,h3,h4', styles: { lineHeight: '2.2' } },
                            ],
                        }],
                    bhy_labels: true,
                    bhy_label_font: words.siteFont,
                    bhy_label_size: words.sizeNormal,
                    setup: function (ed) {
                        const wireLabels = window.bhyWireEditorLabels;
                        if (wireLabels)
                            wireLabels(ed);
                        ed.on('change keyup undo redo', function () { setting.set(ed.getContent()); });
                    },
                },
            });
            // The Text tab (plain HTML) edits the textarea directly.
            area.addEventListener('input', function () { setting.set(area.value); });
        });
    }
    api.bind('ready', function () {
        document.querySelectorAll('.bhy-cz-richtext').forEach(function (root) {
            // WHY: TinyMCE measures its box, so it must start once the section is visible.
            const control = api.control(root.dataset.settingId || '');
            const section = control ? api.section(control.section()) : undefined;
            if (!section)
                return;
            if (section.expanded.get())
                start(root);
            section.expanded.bind(function (open) { if (open)
                setTimeout(function () { start(root); }, 50); });
        });
    });
})();
