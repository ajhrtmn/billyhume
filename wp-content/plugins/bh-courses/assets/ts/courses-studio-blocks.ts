/**
 * Client half of the lesson step blocks (bhc/text, bhc/image, bhc/video, bhc/quiz, ...);
 * BHC_ContentBridge registers the server side. bhc/quiz holds bhc/quiz-question children.
 * wp is typed as any on purpose: the API surface is huge and the risk is runtime behaviour.
 */
(function (wp: any) {
    'use strict';
    if (!wp || !wp.blocks || !wp.element || !wp.blockEditor || !wp.components || !wp.primitives || !wp.data) return;

    var el = wp.element.createElement;
    var __ = wp.i18n ? wp.i18n.__ : function (s: string) { return s; };

    // WHY: inline SVG, not wp.icons (not loaded on every install) or a Dashicon
    // (the dashicons stylesheet doesn't reach the iframed editor canvas).
    function closeIcon() {
        return el(wp.primitives.SVG, { viewBox: '0 0 24 24', width: 20, height: 20, xmlns: 'http://www.w3.org/2000/svg' },
            el(wp.primitives.Path, { d: 'M13.06 12l6.47-6.47-1.06-1.06L12 10.94 5.53 4.47 4.47 5.53 10.94 12l-6.47 6.47 1.06 1.06L12 13.06l6.47 6.47 1.06-1.06L13.06 12z' })
        );
    }

    // Bunny Stream library browser; talks to BHC_Bunny's REST routes so the API key stays server-side.
    function BunnyLibraryModal(props: { cfg: any; onPick: (guid: string) => void; onClose: () => void }) {
        var itemsState = wp.element.useState([] as any[]);
        var items = itemsState[0], setItems = itemsState[1];
        var loadingState = wp.element.useState(true);
        var loading = loadingState[0], setLoading = loadingState[1];
        var errState = wp.element.useState('');
        var err = errState[0], setErr = errState[1];
        var searchState = wp.element.useState('');
        var search = searchState[0], setSearch = searchState[1];

        wp.element.useEffect(function () {
            var cancelled = false;
            setLoading(true); setErr('');
            var t = window.setTimeout(function () {
                wp.apiFetch({ url: props.cfg.restBase + '/videos?page=1&search=' + encodeURIComponent(search), headers: { 'X-WP-Nonce': props.cfg.nonce } })
                    .then(function (r: any) { if (!cancelled) { setItems((r && r.items) || []); setLoading(false); } })
                    .catch(function (e: any) { if (!cancelled) { setErr(String((e && e.message) || __('Could not reach Bunny.'))); setLoading(false); } });
            }, 250); // debounce the search box
            return function () { cancelled = true; window.clearTimeout(t); };
        }, [search]);

        return el(wp.components.Modal, { title: __('Your Bunny Stream library'), onRequestClose: props.onClose, className: 'bhc-bunny-modal' },
            el(wp.components.SearchControl, { value: search, onChange: setSearch, __nextHasNoMarginBottom: true }),
            err ? el(wp.components.Notice, { status: 'error', isDismissible: false }, err) : null,
            loading ? el('p', { className: 'description', style: { padding: '24px 0' } }, __('Loading…')) : null,
            (!loading && !err && !items.length) ? el('p', { className: 'description', style: { padding: '24px 0' } }, __('No videos in this library yet.')) : null,
            el('div', { className: 'bhc-bunny-grid', style: { display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(150px, 1fr))', gap: '12px', maxHeight: '52vh', overflow: 'auto', marginTop: '12px' } },
                items.map(function (v: any) {
                    var ready = v.status === 4 || v.status === 3;
                    return el('button', {
                        key: v.guid, type: 'button', className: 'bhc-bunny-grid-item',
                        onClick: function () { props.onPick(v.guid); },
                        style: { textAlign: 'left', border: '1px solid #ddd', borderRadius: '6px', padding: '0', overflow: 'hidden', background: '#fff', cursor: 'pointer' },
                    },
                        v.thumbnail
                            ? el('img', { src: v.thumbnail, alt: '', style: { width: '100%', aspectRatio: '16 / 9', objectFit: 'cover', display: 'block', background: '#000' } })
                            : el('div', { style: { width: '100%', aspectRatio: '16 / 9', background: '#111' } }),
                        el('div', { style: { padding: '6px 8px' } },
                            el('div', { style: { fontSize: '12px', fontWeight: 600, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' } }, decodeEntities(v.title || '') || v.guid),
                            el('div', { className: 'description', style: { fontSize: '11px' } },
                                ready ? (Math.floor((v.length || 0) / 60) + ':' + ('0' + Math.floor((v.length || 0) % 60)).slice(-2)) : __('processing…')))
                    );
                })
            )
        );
    }

    // Wording for the video spot picker and time boxes (words.php, admin.video_spot.*).
    function spotWord(key: string, time = ''): string {
        return String(((window as any).bhcVideoSpotWords || {})[key] || '').replace('{time}', time);
    }

    // Display-only m:ss (stored as whole seconds); mirrors formatTime() in courses.ts.
    function fmtTime(total: number) {
        var s = Math.max(0, Math.floor(total || 0));
        return Math.floor(s / 60) + ':' + (s % 60 < 10 ? '0' : '') + (s % 60);
    }

    /**
     * "7:28" or "1:02:05" to seconds; null when it isn't a time.
     * WHY 728 is 7:28, not 728 seconds: it's what people mean when they leave out the colon.
     */
    function parseTime(text: string): number | null {
        var t = text.trim();
        if (/^\d+(:\d{1,2}){1,2}$/.test(t)) {
            return t.split(':').reduce(function (sum, part) { return sum * 60 + parseInt(part, 10); }, 0);
        }
        if (!/^\d+$/.test(t)) return null;
        if (t.length < 3) return parseInt(t, 10);
        return parseInt(t.slice(0, -2), 10) * 60 + parseInt(t.slice(-2), 10);
    }

    // Time box: type freely, it settles into m:ss on leaving the box or pressing Return.
    function TimeField(props: { label: string; value: number; onChange: (seconds: number) => void }) {
        var draftState = wp.element.useState(null as string | null);
        var draft = draftState[0], setDraft = draftState[1];
        function settle() {
            if (draft === null) return;
            var seconds = parseTime(draft);
            if (seconds !== null && seconds !== props.value) props.onChange(seconds);
            setDraft(null);
        }
        return el(wp.components.TextControl, {
            label: props.label, hideLabelFromVision: true, className: 'bhc-studio-time-input',
            value: draft === null ? fmtTime(props.value) : draft, placeholder: '0:00',
            onChange: setDraft, onBlur: settle,
            onKeyDown: function (e: any) { if (e.key === 'Enter') { e.preventDefault(); settle(); } },
        });
    }

    /** An overlay's text: grows as you type, and its corner can be dragged. */
    function overlayText(text: string, onChange: (text: string) => void) {
        return el(wp.components.TextareaControl, {
            label: __('Text'), value: text || '', rows: 2, className: 'bhc-studio-overlay-text',
            // Saved as one line (sanitize_annotations); the banner wraps by itself.
            onChange: function (v: string) { onChange(v.replace(/\s*\n\s*/g, ' ')); },
        });
    }

    var BANNER_PLACES = ['top-left', 'top-center', 'top-right', 'middle-left', 'middle-center', 'middle-right', 'bottom-left', 'bottom-center', 'bottom-right'];

    /** Where a banner sits, how wide it is and how big its text is. */
    function BannerLook(props: { payload: any; onChange: (patch: any) => void }) {
        var place = props.payload.place || 'bottom-center';
        var width = props.payload.width || 100;
        return el('div', { className: 'bhc-banner-look' },
            el('div', {},
                el('span', { className: 'bhc-banner-look-label' }, spotWord('place')),
                el('div', { className: 'bhc-banner-places', role: 'group', 'aria-label': spotWord('place') },
                    BANNER_PLACES.map(function (p) {
                        var name = spotWord(p.replace('-', '_'));
                        return el('button', {
                            key: p, type: 'button', title: name, 'aria-label': name, 'aria-pressed': p === place,
                            onClick: function () {
                                // WHY: at full width, left and right look the same as centre, so make room to move.
                                var aside = !/center$/.test(p) && width > 90;
                                props.onChange(aside ? { place: p, width: 50 } : { place: p });
                            },
                        });
                    }))),
            el(wp.components.RangeControl, {
                label: spotWord('width'), value: width, min: 20, max: 100, step: 5,
                onChange: function (v: any) { props.onChange({ width: v || 100 }); },
            }),
            el(wp.components.SelectControl, {
                label: spotWord('text_size'), value: props.payload.size || 'medium',
                options: [
                    { label: __('Small'), value: 'small' },
                    { label: __('Medium'), value: 'medium' },
                    { label: __('Large'), value: 'large' },
                ],
                onChange: function (v: any) { props.onChange({ size: v }); },
            })
        );
    }

    /** The banner as students see it (same CSS file, attributes and fit as showBanner() in courses.ts). */
    function BannerPreview(props: { payload: any }) {
        var payload = props.payload;
        var lineRef = wp.element.useRef(null);
        var text = payload.text || spotWord('sample');
        wp.element.useLayoutEffect(function () {
            var line = lineRef.current as HTMLElement | null;
            if (!line) return;
            line.style.width = '';
            var range = line.ownerDocument.createRange();
            range.selectNodeContents(line);
            line.style.width = Math.ceil(range.getBoundingClientRect().width) + 1 + 'px';
            line.style.maxWidth = '100%';
        }, [text, payload.size, payload.width, payload.place]);
        var attrs: any = { className: 'bhc-video-banner bhc-video-banner-' + (payload.size || 'medium'), style: { pointerEvents: 'none' } };
        if (payload.place && payload.place !== 'bottom-center') attrs['data-bhc-place'] = payload.place;
        if ((payload.width || 100) < 100) attrs.style['--bhc-banner-wide'] = String(payload.width);
        return el('div', attrs, el('p', { className: 'bhc-video-banner-text', ref: lineRef }, text));
    }

    /**
     * The video in a window, to stop at a moment and use its time.
     * WHY a window: the editor canvas is a blob: page, which sends no site address, so Bunny's
     * allowed-domains check answers 403 to a player placed inside the canvas itself.
     */
    function VideoSpotModal(props: { url: string; start: number; banner: any; onBanner: (patch: any) => void; onUse: (seconds: number) => void; onDuration: (seconds: number) => void; onClose: () => void }) {
        var frameRef = wp.element.useRef(null);
        var playerRef = wp.element.useRef(null);
        var timeState = wp.element.useState(props.start);
        var time = timeState[0], setTime = timeState[1];
        var readyState = wp.element.useState(false);
        var ready = readyState[0], setReady = readyState[1];
        wp.element.useEffect(function () {
            var ctor = (window as any).playerjs;
            if (!ctor || !frameRef.current) return;
            var p: any = new ctor.Player(frameRef.current);
            playerRef.current = p;
            p.on('ready', function () {
                setReady(true);
                p.getDuration(function (d: number) { if (d > 0) props.onDuration(d); });
                if (props.start > 0) p.setCurrentTime(props.start);
            });
            p.on('timeupdate', function (v: any) { if (v && typeof v.seconds === 'number') setTime(v.seconds); });
        }, []);
        // WHY the quarter second: after jumping to 7:30 the player reports 7:29.98.
        var at = Math.floor(time + 0.25);
        function nudge(by: number) {
            var p = playerRef.current;
            if (!p) return;
            var to = Math.max(0, at + by);
            p.pause();
            p.setCurrentTime(to);
            setTime(to);
        }
        return el(wp.components.Modal, { title: spotWord('title'), onRequestClose: props.onClose, size: 'large', className: 'bhc-video-spot' },
            el('p', {}, spotWord('help')),
            el('div', { className: 'bhc-video-spot-stage' + (props.banner ? ' has-banner' : '') },
                el('iframe', { ref: frameRef, src: props.url, title: spotWord('title'), className: 'bhc-video-spot-frame', allow: 'autoplay; encrypted-media; picture-in-picture', allowFullScreen: true }),
                props.banner ? el(BannerPreview, { payload: props.banner }) : null),
            props.banner ? el(BannerLook, { payload: props.banner, onChange: props.onBanner }) : null,
            el('div', { className: 'bhc-video-spot-tools' },
                el(wp.components.Button, { variant: 'secondary', disabled: !ready, onClick: function () { nudge(-1); } }, spotWord('back')),
                el(wp.components.Button, { variant: 'secondary', disabled: !ready, onClick: function () { nudge(1); } }, spotWord('forward')),
                el(wp.components.Button, { variant: 'primary', disabled: !ready, onClick: function () { props.onUse(at); } }, spotWord('use', fmtTime(at)))
            )
        );
    }

    // A labelled "Add another question" appender, so it isn't confused with a
    // question's own "Add choice" button.
    function AddQuestionAppender() {
        var clientId = wp.blockEditor.useBlockEditContext().clientId;
        var insertBlock = wp.data.useDispatch('core/block-editor').insertBlock;
        return el(wp.components.Button, {
            variant: 'secondary',
            className: 'bhc-studio-add-question',
            onClick: function () {
                insertBlock(wp.blocks.createBlock('bhc/quiz-question'), undefined, clientId);
            },
        }, __('Add another question'));
    }

    // Deliberately minimal: a step is a content primitive, not a layout box.
    // The "Advanced Styles" panel is excluded for bhc/* in block-style-panel.ts.
    var SUPPORTS = { html: false, position: false, customClassName: false };

    /* ---- Shared authoring shell for every lesson step block. Styles live in
     * class-content-bridge.php styles, the only channel into the iframed canvas. ---- */

    /** The step's own frame: type header + body. */
    function stepShell(icon: any, label: any, meta: any, blockProps: any, children: any[]) {
        return el('div', blockProps,
            el('div', { className: 'bhc-studio-head' },
                el(wp.components.Icon, { icon: icon, size: 16 }),
                el('span', { className: 'bhc-studio-head-label' }, label),
                meta ? el('span', { className: 'bhc-studio-head-meta' }, meta) : null
            ),
            el('div', { className: 'bhc-studio-body' }, children)
        );
    }

    /** Resolves an attachment id to its REST media object; null while loading or if gone. */
    function useAttachment(id: any) {
        var state = wp.element.useState(null);
        var media = state[0], setMedia = state[1];
        wp.element.useEffect(function () {
            if (!id) { setMedia(null); return; }
            var cancelled = false;
            wp.apiFetch({ path: '/wp/v2/media/' + id })
                .then(function (m: any) { if (!cancelled) setMedia(m); })
                .catch(function () { if (!cancelled) setMedia(null); });
            return function () { cancelled = true; };
        }, [id]);
        return media;
    }

    /** Decodes HTML entities in REST `title.rendered`; the editor renders strings as text. */
    function decodeEntities(s: string): string {
        if (!s || s.indexOf('&') === -1) return s;
        var t = document.createElement('textarea');
        t.innerHTML = s;
        return t.value;
    }

    /** Human file name for an attachment, falling back to its id. */
    function mediaName(media: any, fallbackId: any) {
        if (media && (media.title || media.slug)) {
            return decodeEntities((media.title && media.title.rendered) || media.slug || ('#' + fallbackId));
        }
        return fallbackId ? __('Attachment #') + fallbackId : '';
    }

    /** Shared "nothing chosen yet" placeholder. */
    function pickerPlaceholder(icon: any, title: any, help: any, button: any) {
        return el('div', { className: 'bhc-studio-placeholder' },
            el(wp.components.Icon, { icon: icon, size: 24 }),
            el('p', { className: 'bhc-studio-placeholder-title' }, title),
            help ? el('p', { className: 'bhc-studio-placeholder-help' }, help) : null,
            button
        );
    }

    /** Thumbnail for one attachment id; a component because useAttachment is a hook. */
    function AttachmentThumb(props: any) {
        var media = useAttachment(props.id);
        var src = media && media.media_details && media.media_details.sizes && media.media_details.sizes.thumbnail
            ? media.media_details.sizes.thumbnail.source_url
            : (media && media.source_url) || '';
        if (!src) return el('span', { className: 'bhc-studio-image-thumb' }, '#' + props.id);
        return el('img', {
            className: 'bhc-studio-image-thumb',
            src: src,
            alt: (media && media.alt_text) || '',
            title: mediaName(media, props.id),
        });
    }

    /**
     * A labelled RichText caption field (bold/italic/link), styled like TextControl.
     * Inline formatting only; block-level content can't be built from one RichText.
     */
    function CaptionField(props: any) {
        return el('div', { className: 'bhc-caption-field components-base-control' },
            el('label', { className: 'components-base-control__label' }, props.label),
            el(wp.blockEditor.RichText, {
                tagName: 'div',
                className: 'bhc-caption-richtext',
                value: props.value,
                placeholder: props.placeholder,
                onChange: props.onChange,
            })
        );
    }

    /** A chosen file shown as a row. */
    function chosenFile(icon: any, name: any, note: any, changeButton: any) {
        return el('div', { className: 'bhc-studio-chosen' },
            el(wp.components.Icon, { icon: icon, size: 18 }),
            el('span', { className: 'bhc-studio-chosen-name' }, name),
            note ? el('span', { className: 'bhc-studio-chosen-note' }, note) : null,
            changeButton
        );
    }

    wp.blocks.registerBlockType('bhc/text', {
        apiVersion: 3,
        title: __('Lesson: Text'),
        icon: 'text',
        category: 'lms',
        // WHY: a plain attribute, not `source: 'html'`. PHP's parse_blocks() never runs
        // attribute sourcing, so a sourced attribute reads back empty for _bhc_steps sync.
        attributes: { content: { type: 'string', default: '' } },
        supports: Object.assign({}, SUPPORTS),
        edit: function (props: any) {
            var attrs = props.attributes, setAttrs = props.setAttributes;
            var blockProps = wp.blockEditor.useBlockProps({ className: 'bhc-studio-text bhc-studio-step' });
            return stepShell('text', __('Text'), null, blockProps, [
                el(wp.blockEditor.RichText, {
                    key: 'rt',
                    tagName: 'div',
                    value: attrs.content,
                    onChange: function (v: any) { setAttrs({ content: v }); },
                    placeholder: __('Write this step’s text…'),
                }),
            ]);
        },
        save: function (props: any) {
            var blockProps = wp.blockEditor.useBlockProps.save();
            return el(wp.blockEditor.RichText.Content, Object.assign({}, blockProps, { tagName: 'div', value: props.attributes.content }));
        },
    });

    wp.blocks.registerBlockType('bhc/image', {
        apiVersion: 3,
        title: __('Lesson: Image'),
        icon: 'format-image',
        category: 'lms',
        attributes: {
            attachment_ids: { type: 'array', default: [] },
            caption: { type: 'string', default: '' },
        },
        supports: { html: false, customClassName: false },
        edit: function (props: any) {
            var attrs = props.attributes, setAttrs = props.setAttributes;
            var blockProps = wp.blockEditor.useBlockProps({ className: 'bhc-studio-image bhc-studio-step' });
            var ids = attrs.attachment_ids || [];
            var picker = el(wp.blockEditor.MediaUploadCheck, { key: 'pick' },
                el(wp.blockEditor.MediaUpload, {
                    multiple: true,
                    allowedTypes: ['image'],
                    value: ids,
                    onSelect: function (media: any) { setAttrs({ attachment_ids: (media || []).map(function (m: any) { return m.id; }) }); },
                    render: function (obj: any) {
                        return el(wp.components.Button, { variant: ids.length ? 'secondary' : 'primary', onClick: obj.open },
                            ids.length ? __('Change images') : __('Select images'));
                    },
                })
            );
            return stepShell('format-image', __('Image'), ids.length ? ids.length + (ids.length === 1 ? __(' image') : __(' images')) : null, blockProps, [
                ids.length
                    ? el('div', { key: 'thumbs', className: 'bhc-studio-image-thumbs' },
                        ids.map(function (id: any) { return el(AttachmentThumb, { key: id, id: id }); }))
                    : pickerPlaceholder('format-image', __('No image chosen yet'), __('Pick one or more images to show at this point in the lesson.'), picker),
                ids.length ? el('div', { key: 'change', style: { marginBottom: '12px' } }, picker) : null,
                el(CaptionField, {
                    key: 'cap',
                    label: __('Caption'), value: attrs.caption,
                    placeholder: __('Optional — shown beneath the image'),
                    onChange: function (v: any) { setAttrs({ caption: v }); },
                }),
            ]);
        },
        save: function () { return null; }, // dynamic; rendered server-side by BHC_ContentBridge
    });

    wp.blocks.registerBlockType('bhc/callout', {
        apiVersion: 3,
        title: __('Lesson: Callout'),
        icon: 'megaphone',
        category: 'lms',
        attributes: {
            content: { type: 'string', default: '' },
            variant: { type: 'string', default: 'tip' },
        },
        supports: Object.assign({}, SUPPORTS),
        edit: function (props: any) {
            var attrs = props.attributes, setAttrs = props.setAttributes;
            var blockProps = wp.blockEditor.useBlockProps({ className: 'bhc-studio-callout bhc-studio-step bhc-callout-' + attrs.variant });
            var variantPicker = el(wp.blockEditor.InspectorControls, {},
                el(wp.components.PanelBody, { title: __('Callout settings') },
                    el(wp.components.SelectControl, {
                        label: __('Variant'),
                        value: attrs.variant,
                        options: [
                            { label: __('Tip'), value: 'tip' },
                            { label: __('Note'), value: 'note' },
                            { label: __('Warning'), value: 'warning' },
                        ],
                        onChange: function (v: any) { setAttrs({ variant: v }); },
                    })
                )
            );
            var variantLabel = attrs.variant === 'warning' ? __('Warning') : attrs.variant === 'note' ? __('Note') : __('Tip');
            return el(wp.element.Fragment, {},
                variantPicker,
                stepShell('megaphone', __('Callout'), variantLabel, blockProps, [
                    el(wp.blockEditor.RichText, {
                        key: 'rt',
                        tagName: 'div',
                        value: attrs.content,
                        onChange: function (v: any) { setAttrs({ content: v }); },
                        placeholder: __('Key idea, tip, or warning\u2026'),
                    }),
                ])
            );
        },
        save: function (props: any) {
            var blockProps = wp.blockEditor.useBlockProps.save();
            return el(wp.blockEditor.RichText.Content, Object.assign({}, blockProps, { tagName: 'div', value: props.attributes.content }));
        },
    });

    wp.blocks.registerBlockType('bhc/video', {
        apiVersion: 3,
        title: __('Lesson: Video'),
        icon: 'format-video',
        category: 'lms',
        attributes: {
            source: { type: 'string', default: 'upload' },
            attachment_id: { type: 'number', default: 0 },
            video_url: { type: 'string', default: '' },
            // Cloudflare Stream video UID, pasted in manually.
            stream_uid: { type: 'string', default: '' },
            // Private (signed) delivery via BHY_MediaToken; secrets are site-wide config.
            bunny_guid: { type: 'string', default: '' },
            r2_key: { type: 'string', default: '' },
            caption: { type: 'string', default: '' },
            // 0 means any playback marks it complete.
            watch_threshold: { type: 'number', default: 0 },
            // Editor-only warning flag; the server re-derives file size on save.
            over_limit_mb: { type: 'number', default: 0 },
            // [{ time, type, payload }]
            annotations: { type: 'array', default: [] },
            // [{ time, title }]. Rendered as a strip below the video, since native
            // <video controls> can't draw markers on its own seek bar.
            chapters: { type: 'array', default: [] },
        },
        supports: { html: false, customClassName: false },
        edit: function (props: any) {
            var attrs = props.attributes, setAttrs = props.setAttributes;
            var blockProps = wp.blockEditor.useBlockProps({ className: 'bhc-studio-video bhc-studio-step' });
            // Source picker lives in the Inspector, since inline it sat under the floating toolbar.
            // The preview lets an author scrub and grab a timestamp with one click.
            var previewUrlState = wp.element.useState('');
            var previewUrl = previewUrlState[0], setPreviewUrl = previewUrlState[1];
            var previewRef = wp.element.useRef(null);
            // Playhead mirrored into state so "Add chapter at 0:42" labels stay current
            // and the past-the-end warning has a duration to compare against.
            var previewTimeState = wp.element.useState(0);
            var previewTime = previewTimeState[0], setPreviewTime = previewTimeState[1];
            var previewDurationState = wp.element.useState(0);
            var previewDuration = previewDurationState[0], setPreviewDuration = previewDurationState[1];
            wp.element.useEffect(function () {
                if (attrs.source !== 'upload' || !attrs.attachment_id) { setPreviewUrl(''); return; }
                var cancelled = false;
                wp.apiFetch({ path: '/wp/v2/media/' + attrs.attachment_id }).then(function (media: any) {
                    if (!cancelled) setPreviewUrl((media && media.source_url) || '');
                }).catch(function () { if (!cancelled) setPreviewUrl(''); });
                return function () { cancelled = true; };
            }, [attrs.source, attrs.attachment_id]);

            // ---- Bunny Stream: in-editor library, upload, and preview ----
            var bunnyCfg = (window as any).bhcBunny || null;
            var bunnyEmbedState = wp.element.useState('');
            var bunnyEmbedUrl = bunnyEmbedState[0], setBunnyEmbedUrl = bunnyEmbedState[1];
            var bunnyModalState = wp.element.useState(false);
            var bunnyModalOpen = bunnyModalState[0], setBunnyModalOpen = bunnyModalState[1];
            var bunnyUploadState = wp.element.useState(null as null | { pct: number; label: string; error?: string });
            var bunnyUpload = bunnyUploadState[0], setBunnyUpload = bunnyUploadState[1];
            var bunnyFileRef = wp.element.useRef(null);
            var bunnySyncState = wp.element.useState(null as null | { busy?: boolean; ok?: number; error?: string });
            var bunnySync = bunnySyncState[0], setBunnySync = bunnySyncState[1];

            // Resolve a signed, scrubbing preview URL whenever the chosen GUID changes.
            wp.element.useEffect(function () {
                if (attrs.source !== 'bunny_stream' || !attrs.bunny_guid || !bunnyCfg) { setBunnyEmbedUrl(''); return; }
                var cancelled = false;
                wp.apiFetch({ url: bunnyCfg.restBase + '/embed?guid=' + encodeURIComponent(attrs.bunny_guid), headers: { 'X-WP-Nonce': bunnyCfg.nonce } })
                    .then(function (r: any) { if (!cancelled) setBunnyEmbedUrl((r && r.url) || ''); })
                    .catch(function () { if (!cancelled) setBunnyEmbedUrl(''); });
                return function () { cancelled = true; };
            }, [attrs.source, attrs.bunny_guid]);

            // Which row the video window is open for, or null.
            var spotState = wp.element.useState(null as null | { kind: 'chapter' | 'overlay'; index: number });
            var spot = spotState[0], setSpot = spotState[1];

            // The preview page is ours (same origin), so its own player.js reports the time here.
            function followPreview(e: any) {
                var win = e.target.contentWindow;
                var frame = win && win.document.querySelector('iframe');
                if (!frame || !win.playerjs) return;
                var p: any = new win.playerjs.Player(frame);
                p.on('timeupdate', function (v: any) {
                    if (v && typeof v.seconds === 'number') setPreviewTime(v.seconds);
                    if (v && typeof v.duration === 'number' && v.duration > 0) setPreviewDuration(v.duration);
                });
            }

            function bunnyPick(guid: string) {
                setAttrs({ bunny_guid: (guid || '').trim().toLowerCase() });
                setBunnyModalOpen(false);
            }

            function bunnyStartUpload(file: File) {
                var tus = (window as any).tus;
                if (!bunnyCfg || !bunnyCfg.hasApi || !tus) { setBunnyUpload({ pct: 0, label: '', error: __('Uploading needs the Bunny API key set in Media & CDN Setup.') }); return; }
                setBunnyUpload({ pct: 0, label: __('Creating video…') });
                var headers = { 'X-WP-Nonce': bunnyCfg.nonce, 'Content-Type': 'application/json' };
                wp.apiFetch({ url: bunnyCfg.restBase + '/video', method: 'POST', headers: headers, body: JSON.stringify({ title: file.name.replace(/\.[^.]+$/, '') }) })
                    .then(function (r: any) {
                        var guid = r && r.guid;
                        if (!guid) throw new Error('no guid');
                        return wp.apiFetch({ url: bunnyCfg.restBase + '/upload-signature', method: 'POST', headers: headers, body: JSON.stringify({ guid: guid }) })
                            .then(function (sig: any) {
                                setBunnyUpload({ pct: 0, label: __('Uploading…') });
                                var up = new tus.Upload(file, {
                                    endpoint: sig.endpoint,
                                    retryDelays: [0, 2000, 6000, 12000],
                                    headers: {
                                        AuthorizationSignature: sig.signature,
                                        AuthorizationExpire: String(sig.expires),
                                        LibraryId: String(sig.library_id),
                                        VideoId: sig.video_guid,
                                    },
                                    metadata: { filetype: file.type || 'video/mp4', title: file.name },
                                    onError: function (err: any) { setBunnyUpload({ pct: 0, label: '', error: String((err && err.message) || err) }); },
                                    onProgress: function (sent: number, total: number) { setBunnyUpload({ pct: total ? Math.round((sent / total) * 100) : 0, label: __('Uploading…') }); },
                                    onSuccess: function () {
                                        setBunnyUpload({ pct: 100, label: __('Bunny is processing the video — it becomes playable in a minute or two.') });
                                        setAttrs({ bunny_guid: String(guid).toLowerCase() });
                                        window.setTimeout(function () { setBunnyUpload(null); }, 6000);
                                    },
                                });
                                up.start();
                            });
                    })
                    .catch(function (e: any) { setBunnyUpload({ pct: 0, label: '', error: String((e && e.message) || __('Upload failed.')) }); });
            }

            // True when there's an inline preview whose playhead the "Now" buttons can read.
            var hasScrubPreview = !!previewUrl || (attrs.source === 'bunny_stream' && previewTime > 0);
            var canPickSpot = attrs.source === 'bunny_stream' && !!bunnyEmbedUrl && !!(window as any).playerjs;
            function pickSpotButton(kind: 'chapter' | 'overlay', index: number) {
                return canPickSpot ? el(wp.components.Button, {
                    variant: 'secondary', size: 'small',
                    onClick: function () { setSpot({ kind: kind, index: index }); },
                }, spotWord('pick')) : null;
            }

            var chapters = attrs.chapters || [];
            function updateChapter(i: number, patch: any) {
                var next = chapters.slice();
                next[i] = Object.assign({}, next[i], patch);
                setAttrs({ chapters: next });
            }
            // Chapters play in time order (sanitize_chapters() sorts on save); show that
            // position without reordering rows mid-edit.
            var playbackOrder = chapters
                .map(function (c: any, i: any) { return { i: i, time: c.time || 0 }; })
                .sort(function (a: any, b: any) { return a.time - b.time; })
                .map(function (r: any) { return r.i; });

            var chapterRows = chapters.map(function (c: any, i: any) {
                var isPastEnd = previewDuration > 0 && (c.time || 0) > previewDuration;
                var untitled = !(c.title || '').trim();
                return el('div', { key: i, className: 'bhc-studio-chapter-row' + (isPastEnd || untitled ? ' has-warning' : '') },
                    el('div', { className: 'bhc-studio-chapter-row-top' },
                        // Playback position, not array position.
                        el('span', { className: 'bhc-studio-order-badge' }, String(playbackOrder.indexOf(i) + 1)),
                        el(TimeField, { label: spotWord('time'), value: c.time || 0, onChange: function (v: number) { updateChapter(i, { time: v }); } }),
                        pickSpotButton('chapter', i),
                        hasScrubPreview ? el(wp.components.Button, {
                            variant: 'tertiary', size: 'small', icon: 'controls-forward',
                            label: __('Set this chapter\'s time to the preview\'s current position'), showTooltip: true,
                            className: 'bhc-studio-grab-time',
                            onClick: function () { updateChapter(i, { time: Math.floor(previewTime) }); },
                        }, __('Now')) : null,
                        el('span', { style: { flex: 1 } }),
                        el(wp.components.Button, {
                            variant: 'tertiary', isDestructive: true, size: 'small', icon: 'no-alt',
                            label: __('Remove this chapter'), showTooltip: true,
                            onClick: function () { setAttrs({ chapters: chapters.filter(function (_: any, idx: any) { return idx !== i; }) }); },
                        }, __('Remove'))
                    ),
                    el(wp.components.TextControl, {
                        label: __('Chapter title'), hideLabelFromVision: true,
                        value: c.title || '',
                        placeholder: __('Chapter title, e.g. “Setting the compressor”'),
                        onChange: function (v: any) { updateChapter(i, { title: v }); },
                    }),
                    // Untitled chapters are dropped on save; past-the-end ones render no marker.
                    untitled ? el('p', { className: 'bhc-studio-row-warning' },
                        __('Needs a title — untitled chapters are discarded when you save.')) : null,
                    isPastEnd ? el('p', { className: 'bhc-studio-row-warning' },
                        __('Starts after this video ends (') + fmtTime(previewDuration) + __(') — it won\'t appear on the seek bar.')) : null
                );
            });

            var annotations = attrs.annotations || [];
            function updateAnnotation(i: number, patch: any) {
                var next = annotations.slice();
                next[i] = Object.assign({}, next[i], patch);
                setAttrs({ annotations: next });
            }
            function updatePayload(i: number, patch: any) {
                updateAnnotation(i, { payload: Object.assign({}, annotations[i].payload, patch) });
            }
            // Overlay moments that pause this video at a timestamp and resume on dismiss.
            var annotationRows = annotations.map(function (a: any, i: any) {
                var typeFields;
                if (a.type === 'question') {
                    typeFields = el(wp.element.Fragment, {},
                        el(wp.components.TextControl, { label: __('Question'), value: a.payload.question || '', onChange: function (v: any) { updatePayload(i, { question: v }); } }),
                        el(wp.components.TextareaControl, {
                            label: __('Choices (one per line)'),
                            help: __('The first line is choice #0, etc. — matches the "Correct choice #" below.'),
                            value: (a.payload.choices || []).join('\n'),
                            onChange: function (v: any) { updatePayload(i, { choices: v.split('\n') }); },
                        }),
                        el(wp.components.TextControl, {
                            type: 'number', label: __('Correct choice # (0-based)'),
                            value: a.payload.correct_index || 0,
                            onChange: function (v: any) { updatePayload(i, { correct_index: parseInt(v, 10) || 0 }); },
                        })
                    );
                } else if (a.type === 'banner') {
                    typeFields = el('div', {},
                        overlayText(a.payload.text, function (v: string) { updatePayload(i, { text: v }); }),
                        el(wp.components.TextControl, {
                            type: 'number', label: __('Seconds on screen'), min: 2, max: 30,
                            value: a.payload.duration || 8,
                            onChange: function (v: any) { updatePayload(i, { duration: Math.max(2, Math.min(30, parseInt(v, 10) || 8)) }); },
                        }),
                        el(BannerLook, { payload: a.payload, onChange: function (patch: any) { updatePayload(i, patch); } })
                    );
                } else {
                    typeFields = overlayText(a.payload.text, function (v: string) { updatePayload(i, { text: v }); });
                }
                return el('div', { key: i, className: 'bhc-studio-annotation-row' },
                    el('div', { className: 'bhc-studio-chapter-row-top' },
                        el(TimeField, { label: spotWord('time'), value: a.time || 0, onChange: function (v: number) { updateAnnotation(i, { time: v }); } }),
                        pickSpotButton('overlay', i),
                        hasScrubPreview ? el(wp.components.Button, {
                            variant: 'tertiary', size: 'small', icon: 'controls-forward',
                            label: __('Set this overlay\'s time to the preview\'s current position'), showTooltip: true,
                            onClick: function () { updateAnnotation(i, { time: Math.floor(previewTime) }); },
                        }, __('Now')) : null,
                        el(wp.components.SelectControl, {
                            label: __('Overlay type'), hideLabelFromVision: true,
                            className: 'bhc-studio-overlay-type', value: a.type,
                            options: [
                                { label: __('Note'), value: 'note' },
                                { label: __('Hotspot'), value: 'hotspot' },
                                { label: __('Question (self-check)'), value: 'question' },
                                { label: __('Banner — non-blocking, TRL-style'), value: 'banner' },
                            ],
                            onChange: function (v: any) { updateAnnotation(i, { type: v, payload: v === 'question' ? { question: '', choices: [], correct_index: 0 } : v === 'banner' ? { text: '', duration: 8, size: 'medium' } : { text: '' } }); },
                        }),
                        el('span', { style: { flex: 1 } }),
                        el(wp.components.Button, {
                            variant: 'tertiary', isDestructive: true, size: 'small', icon: 'no-alt',
                            label: __('Remove this overlay'), showTooltip: true,
                            onClick: function () { setAttrs({ annotations: annotations.filter(function (_: any, idx: any) { return idx !== i; }) }); },
                        }, __('Remove'))
                    ),
                    typeFields,
                    // The server drops these on save (sanitize_annotations), or they never come up.
                    !String((a.type === 'question' ? a.payload.question : a.payload.text) || '').trim()
                        ? el('p', { className: 'bhc-studio-row-warning' }, spotWord('needs_text')) : null,
                    previewDuration > 0 && (a.time || 0) >= previewDuration
                        ? el('p', { className: 'bhc-studio-row-warning' }, spotWord('past_end', fmtTime(previewDuration))) : null
                );
            });

            // Source is the defining choice for a video step, so it sits inline at the top.
            // Chapters and overlays are step content, authored in the canvas.
            var sourcePicker = el('div', { key: 'src', className: 'bhc-studio-source' },
                el(wp.components.SelectControl, {
                    label: __('Video source'),
                    value: attrs.source,
                    // Optional sources appear only when enabled/configured
                    // (window.bhcMediaTierB, window.bhcMediaSigned).
                    options: [{ label: __('Uploaded file'), value: 'upload' }, { label: __('URL (oEmbed)'), value: 'url' }]
                        .concat(((window as any).bhcMediaTierB && (window as any).bhcMediaTierB.enabled) ? [{ label: __('Cloudflare Stream'), value: 'cloudflare_stream' }] : [])
                        .concat(((window as any).bhcMediaSigned && (window as any).bhcMediaSigned.bunny) ? [{ label: __('Bunny Stream (private)'), value: 'bunny_stream' }] : [])
                        .concat(((window as any).bhcMediaSigned && (window as any).bhcMediaSigned.r2) ? [{ label: __('Cloudflare R2 (private, signed)'), value: 'signed_r2' }] : []),
                    onChange: function (v: any) { setAttrs({ source: v }); },
                    __nextHasNoMarginBottom: true,
                })
            );

            var chaptersSection = el('details', { key: 'chapters', className: 'bhc-studio-subsection', open: chapters.length > 0 },
                el('summary', {}, __('Chapters'), chapters.length ? el('span', { className: 'bhc-studio-subsection-count' }, chapters.length) : null),
                el('p', { className: 'description' },
                    __('Markers on the player\'s seek bar plus a clickable list beneath the video, like YouTube.')),
                attrs.source === 'bunny_stream'
                    ? el('p', { className: 'description' },
                        __('↪ These also sync to Bunny\'s own player (its scrub bar) each time you save the lesson.'))
                    : null,
                (attrs.source === 'bunny_stream' && bunnyCfg && bunnyCfg.hasApi && attrs.bunny_guid)
                    ? el('div', { className: 'bhc-studio-bunny-sync', style: { display: 'flex', alignItems: 'center', gap: '8px', margin: '4px 0 8px' } },
                        el(wp.components.Button, {
                            variant: 'secondary',
                            isBusy: !!(bunnySync && bunnySync.busy),
                            disabled: !!(bunnySync && bunnySync.busy) || !chapters.length,
                            onClick: function () {
                                setBunnySync({ busy: true });
                                wp.apiFetch({
                                    url: bunnyCfg.restBase + '/sync-chapters',
                                    method: 'POST',
                                    headers: { 'X-WP-Nonce': bunnyCfg.nonce, 'Content-Type': 'application/json' },
                                    body: JSON.stringify({ guid: attrs.bunny_guid, chapters: chapters }),
                                }).then(function (r: any) {
                                    setBunnySync({ ok: (r && r.synced) || 0 });
                                }).catch(function (e: any) {
                                    setBunnySync({ error: (e && e.message) || __('Sync failed.') });
                                });
                            },
                        }, __('Sync chapters to Bunny now')),
                        bunnySync && typeof bunnySync.ok === 'number'
                            ? el('span', { className: 'description', style: { color: '#1a7f37' } }, __('Pushed ') + bunnySync.ok + __(' to Bunny.'))
                            : null,
                        bunnySync && bunnySync.error
                            ? el('span', { className: 'description', style: { color: '#cc1818' } }, bunnySync.error)
                            : null)
                    : null,
                chapters.length
                    ? chapterRows
                    : el('div', { className: 'bhc-studio-empty' }, previewUrl
                        ? __('No chapters yet. Scrub the preview above to a moment, then add a chapter — it picks up that timestamp automatically.')
                        : __('No chapters yet. Add one at the moments that matter — type a time if there\'s no preview to scrub yet.')),
                // Adding a chapter captures the preview's current playhead (0 with no preview).
                el(wp.components.Button, {
                    variant: 'primary',
                    onClick: function () {
                        var at = Math.floor(previewTime);
                        // Avoid two chapters on the same second (an unreachable duplicate marker).
                        var taken = chapters.some(function (c: any) { return (c.time || 0) === at; });
                        setAttrs({ chapters: chapters.concat([{ time: taken ? at + 1 : at, title: '' }]) });
                    },
                }, hasScrubPreview ? __("+ Add chapter at ") + fmtTime(previewTime) : __("+ Add chapter"))
            );

            var overlaysSection = el('details', { key: 'overlays', className: 'bhc-studio-subsection', open: annotations.length > 0 },
                el('summary', {}, __('Overlays'), annotations.length ? el('span', { className: 'bhc-studio-subsection-count' }, annotations.length) : null),
                el('p', { className: 'description' }, __('Note, Hotspot and Question pause the video at a timestamp and wait for a click. Banner is deliberately different — a caption that slides in and leaves on its own, without stopping playback.')),
                annotations.length ? annotationRows : el('div', { className: 'bhc-studio-empty' }, __('No overlays yet.')),
                el(wp.components.Button, {
                    variant: 'secondary',
                    onClick: function () { setAttrs({ annotations: annotations.concat([{ time: Math.floor(previewTime), type: 'note', payload: { text: '' } }]) }); },
                }, hasScrubPreview ? __("+ Add overlay at ") + fmtTime(previewTime) : __("+ Add overlay"))
            );

            // WHY: useAttachment() is a hook and must run unconditionally; a conditional call
            // trips React error #300 when Source changes. Pass 0 when not an upload.
            var videoAttachment = useAttachment(attrs.source === 'upload' ? attrs.attachment_id : 0);
            var sourceLabel = attrs.source === 'url' ? __('URL')
                : attrs.source === 'cloudflare_stream' ? __('Cloudflare Stream')
                : attrs.source === 'bunny_stream' ? __('Bunny Stream')
                : attrs.source === 'signed_r2' ? __('Cloudflare R2')
                : __('Upload');
            var meta = sourceLabel
                + (chapters.length ? ' · ' + chapters.length + __(' chapters') : '')
                + (annotations.length ? ' · ' + annotations.length + __(' overlays') : '');

            var picker;
            if (attrs.source === 'url') {
                picker = el(wp.components.TextControl, {
                    key: 'src', label: __('Video URL'),
                    placeholder: __('https://youtube.com/watch?v=… or a direct video file URL'),
                    value: attrs.video_url,
                    onChange: function (v: any) { setAttrs({ video_url: v }); },
                });
            } else if (attrs.source === 'cloudflare_stream') {
                picker = el(wp.components.TextControl, {
                    key: 'src', label: __('Cloudflare Stream video UID'),
                    help: __('Upload the video to Cloudflare Stream yourself first, then paste the resulting UID here — a 32-character code from its dashboard/API response.'),
                    value: attrs.stream_uid,
                    onChange: function (v: any) { setAttrs({ stream_uid: v.trim().toLowerCase() }); },
                });
            } else if (attrs.source === 'bunny_stream') {
                var bunnyFileInput = el('input', {
                    key: 'file', type: 'file', accept: 'video/*', style: { display: 'none' }, ref: bunnyFileRef,
                    onChange: function (e: any) { var f = e.target.files && e.target.files[0]; if (f) bunnyStartUpload(f); e.target.value = ''; },
                });
                picker = el('div', { key: 'src', className: 'bhc-studio-bunny-picker' },
                    el(wp.components.TextControl, {
                        label: __('Bunny Stream video GUID'),
                        help: (bunnyCfg && bunnyCfg.hasApi)
                            ? __('Pick from your library or upload below — or paste a GUID. Chapters, overlays and the watch threshold all work; playback links are signed per viewer and expire.')
                            : __('Paste the video\'s GUID (a UUID) from your Bunny Stream library. Add the Bunny API key in Media & CDN Setup to browse and upload right here instead.'),
                        value: attrs.bunny_guid,
                        onChange: function (v: any) { setAttrs({ bunny_guid: v.trim().toLowerCase() }); },
                    }),
                    (bunnyCfg && bunnyCfg.hasApi) ? el('div', { className: 'bhc-studio-bunny-actions', style: { display: 'flex', gap: '8px', flexWrap: 'wrap', marginBottom: '8px' } },
                        el(wp.components.Button, { variant: 'secondary', onClick: function () { setBunnyModalOpen(true); } }, __('Choose from Bunny library')),
                        el(wp.components.Button, { variant: 'secondary', onClick: function () { var n = bunnyFileRef.current as HTMLInputElement | null; if (n) n.click(); } }, __('Upload new video')),
                        bunnyFileInput
                    ) : null,
                    bunnyUpload ? el('div', { className: 'bhc-studio-bunny-upload' },
                        bunnyUpload.error
                            ? el(wp.components.Notice, { status: 'error', isDismissible: false }, bunnyUpload.error)
                            : el('div', {},
                                el('progress', { value: bunnyUpload.pct, max: 100, style: { width: '100%' } }),
                                el('p', { className: 'description' }, bunnyUpload.label || (bunnyUpload.pct + '%')))
                    ) : null,
                    bunnyModalOpen ? el(BunnyLibraryModal, { cfg: bunnyCfg, onPick: bunnyPick, onClose: function () { setBunnyModalOpen(false); } }) : null,
                    (attrs.bunny_guid && bunnyEmbedUrl && bunnyCfg.preview) ? el('div', { key: attrs.bunny_guid, className: 'bhc-studio-preview bhc-studio-preview-bunny' },
                        el('iframe', {
                            title: spotWord('preview'), onLoad: followPreview,
                            src: bunnyCfg.preview + '&guid=' + encodeURIComponent(attrs.bunny_guid),
                            allow: 'autoplay; encrypted-media; picture-in-picture; fullscreen', allowFullScreen: true,
                        }),
                        // Banners come and go at their times, as they do for students.
                        (attrs.annotations || []).map(function (a: any, n: number) {
                            var upFor = a.payload.duration || 8;
                            return a.type === 'banner' && a.payload.text && previewTime >= a.time && previewTime < a.time + upFor
                                ? el(BannerPreview, { key: n, payload: a.payload }) : null;
                        })) : null
                );
            } else if (attrs.source === 'signed_r2') {
                picker = el(wp.components.TextControl, {
                    key: 'src', label: __('R2 object key'),
                    help: __('The path to the file inside your R2 bucket, e.g. courses/lesson-12/master.mp4. Served through your Worker with a per-viewer signed link — behaves exactly like an uploaded file, chapters and all.'),
                    value: attrs.r2_key,
                    onChange: function (v: any) { setAttrs({ r2_key: v.replace(/^\/+/, '') }); },
                });
            } else {
                var uploadButton = el(wp.blockEditor.MediaUploadCheck, { key: 'pick' },
                    el(wp.blockEditor.MediaUpload, {
                        allowedTypes: ['video'],
                        value: attrs.attachment_id,
                        // Convenience warning only; BHC_VideoSettings::check_tree() is authoritative
                        // on save. WHY: no window.confirm()/alert(), which blocks automated QA tooling.
                        onSelect: function (media: any) {
                            var maxMB = (window as any).BHCMaxVideoMB || 0;
                            var sizeBytes = media.filesizeInBytes || (media.filesize ? media.filesize * 1024 : 0);
                            var overLimit = maxMB && sizeBytes && (sizeBytes / 1048576) > maxMB;
                            setAttrs({ attachment_id: media.id, over_limit_mb: overLimit ? Math.round(sizeBytes / 1048576) : 0 });
                        },
                        render: function (obj: any) {
                            return el(wp.components.Button, { variant: attrs.attachment_id ? 'secondary' : 'primary', onClick: obj.open },
                                attrs.attachment_id ? __('Change video') : __('Select video'));
                        },
                    })
                );
                var overLimitWarning = (attrs.over_limit_mb && (window as any).BHCMaxVideoMB && attrs.over_limit_mb > (window as any).BHCMaxVideoMB)
                    // Re-checked against the current limit each render, since the stored value can go stale.
                    ? el('p', { key: 'warn', className: 'bhc-video-size-warning', style: { color: '#b32d2e' } },
                        __('This file is about ') + attrs.over_limit_mb + __('MB, over this site\'s ') + (window as any).BHCMaxVideoMB + __('MB direct-upload limit. Consider switching Source to "URL (oEmbed)" instead.'))
                    : null;
                picker = attrs.attachment_id
                    ? el('div', { key: 'chosen' },
                        // This preview is also the scrub source for chapters/overlays.
                        previewUrl ? el('video', {
                            key: 'prev', ref: previewRef, className: 'bhc-studio-preview', src: previewUrl, controls: true, preload: 'metadata',
                            onTimeUpdate: function (e: any) { setPreviewTime(e.target.currentTime); },
                            onLoadedMetadata: function (e: any) { setPreviewDuration(isFinite(e.target.duration) ? e.target.duration : 0); },
                        })
                            : chosenFile('format-video', mediaName(videoAttachment, attrs.attachment_id), null, null),
                        el('div', { key: 'row', style: { display: 'flex', alignItems: 'center', gap: '8px', marginBottom: '12px' } },
                            el('span', { style: { fontSize: '13px', fontWeight: 500, flex: 1, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' } },
                                mediaName(videoAttachment, attrs.attachment_id)),
                            uploadButton
                        ),
                        overLimitWarning
                    )
                    : pickerPlaceholder('format-video', __('No video chosen yet'), __('Select the file this lesson step plays.'), uploadButton);
            }

            var spotRow = spot ? (spot.kind === 'chapter' ? chapters : annotations)[spot.index] : null;
            return el(wp.element.Fragment, {},
                spot && spotRow ? el(VideoSpotModal, {
                    url: bunnyEmbedUrl, start: spotRow.time || 0, onDuration: setPreviewDuration,
                    banner: spot.kind === 'overlay' && spotRow.type === 'banner' ? spotRow.payload : null,
                    onBanner: function (patch: any) { updatePayload(spot.index, patch); },
                    onClose: function () { setSpot(null); },
                    onUse: function (seconds: number) {
                        if (spot.kind === 'chapter') updateChapter(spot.index, { time: seconds });
                        else updateAnnotation(spot.index, { time: seconds });
                        setSpot(null);
                    },
                }) : null,
                stepShell('format-video', __('Video'), meta, blockProps, [
                    sourcePicker,
                    picker,
                    chaptersSection,
                    overlaysSection,
                    el('div', { key: 'settings', className: 'bhc-studio-settings' },
                        el(CaptionField, {
                            key: 'cap', label: __('Caption'), value: attrs.caption,
                            placeholder: __('Optional — shown beneath the video'),
                            onChange: function (v: any) { setAttrs({ caption: v }); },
                        }),
                        el(wp.components.RangeControl, {
                            key: 'thresh',
                            label: __('Require watched % to auto-complete'),
                            value: attrs.watch_threshold,
                            min: 0,
                            max: 100,
                            onChange: function (v: any) { setAttrs({ watch_threshold: v || 0 }); },
                            help: attrs.source === 'cloudflare_stream'
                                ? __('Not enforceable for Cloudflare Stream yet — this plugin has no SDK for it, so the step always completes on any playback.')
                                : attrs.watch_threshold === 0
                                ? __('Off — any playback marks this step complete.')
                                : __('A student must watch at least this much before the step auto-completes.'),
                        })
                    ),
                ])
            );
        },
        save: function () { return null; }, // dynamic
    });

    // A downloadable file attached to a step; any file type is allowed.
    wp.blocks.registerBlockType('bhc/resource', {
        apiVersion: 3,
        title: __('Lesson: Resource'),
        icon: 'media-default',
        category: 'lms',
        attributes: {
            attachment_id: { type: 'number', default: 0 },
            label: { type: 'string', default: '' },
            description: { type: 'string', default: '' },
        },
        supports: { html: false, customClassName: false },
        edit: function (props: any) {
            var attrs = props.attributes, setAttrs = props.setAttributes;
            var blockProps = wp.blockEditor.useBlockProps({ className: 'bhc-studio-resource bhc-studio-step' });
            var media = useAttachment(attrs.attachment_id);
            var picker = el(wp.blockEditor.MediaUploadCheck, { key: 'pick' },
                el(wp.blockEditor.MediaUpload, {
                    value: attrs.attachment_id,
                    onSelect: function (m: any) {
                        // Default the label to the file's own name on first pick.
                        setAttrs({ attachment_id: m.id, label: attrs.label || m.title || m.filename || '' });
                    },
                    render: function (obj: any) {
                        return el(wp.components.Button, { variant: attrs.attachment_id ? 'secondary' : 'primary', onClick: obj.open },
                            attrs.attachment_id ? __('Change file') : __('Select file'));
                    },
                })
            );
            return stepShell('media-default', __('Resource'), null, blockProps, [
                attrs.attachment_id
                    ? chosenFile('media-default', mediaName(media, attrs.attachment_id), null, picker)
                    : pickerPlaceholder('media-default', __('No file chosen yet'), __('A worksheet, PDF, or reference doc a student can download from this step.'), picker),
                el(wp.components.TextControl, { key: 'label', label: __('Label'), value: attrs.label, placeholder: __('e.g. Worksheet.pdf'), onChange: function (v: any) { setAttrs({ label: v }); } }),
                el(CaptionField, { key: 'desc', label: __('Description'), value: attrs.description, placeholder: __('Optional'), onChange: function (v: any) { setAttrs({ description: v }); } }),
            ]);
        },
        save: function () { return null; }, // dynamic; rendered server-side by BHC_ContentBridge
    });

    // Checklist, chord-chart and audio-compare are dynamic blocks rendered by BHC_ContentBridge.
    wp.blocks.registerBlockType('bhc/checklist', {
        apiVersion: 3,
        title: __('Lesson: Checklist'),
        icon: 'yes-alt',
        category: 'lms',
        attributes: {
            title: { type: 'string', default: '' },
            items: { type: 'array', default: [] },
        },
        supports: { html: false, customClassName: false },
        edit: function (props: any) {
            var attrs = props.attributes, setAttrs = props.setAttributes;
            var blockProps = wp.blockEditor.useBlockProps({ className: 'bhc-studio-checklist bhc-studio-step' });
            var items = attrs.items || [];
            var rows = items.map(function (item: any, i: any) {
                return el('div', { key: i, className: 'bhc-studio-checklist-row' },
                    el('span', { className: 'bhc-studio-checklist-box' }),
                    el(wp.components.TextControl, {
                        value: item,
                        placeholder: __('Checklist item…'),
                        onChange: function (v: any) {
                            var next = items.slice();
                            next[i] = v;
                            setAttrs({ items: next });
                        },
                    }),
                    el(wp.components.Button, {
                        variant: 'tertiary', isDestructive: true, icon: 'no-alt', label: __('Remove item'),
                        onClick: function () { setAttrs({ items: items.filter(function (_: any, idx: any) { return idx !== i; }) }); },
                    })
                );
            });
            return stepShell('yes-alt', __('Checklist'), items.length ? items.length + (items.length === 1 ? __(' item') : __(' items')) : null, blockProps, [
                el(wp.components.TextControl, { key: 'title', label: __('Title'), value: attrs.title, placeholder: __('e.g. Before you export…'), onChange: function (v: any) { setAttrs({ title: v }); } }),
                items.length ? el('div', { key: 'rows' }, rows) : el('p', { key: 'empty', className: 'bhc-studio-empty-hint' }, __('No items yet — add the first thing a student should check off.')),
                el(wp.components.Button, { key: 'add', variant: 'secondary', onClick: function () { setAttrs({ items: items.concat(['']) }); } }, __('+ Add item')),
            ]);
        },
        save: function () { return null; },
    });

    wp.blocks.registerBlockType('bhc/chord-chart', {
        apiVersion: 3,
        title: __('Lesson: Chord/Tab Chart'),
        icon: 'editor-code',
        category: 'lms',
        attributes: {
            title: { type: 'string', default: '' },
            content: { type: 'string', default: '' },
        },
        supports: { html: false, customClassName: false },
        edit: function (props: any) {
            var attrs = props.attributes, setAttrs = props.setAttributes;
            var blockProps = wp.blockEditor.useBlockProps({ className: 'bhc-studio-chord-chart bhc-studio-step' });
            return stepShell('editor-code', __('Chord/Tab Chart'), null, blockProps, [
                el(wp.components.TextControl, { key: 'title', label: __('Title'), value: attrs.title, placeholder: __('e.g. Verse'), onChange: function (v: any) { setAttrs({ title: v }); } }),
                el(wp.components.TextareaControl, {
                    key: 'content',
                    label: __('Chord/tab chart'),
                    className: 'bhc-studio-monospace',
                    help: __('Plain monospace text — alignment is preserved exactly as typed.'),
                    value: attrs.content,
                    rows: 8,
                    onChange: function (v: any) { setAttrs({ content: v }); },
                }),
            ]);
        },
        save: function () { return null; },
    });

    wp.blocks.registerBlockType('bhc/audio-compare', {
        apiVersion: 3,
        title: __('Lesson: Audio A/B Compare'),
        icon: 'controls-volumeon',
        category: 'lms',
        attributes: {
            attachment_id_a: { type: 'number', default: 0 },
            attachment_id_b: { type: 'number', default: 0 },
            label_a: { type: 'string', default: 'A' },
            label_b: { type: 'string', default: 'B' },
            caption: { type: 'string', default: '' },
        },
        supports: { html: false, customClassName: false },
        edit: function (props: any) {
            var attrs = props.attributes, setAttrs = props.setAttributes;
            var blockProps = wp.blockEditor.useBlockProps({ className: 'bhc-studio-audio-compare bhc-studio-step' });
            function ClipPicker(p: any) {
                var media = useAttachment(attrs[p.idKey]);
                var picker = el(wp.blockEditor.MediaUploadCheck, { key: 'pick' },
                    el(wp.blockEditor.MediaUpload, {
                        allowedTypes: ['audio'],
                        value: attrs[p.idKey],
                        onSelect: function (m: any) { setAttrs((function (o: any) { o[p.idKey] = m.id; return o; })({})); },
                        render: function (obj: any) {
                            return el(wp.components.Button, { variant: attrs[p.idKey] ? 'secondary' : 'primary', onClick: obj.open },
                                attrs[p.idKey] ? __('Change audio') : __('Select audio'));
                        },
                    })
                );
                return el('div', { className: 'bhc-studio-audio-compare-clip' },
                    el(wp.components.TextControl, { label: __('Label'), value: attrs[p.labelKey], placeholder: p.defaultLabel, onChange: function (v: any) { setAttrs((function (o: any) { o[p.labelKey] = v; return o; })({})); } }),
                    attrs[p.idKey]
                        ? chosenFile('controls-volumeon', mediaName(media, attrs[p.idKey]), null, picker)
                        : pickerPlaceholder('controls-volumeon', __('No clip chosen'), null, picker)
                );
            }
            return stepShell('controls-volumeon', __('Audio A/B Compare'), null, blockProps, [
                el(ClipPicker, { key: 'a', idKey: 'attachment_id_a', labelKey: 'label_a', defaultLabel: 'A' }),
                el(ClipPicker, { key: 'b', idKey: 'attachment_id_b', labelKey: 'label_b', defaultLabel: 'B' }),
                el(CaptionField, { key: 'cap', label: __('Caption'), value: attrs.caption, placeholder: __('Optional'), onChange: function (v: any) { setAttrs({ caption: v }); } }),
            ]);
        },
        save: function () { return null; },
    });

    wp.blocks.registerBlockType('bhc/quiz', {
        apiVersion: 3,
        title: __('Lesson: Quiz'),
        icon: 'forms',
        category: 'lms',
        attributes: {
            passing_score: { type: 'number', default: 70 },
            max_attempts: { type: 'number', default: 0 },
            shuffle_questions: { type: 'boolean', default: false },
            shuffle_choices: { type: 'boolean', default: false },
        },
        supports: { html: false, customClassName: false },
        edit: function (props: any) {
            var attrs = props.attributes, setAttrs = props.setAttributes;
            var blockProps = wp.blockEditor.useBlockProps({ className: 'bhc-studio-quiz bhc-studio-step' });
            // Questions are real child blocks; the inner-blocks area doubles as the shell's body.
            var innerBlocksProps = wp.blockEditor.useInnerBlocksProps(
                { className: 'bhc-studio-body' },
                { allowedBlocks: ['bhc/quiz-question'], templateLock: false, renderAppender: AddQuestionAppender }
            );
            var meta = __('Pass ') + attrs.passing_score + '%' + (attrs.max_attempts ? ', ' + attrs.max_attempts + __(' attempts') : '');
            return el(wp.element.Fragment, {},
                el(wp.blockEditor.InspectorControls, {},
                    el(wp.components.PanelBody, { title: __('Quiz settings') },
                        el(wp.components.RangeControl, { label: __('Passing score (%)'), value: attrs.passing_score, onChange: function (v: any) { setAttrs({ passing_score: v }); }, min: 0, max: 100 }),
                        el(wp.components.RangeControl, { label: __('Max attempts (0 = unlimited)'), value: attrs.max_attempts, onChange: function (v: any) { setAttrs({ max_attempts: v }); }, min: 0, max: 20 }),
                        el(wp.components.ToggleControl, { label: __('Shuffle question order'), checked: attrs.shuffle_questions, onChange: function (v: any) { setAttrs({ shuffle_questions: v }); } }),
                        el(wp.components.ToggleControl, { label: __('Shuffle answer order'), checked: attrs.shuffle_choices, onChange: function (v: any) { setAttrs({ shuffle_choices: v }); } })
                    )
                ),
                el('div', blockProps,
                    el('div', { className: 'bhc-studio-head' },
                        el(wp.components.Icon, { icon: 'forms', size: 16 }),
                        el('span', { className: 'bhc-studio-head-label' }, __('Quiz')),
                        el('span', { className: 'bhc-studio-head-meta' }, meta)
                    ),
                    el('div', innerBlocksProps)
                )
            );
        },
        save: function () {
            // WHY: not dynamic at the container level; innerBlocks must serialize as real
            // child blocks so BH_Content::validate()/render() see them.
            var blockProps = wp.blockEditor.useBlockProps.save();
            var innerBlocksProps = wp.blockEditor.useInnerBlocksProps.save(blockProps);
            return el('div', innerBlocksProps);
        },
    });

    wp.blocks.registerBlockType('bhc/quiz-question', {
        apiVersion: 3,
        title: __('Quiz Question'),
        icon: 'editor-help',
        category: 'lms',
        parent: ['bhc/quiz'],
        attributes: {
            question: { type: 'string', default: '' },
            choices: { type: 'array', default: ['', ''] },
            correct_index: { type: 'number', default: 0 },
        },
        supports: { html: false, customClassName: false },
        edit: function (props: any) {
            var attrs = props.attributes, setAttrs = props.setAttributes;
            var blockProps = wp.blockEditor.useBlockProps({ className: 'bhc-studio-quiz-question' });
            // Position among sibling questions, derived live so it never drifts on reorder.
            var qClientId = wp.blockEditor.useBlockEditContext().clientId;
            var qParentId = wp.data.select('core/block-editor').getBlockRootClientId(qClientId);
            var qIndex = wp.data.select('core/block-editor').getBlockOrder(qParentId).indexOf(qClientId);
            var choices = attrs.choices && attrs.choices.length ? attrs.choices : ['', ''];

            function setChoice(i: number, v: any) {
                var next = choices.slice();
                next[i] = v;
                setAttrs({ choices: next });
            }
            function addChoice() { setAttrs({ choices: choices.concat(['']) }); }
            function removeChoice(i: number) {
                var next = choices.slice();
                next.splice(i, 1);
                setAttrs({ choices: next, correct_index: Math.min(attrs.correct_index, Math.max(0, next.length - 1)) });
            }

            var choiceRows = choices.map(function (c: any, i: any) {
                return el('div', { key: i, className: 'bhc-studio-choice-row' },
                    el(wp.components.RadioControl, {
                        selected: attrs.correct_index === i ? 'correct' : '',
                        options: [{ label: '', value: 'correct' }],
                        onChange: function () { setAttrs({ correct_index: i }); },
                    }),
                    el(wp.components.TextControl, { value: c, placeholder: __('Choice text'), onChange: function (v: any) { setChoice(i, v); } }),
                    // WHY: closeIcon() is inline SVG; icon: 'no-alt' renders 0x0 in the iframed canvas.
                    choices.length > 2 ? el(wp.components.Button, { icon: closeIcon(), label: __('Remove choice'), onClick: function () { removeChoice(i); } }) : null
                );
            });

            return el('div', blockProps,
                el('div', { className: 'bhc-studio-question-badge' }, __('Question ') + (qIndex > -1 ? qIndex + 1 : '?')),
                el(wp.components.TextControl, { label: __('Question'), value: attrs.question, placeholder: __('What do you ask the student?'), onChange: function (v: any) { setAttrs({ question: v }); } }),
                el('p', { className: 'description' }, __('Select the radio next to the correct choice.')),
                choiceRows,
                // Its own margin keeps it apart from the "Add another question" appender.
                el(wp.components.Button, { variant: 'secondary', className: 'bhc-studio-add-choice', onClick: addChoice }, __('Add choice'))
            );
        },
        save: function () { return null; }, // dynamic
    });

    // ---- Lesson settings sidebar panel ----
    // Backed by the REST meta from BHC_Admin::register_lesson_meta(); course<->lesson order
    // is reconciled server-side. No-ops without wp.plugins / wp.editor / wp.coreData.
    (function registerLessonPanel() {
        var plugins = wp.plugins;
        var editorNs = wp.editor || wp.editPost;
        var coreData = wp.coreData;
        if (!plugins || !editorNs || !editorNs.PluginDocumentSettingPanel || !coreData || !coreData.useEntityProp || !wp.data || !wp.data.useSelect) return;

        var PluginDocumentSettingPanel = editorNs.PluginDocumentSettingPanel;
        var useEntityProp = coreData.useEntityProp;
        var useSelect = wp.data.useSelect;
        var c = wp.components;

        function LessonPanel() {
            var postType = useSelect(function (s: any) { return s('core/editor').getCurrentPostType(); }, []);
            if (postType !== 'bh_lesson') return null;

            var metaTuple = useEntityProp('postType', 'bh_lesson', 'meta');
            var meta = metaTuple[0] || {};
            var setMeta = metaTuple[1];
            var set = function (patch: any) { setMeta(Object.assign({}, meta, patch)); };

            var courses: any[] = useSelect(function (s: any) {
                return s('core').getEntityRecords('postType', 'bh_course', {
                    per_page: -1, status: 'publish,draft', orderby: 'title', order: 'asc', _fields: 'id,title,status',
                }) || [];
            }, []);
            var previewLink: string = useSelect(function (s: any) {
                var ed = s('core/editor');
                return (ed.getEditedPostPreviewLink && ed.getEditedPostPreviewLink()) || ((ed.getCurrentPost() || {}) as any).link || '';
            }, []);

            var courseId = parseInt(meta._bhc_course_id || 0, 10) || 0;
            var courseOptions = [{ label: __('— Not in a course yet —'), value: '0' }].concat(
                (courses || []).map(function (co: any) {
                    var t = (co.title && co.title.rendered) ? decodeEntities(co.title.rendered) : ('#' + co.id);
                    return { label: t + (co.status === 'draft' ? __(' (draft)') : ''), value: String(co.id) };
                })
            );
            var chosen = (courses || []).filter(function (co: any) { return co.id === courseId; })[0];
            var chosenTitle = chosen && chosen.title && chosen.title.rendered ? decodeEntities(chosen.title.rendered) : __('the course');

            var afterDays = meta._bhc_available_after_days || '';
            var onDate = meta._bhc_available_on_date || '';

            return el(PluginDocumentSettingPanel, { name: 'bhc-lesson', title: __('Lesson'), className: 'bhc-lesson-panel' },
                el(c.SelectControl, {
                    label: __('Part of course'),
                    value: String(courseId),
                    options: courseOptions,
                    onChange: function (v: string) { set({ _bhc_course_id: parseInt(v, 10) || 0 }); },
                    __nextHasNoMarginBottom: true,
                }),
                courseId === 0
                    ? el(c.Notice, { status: 'warning', isDismissible: false, className: 'bhc-lesson-panel-warn' },
                        __('This lesson isn’t in any course — students won’t see it anywhere until you pick one.'))
                    : el('p', { className: 'bhc-lesson-panel-hint' },
                        el('a', { href: 'post.php?action=edit&post=' + courseId },
                            __('Open ') + chosenTitle + __(' to set lesson order →'))),
                el(c.TextControl, {
                    label: __('Module / section'),
                    help: __('Consecutive lessons sharing a module name group under one heading in the course sidebar. Optional.'),
                    value: meta._bhc_module_title || '',
                    onChange: function (v: string) { set({ _bhc_module_title: v }); },
                    __nextHasNoMarginBottom: true,
                }),
                el('div', { className: 'bhc-lesson-panel-drip' },
                    el('p', { className: 'bhc-lesson-panel-group-label' }, __('Availability')),
                    el('p', { className: 'bhc-lesson-panel-hint' }, __('Blank = opens when the course unlocks. Set at most one.')),
                    el(c.TextControl, {
                        type: 'number', min: 0, label: __('Days after a student enrolls'),
                        value: afterDays, disabled: !!onDate,
                        onChange: function (v: string) { set({ _bhc_available_after_days: v, _bhc_available_on_date: '' }); },
                        __nextHasNoMarginBottom: true,
                    }),
                    el(c.TextControl, {
                        type: 'date', label: __('… or a fixed date for everyone'),
                        value: onDate, disabled: !!afterDays,
                        onChange: function (v: string) { set({ _bhc_available_on_date: v, _bhc_available_after_days: '' }); },
                        __nextHasNoMarginBottom: true,
                    })
                ),
                previewLink
                    ? el(c.Button, { variant: 'secondary', href: previewLink, target: '_blank', rel: 'noopener', className: 'bhc-lesson-panel-preview' }, __('Preview as student ↗'))
                    : null
            );
        }

        plugins.registerPlugin('bhc-lesson-panel', { render: LessonPanel });
    })();

    // ---- Always-visible "Add a step" dock ----
    // WHY: Gutenberg's end-of-list appender often doesn't render on mobile, so this
    // portalled button always opens the inserter after the last block.
    (function registerAddStepDock() {
        var plugins = wp.plugins;
        var createPortal = wp.element.createPortal;
        if (!plugins || !createPortal || !wp.data || !wp.data.useSelect) return;
        var useSelect = wp.data.useSelect;

        function AddStepDock() {
            var info = useSelect(function (s: any) {
                var ed = s('core/editor');
                var be = s('core/block-editor');
                var inserterOpen = false;
                try {
                    var eStore = s('core/editor');
                    var pStore = s('core/edit-post');
                    inserterOpen = !!((eStore && eStore.isInserterOpened && eStore.isInserterOpened())
                        || (pStore && pStore.isInserterOpened && pStore.isInserterOpened()));
                } catch (e) { /* ignore */ }
                return {
                    postType: ed && ed.getCurrentPostType ? ed.getCurrentPostType() : null,
                    count: be && be.getBlockCount ? be.getBlockCount() : 0,
                    inserterOpen: inserterOpen,
                };
            }, []);
            if (info.postType !== 'bh_lesson' || info.inserterOpen) return null;

            function openInserter() {
                // The toggle is on core/editor (current WP) or core/edit-post (older), not
                // core/block-editor. Try the positioned-open object, then a plain boolean.
                var stores = ['core/editor', 'core/edit-post'];
                for (var i = 0; i < stores.length; i++) {
                    var d: any = wp.data.dispatch(stores[i]);
                    if (!d || typeof d.setIsInserterOpened !== 'function') continue;
                    try {
                        d.setIsInserterOpened({ rootClientId: undefined, insertionIndex: info.count, tab: 'blocks' });
                    } catch (e) {
                        try { d.setIsInserterOpened(true); } catch (e2) { continue; }
                    }
                    return;
                }
            }

            return createPortal(
                el('div', { className: 'bhc-add-step-dock' + (info.count === 0 ? ' is-empty' : '') },
                    el(wp.components.Button, {
                        variant: 'primary',
                        icon: 'plus',
                        className: 'bhc-add-step-dock-btn',
                        onClick: openInserter,
                    }, __('Add a step'))
                ),
                document.body
            );
        }

        plugins.registerPlugin('bhc-add-step-dock', { render: AddStepDock });
    })();
})((window as any).wp);
