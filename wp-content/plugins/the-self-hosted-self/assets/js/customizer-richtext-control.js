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
        api(settingId, function (setting) {
            editorApi.initialize(area.id, {
                quicktags: true,
                mediaButtons: false,
                tinymce: {
                    wpautop: true,
                    height: 220,
                    toolbar1: 'formatselect,fontsizeselect,bold,italic,forecolor,bullist,numlist,link,unlink,undo,redo',
                    fontsize_formats: '12px 14px 16px 18px 20px 24px 28px 32px 40px',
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
