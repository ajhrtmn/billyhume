/**
 * Controls side of BHY_Customizer (the left-hand Customizer column). Clicking a part of the
 * preview jumps to its section; opening a page-area panel moves the preview to that page;
 * opening a section outlines what it changes. Data is localized from PHP.
 */
interface BhyCtlValue<T> {
    get(): T;
    set(value: T): void;
    bind(callback: (value: T) => void): void;
}
interface BhyCtlContainer {
    expanded: BhyCtlValue<boolean>;
    focus(): void;
}
interface BhyCtlApi {
    bind(event: string, callback: () => void): void;
    panel(id: string): BhyCtlContainer | undefined;
    section(id: string): BhyCtlContainer | undefined;
    previewer: {
        previewUrl: BhyCtlValue<string>;
        send(event: string, data?: unknown): void;
        bind(event: string, callback: (data: unknown) => void): void;
    };
}
interface BhyCtlData {
    areas: { panel: string; url: string }[];
    sections: { section: string; selector: string }[];
}

(function () {
    const api = (window.wp as unknown as { customize?: BhyCtlApi } | undefined)?.customize;
    const data = (window as unknown as { bhyCustomizerControls?: BhyCtlData }).bhyCustomizerControls;
    if (!api) return;

    api.bind('ready', function () {
        api.previewer.bind('bhy-jump-to-section', function (group) {
            const section = api.section('bhy_live_component_' + String(group));
            if (section) section.focus();
        });
        if (!data) return;

        data.areas.forEach(function (area) {
            const panel = api.panel(area.panel);
            if (!panel) return;
            panel.expanded.bind(function (open) {
                // WHY: only move when somewhere else, or every reopen would reload the preview.
                if (open && api.previewer.previewUrl.get() !== area.url) api.previewer.previewUrl.set(area.url);
            });
        });

        // The open section's selector, re-sent after the preview reloads (e.g. a new page).
        let current = '';
        data.sections.forEach(function (entry) {
            const section = api.section(entry.section);
            if (!section) return;
            section.expanded.bind(function (open) {
                if (open) {
                    current = entry.selector;
                    api.previewer.send('bhy-highlight', current);
                } else if (current === entry.selector) {
                    current = '';
                }
            });
        });
        api.previewer.bind('ready', function () {
            if (current) api.previewer.send('bhy-highlight', current);
        });
    });
})();
