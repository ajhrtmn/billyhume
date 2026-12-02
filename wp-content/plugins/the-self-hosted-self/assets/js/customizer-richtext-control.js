"use strict";
(function () {
    const wpNs = window.wp;
    const api = wpNs === null || wpNs === void 0 ? void 0 : wpNs.customize;
    if (!api)
        return;
    function start(root) {
        if (root.dataset.ready)
            return;
        const editorApi = window.wp.editor;
        const area = root.querySelector('textarea');
        if (!editorApi || !area)
            return;
        root.dataset.ready = '1';
        const settingId = root.dataset.settingId || '';
        const words = JSON.parse(root.dataset.words || '{}');
        api(settingId, function (setting) {
            editorApi.initialize(area.id, {
                quicktags: true,
                mediaButtons: false,
                tinymce: {
                    wpautop: true,
                    height: 220,
                    toolbar1: 'formatselect,fontsizeselect,styleselect,bold,italic,forecolor,bullist,numlist,link,unlink,undo,redo',
                    fontsize_formats: '12px 14px 16px 18px 20px 24px 28px 32px 40px',
                    // The "Formats" menu holds line spacing: applies to the paragraphs the cursor/selection is in.
                    style_formats: [{
                            title: words.lineSpacing,
                            items: [
                                { title: words.tight + ' (1.0)', selector: 'p,li,h1,h2,h3,h4', styles: { lineHeight: '1' } },
                                { title: words.normal + ' (1.6)', selector: 'p,li,h1,h2,h3,h4', styles: { lineHeight: '1.6' } },
                                { title: words.relaxed + ' (1.9)', selector: 'p,li,h1,h2,h3,h4', styles: { lineHeight: '1.9' } },
                                { title: words.double + ' (2.2)', selector: 'p,li,h1,h2,h3,h4', styles: { lineHeight: '2.2' } },
                            ],
                        }],
                    setup: function (ed) {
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
