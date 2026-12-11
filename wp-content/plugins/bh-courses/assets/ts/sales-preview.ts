/**
 * Customize preview for the Sales Page (BHC_Sales_Page): text edits go straight into the
 * page as you type, instead of reloading the preview on every keystroke.
 */
interface BhcSalesPreviewData { option: string; courses: number[]; year: string; }
interface BhcSalesValue { bind(cb: (value: string) => void): void; }

(function () {
    const wpNs = (window as unknown as { wp?: { customize?: (id: string, cb: (v: BhcSalesValue) => void) => void } }).wp;
    const data = (window as unknown as { bhcSalesPreview?: BhcSalesPreviewData }).bhcSalesPreview;
    const api = wpNs && wpNs.customize;
    if (!api || !data) return;

    function esc(text: string): string {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    data.courses.forEach(function (id) {
        const box = () => document.querySelector('[data-bhc-sales-course="' + id + '"]');
        const key = data.option + '[courses][' + id + ']';

        api(key + '[description]', function (v) {
            v.bind(function (html) {
                const el = box()?.querySelector('.bhc-sales-desc');
                if (el) el.innerHTML = html;
            });
        });

        api(key + '[contents]', function (v) {
            v.bind(function (json) {
                const ol = box()?.querySelector('.bhc-sales-toc ol');
                const count = box()?.querySelector('.bhc-sales-toc-count');
                if (!ol) return;
                let rows: { title?: string; text?: string }[] = [];
                try {
                    const parsed = JSON.parse(json || '[]');
                    rows = Array.isArray(parsed) ? parsed : [];
                } catch (e) {
                    return;
                }
                ol.innerHTML = rows.map(function (r) {
                    const text = (r.text || '').trim();
                    return '<li><strong>' + esc(r.title || '') + '</strong>'
                        + (text ? '<p>' + esc(text).replace(/\n/g, '<br>') + '</p>' : '') + '</li>';
                }).join('');
                // "12 lessons": swap just the number, keeping the wording.
                if (count) count.textContent = (count.textContent || '').replace(/\d+/, String(rows.length));
            });
        });

        api(key + '[purchase_heading]', function (v) {
            v.bind(function (text) {
                const el = box()?.querySelector('.bhc-sales-purchase-heading');
                if (el) el.textContent = text;
            });
        });

        // The price shows in the purchase area and twice in the cart panel.
        api(key + '[purchase_price]', function (v) {
            v.bind(function (text) {
                const p = box()?.querySelector<HTMLElement>('.bhc-sales-price');
                if (p) {
                    p.textContent = text;
                    p.hidden = text.trim() === '';
                }
                box()?.querySelectorAll('[data-bhc-cart-price]').forEach(function (el) { el.textContent = text; });
                const cart = box()?.querySelector<HTMLElement>('dialog.bhc-cart');
                if (cart) cart.dataset.bhcPrice = text;
            });
        });

        api(key + '[purchase_text]', function (v) {
            v.bind(function (html) {
                const el = box()?.querySelector('.bhc-sales-purchase-text');
                if (el) el.innerHTML = html;
            });
        });

        [1, 2, 3].forEach(function (n) {
            const item = () => box()?.querySelector('[data-bhc-feature="' + n + '"]');
            api(key + '[feature' + n + '_title]', function (v) {
                v.bind(function (text) {
                    const el = item()?.querySelector('.bhc-sales-feature-title');
                    if (el) el.textContent = text;
                });
            });
            api(key + '[feature' + n + '_text]', function (v) {
                v.bind(function (text) {
                    const el = item()?.querySelector('.bhc-sales-feature-text');
                    if (el) el.innerHTML = esc(text).replace(/\n/g, '<br>');
                });
            });
        });

        // Same markup as BHC_Sales_Page::testimonials(); sales.ts then rebuilds the drift.
        api(key + '[testimonials]', function (v) {
            v.bind(function (json) {
                const root = box()?.querySelector<HTMLElement>('[data-bhc-testimonials]');
                const track = root?.querySelector('.bhc-testi-track');
                if (!root || !track) return;
                let rows: { name?: string; detail?: string; text?: string }[] = [];
                try {
                    const parsed = JSON.parse(json || '[]');
                    rows = Array.isArray(parsed) ? parsed : [];
                } catch (e) {
                    return;
                }
                rows = rows.filter(function (r) { return (r.text || '').trim() !== ''; });
                track.innerHTML = rows.map(function (r) {
                    return '<figure class="bhc-testi" tabindex="0"><blockquote><p>' + esc(r.text || '').replace(/\n/g, '<br>') + '</p></blockquote>'
                        + '<figcaption>' + (r.name ? '<strong>' + esc(r.name) + '</strong>' : '')
                        + (r.detail ? '<span>' + esc(r.detail) + '</span>' : '') + '</figcaption></figure>';
                }).join('');
                root.hidden = rows.length === 0;
                root.dispatchEvent(new CustomEvent('bhc:testimonials-changed'));
            });
        });

        api(key + '[buy_url]', function (v) {
            v.bind(function (url) {
                const a = box()?.querySelector<HTMLAnchorElement>('.bhc-sales-buy');
                if (a && url) a.href = url;
            });
        });
    });

    // Same markup as BHC_Sales_Page::faq(); answers as plain paragraphs (links appear after saving).
    api(data.option + '[faq]', function (v) {
        v.bind(function (json) {
            const root = document.querySelector<HTMLElement>('[data-bhc-faq]');
            const list = root?.querySelector('.bhc-faq-list');
            if (!root || !list) return;
            let rows: { q?: string; a?: string }[] = [];
            try {
                const parsed = JSON.parse(json || '[]');
                rows = Array.isArray(parsed) ? parsed : [];
            } catch (e) {
                return;
            }
            rows = rows.filter(function (r) { return (r.q || '').trim() !== ''; });
            list.innerHTML = rows.map(function (r) {
                const paras = (r.a || '').split(/\n\s*\n/).map(function (p) { return '<p>' + esc(p).replace(/\n/g, '<br>') + '</p>'; }).join('');
                return '<details class="bhc-faq-item" name="bhc-faq"><summary><span class="bhc-faq-icon" aria-hidden="true">?</span>'
                    + '<span class="bhc-faq-q">' + esc(r.q || '') + '</span></summary><div class="bhc-faq-a">' + paras + '</div></details>';
            }).join('');
            root.hidden = rows.length === 0;
        });
    });

    api(data.option + '[footer_copyright]', function (v) {
        v.bind(function (text) {
            const el = document.querySelector('.bhc-site-footer-inner > span');
            if (el) el.textContent = text.replace('{year}', data.year);
        });
    });
})();
