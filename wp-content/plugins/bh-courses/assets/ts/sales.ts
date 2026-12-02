/**
 * Sales Page (BHC_Sales_Page): Add to Cart opens the course's cart panel (a <dialog>), and
 * Pay with PayPal opens the PayPal link in a small window over the page.
 */
(function () {
    const MAX_QTY = 10;

    /**
     * Reads the price as Billy typed it ("$97", "$1,250.00", "€49 USD") into its currency
     * prefix, number and decimals; null when there's no number in it.
     */
    function parsePrice(text: string): { prefix: string; value: number; decimals: number } | null {
        const m = /^([^\d]*?)(\d[\d,]*(?:\.(\d+))?)/.exec(text.trim());
        if (!m) return null;
        return { prefix: m[1] || '', value: parseFloat((m[2] || '0').replace(/,/g, '')), decimals: (m[3] || '').length };
    }

    /** Puts the quantity and the price times quantity into the cart panel. */
    function updateCart(dialog: HTMLElement, qty: number) {
        const raw = dialog.dataset.bhcPrice || '';
        const parsed = parsePrice(raw);
        let text = raw;
        if (parsed) {
            text = parsed.prefix + (parsed.value * qty).toLocaleString('en-US', {
                minimumFractionDigits: parsed.decimals, maximumFractionDigits: parsed.decimals,
            });
        }
        dialog.querySelectorAll('[data-bhc-cart-price]').forEach(function (el) { el.textContent = text; });
        const out = dialog.querySelector('[data-bhc-qty-value]');
        if (out) out.textContent = String(qty);
        dialog.dataset.bhcQtyNow = String(qty);
        dialog.querySelectorAll<HTMLButtonElement>('[data-bhc-qty]').forEach(function (b) {
            const step = parseInt(b.dataset.bhcQty || '0', 10);
            b.disabled = (step < 0 && qty <= 1) || (step > 0 && qty >= MAX_QTY);
        });
    }

    document.addEventListener('click', function (e) {
        const target = e.target as HTMLElement | null;
        if (!target) return;

        const stepper = target.closest<HTMLButtonElement>('[data-bhc-qty]');
        if (stepper) {
            const dialog = stepper.closest<HTMLElement>('dialog.bhc-cart');
            if (dialog) {
                const now = parseInt(dialog.dataset.bhcQtyNow || '1', 10);
                const next = Math.min(MAX_QTY, Math.max(1, now + parseInt(stepper.dataset.bhcQty || '0', 10)));
                updateCart(dialog, next);
            }
            return;
        }

        const opener = target.closest<HTMLElement>('[data-bhc-cart-open]');
        if (opener) {
            const dialog = document.getElementById(opener.dataset.bhcCartOpen || '') as HTMLDialogElement | null;
            if (dialog && typeof dialog.showModal === 'function') {
                dialog.showModal();
                dialog.classList.add('is-open');
            }
            return;
        }

        const dialog = target.closest<HTMLDialogElement>('dialog.bhc-cart');
        // The close button, or a click on the dimmed backdrop (the dialog element itself).
        if (dialog && (target.closest('[data-bhc-cart-close]') || target === dialog)) {
            dialog.classList.remove('is-open');
            dialog.close();
            return;
        }

        const paypal = target.closest<HTMLAnchorElement>('a[data-bhc-paypal]');
        if (paypal) {
            const w = 480;
            const h = 720;
            const left = Math.max(0, Math.round(window.screenX + (window.outerWidth - w) / 2));
            const top = Math.max(0, Math.round(window.screenY + (window.outerHeight - h) / 2));
            const win = window.open(paypal.href, 'bhc-paypal', 'width=' + w + ',height=' + h + ',left=' + left + ',top=' + top);
            // A blocked pop-up falls back to following the link normally.
            if (win) {
                e.preventDefault();
                win.focus();
            }
        }
    });

    // Esc closes the dialog natively; keep the slide-in class in step.
    document.querySelectorAll<HTMLDialogElement>('dialog.bhc-cart').forEach(function (d) {
        d.addEventListener('close', function () { d.classList.remove('is-open'); });
    });
})();
