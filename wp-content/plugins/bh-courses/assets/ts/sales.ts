/**
 * Sales Page (BHC_Sales_Page): Add to Cart opens the course's cart panel (a <dialog>), and
 * Pay with PayPal opens the PayPal link in a small window over the page.
 */
(function () {
    document.addEventListener('click', function (e) {
        const target = e.target as HTMLElement | null;
        if (!target) return;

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
