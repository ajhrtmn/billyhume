"use strict";
(function () {
    const wpNs = window.wp;
    const data = window.bhcSalesPreview;
    const api = wpNs && wpNs.customize;
    if (!api || !data)
        return;
    function esc(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }
    data.courses.forEach(function (id) {
        const box = () => document.querySelector('[data-bhc-sales-course="' + id + '"]');
        const key = data.option + '[courses][' + id + ']';
        api(key + '[description]', function (v) {
            v.bind(function (html) {
                var _a;
                const el = (_a = box()) === null || _a === void 0 ? void 0 : _a.querySelector('.bhc-sales-desc');
                if (el)
                    el.innerHTML = html;
            });
        });
        api(key + '[contents]', function (v) {
            v.bind(function (json) {
                var _a, _b;
                const ol = (_a = box()) === null || _a === void 0 ? void 0 : _a.querySelector('.bhc-sales-toc ol');
                const count = (_b = box()) === null || _b === void 0 ? void 0 : _b.querySelector('.bhc-sales-toc-count');
                if (!ol)
                    return;
                let rows = [];
                try {
                    const parsed = JSON.parse(json || '[]');
                    rows = Array.isArray(parsed) ? parsed : [];
                }
                catch (e) {
                    return;
                }
                ol.innerHTML = rows.map(function (r) {
                    const text = (r.text || '').trim();
                    return '<li><strong>' + esc(r.title || '') + '</strong>'
                        + (text ? '<p>' + esc(text).replace(/\n/g, '<br>') + '</p>' : '') + '</li>';
                }).join('');
                // "12 lessons": swap just the number, keeping the wording.
                if (count)
                    count.textContent = (count.textContent || '').replace(/\d+/, String(rows.length));
            });
        });
        api(key + '[purchase_heading]', function (v) {
            v.bind(function (text) {
                var _a;
                const el = (_a = box()) === null || _a === void 0 ? void 0 : _a.querySelector('.bhc-sales-purchase-heading');
                if (el)
                    el.textContent = text;
            });
        });
        // The price shows in the purchase area and twice in the cart panel.
        api(key + '[purchase_price]', function (v) {
            v.bind(function (text) {
                var _a, _b, _c;
                const p = (_a = box()) === null || _a === void 0 ? void 0 : _a.querySelector('.bhc-sales-price');
                if (p) {
                    p.textContent = text;
                    p.hidden = text.trim() === '';
                }
                (_b = box()) === null || _b === void 0 ? void 0 : _b.querySelectorAll('[data-bhc-cart-price]').forEach(function (el) { el.textContent = text; });
                const cart = (_c = box()) === null || _c === void 0 ? void 0 : _c.querySelector('dialog.bhc-cart');
                if (cart)
                    cart.dataset.bhcPrice = text;
            });
        });
        api(key + '[purchase_text]', function (v) {
            v.bind(function (html) {
                var _a;
                const el = (_a = box()) === null || _a === void 0 ? void 0 : _a.querySelector('.bhc-sales-purchase-text');
                if (el)
                    el.innerHTML = html;
            });
        });
        [1, 2, 3].forEach(function (n) {
            const item = () => { var _a; return (_a = box()) === null || _a === void 0 ? void 0 : _a.querySelector('[data-bhc-feature="' + n + '"]'); };
            api(key + '[feature' + n + '_title]', function (v) {
                v.bind(function (text) {
                    var _a;
                    const el = (_a = item()) === null || _a === void 0 ? void 0 : _a.querySelector('.bhc-sales-feature-title');
                    if (el)
                        el.textContent = text;
                });
            });
            api(key + '[feature' + n + '_text]', function (v) {
                v.bind(function (text) {
                    var _a;
                    const el = (_a = item()) === null || _a === void 0 ? void 0 : _a.querySelector('.bhc-sales-feature-text');
                    if (el)
                        el.innerHTML = esc(text).replace(/\n/g, '<br>');
                });
            });
        });
        // Same markup as BHC_Sales_Page::testimonials(); sales.ts then rebuilds the drift.
        api(key + '[testimonials]', function (v) {
            v.bind(function (json) {
                var _a;
                const root = (_a = box()) === null || _a === void 0 ? void 0 : _a.querySelector('[data-bhc-testimonials]');
                const track = root === null || root === void 0 ? void 0 : root.querySelector('.bhc-testi-track');
                if (!root || !track)
                    return;
                let rows = [];
                try {
                    const parsed = JSON.parse(json || '[]');
                    rows = Array.isArray(parsed) ? parsed : [];
                }
                catch (e) {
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
                var _a;
                const a = (_a = box()) === null || _a === void 0 ? void 0 : _a.querySelector('.bhc-sales-buy');
                if (a && url)
                    a.href = url;
            });
        });
    });
    // Same markup as BHC_Sales_Page::faq(); answers as plain paragraphs (links appear after saving).
    api(data.option + '[faq]', function (v) {
        v.bind(function (json) {
            const root = document.querySelector('[data-bhc-faq]');
            const list = root === null || root === void 0 ? void 0 : root.querySelector('.bhc-faq-list');
            if (!root || !list)
                return;
            let rows = [];
            try {
                const parsed = JSON.parse(json || '[]');
                rows = Array.isArray(parsed) ? parsed : [];
            }
            catch (e) {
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
            if (el)
                el.textContent = text.replace('{year}', data.year);
        });
    });
})();
