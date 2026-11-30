"use strict";
(function () {
    var _a;
    const api = (_a = window.wp) === null || _a === void 0 ? void 0 : _a.customize;
    const data = window.bhyCustomizerControls;
    if (!api)
        return;
    api.bind('ready', function () {
        api.previewer.bind('bhy-jump-to-section', function (group) {
            const section = api.section('bhy_live_component_' + String(group));
            if (section)
                section.focus();
        });
        if (!data)
            return;
        data.areas.forEach(function (area) {
            const panel = api.panel(area.panel);
            if (!panel)
                return;
            panel.expanded.bind(function (open) {
                // WHY: only move when somewhere else, or every reopen would reload the preview.
                if (open && api.previewer.previewUrl.get() !== area.url)
                    api.previewer.previewUrl.set(area.url);
            });
        });
        // The open section's selector, re-sent after the preview reloads (e.g. a new page).
        let current = '';
        data.sections.forEach(function (entry) {
            const section = api.section(entry.section);
            if (!section)
                return;
            section.expanded.bind(function (open) {
                if (open) {
                    current = entry.selector;
                    api.previewer.send('bhy-highlight', current);
                }
                else if (current === entry.selector) {
                    current = '';
                }
            });
        });
        api.previewer.bind('ready', function () {
            if (current)
                api.previewer.send('bhy-highlight', current);
        });
    });
})();
