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

    /* ---------- testimonials: a slow, endless drift; full text on hover, focus or tap ---------- */

    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    /**
     * Repeats the testimonials until one run is wider than the row, then doubles that run, so
     * sliding by exactly half (the CSS animation) loops with no visible jump.
     */
    function buildDrift(root: HTMLElement) {
        const track = root.querySelector<HTMLElement>('.bhc-testi-track');
        const viewport = root.querySelector<HTMLElement>('.bhc-testi-viewport');
        if (!track || !viewport) return;
        track.querySelectorAll('[data-bhc-clone]').forEach(function (c) { c.remove(); });
        const originals = Array.from(track.children) as HTMLElement[];
        root.classList.remove('is-moving');
        if (!originals.length || reduceMotion) return;

        function clone(el: HTMLElement): HTMLElement {
            const c = el.cloneNode(true) as HTMLElement;
            c.dataset.bhcClone = '1';
            c.setAttribute('aria-hidden', 'true');
            c.tabIndex = -1;
            return c;
        }
        const runWidth = track.scrollWidth || 1;
        const repeats = Math.max(1, Math.ceil(viewport.clientWidth / runWidth));
        for (let r = 1; r < repeats; r++) originals.forEach(function (o) { track.appendChild(clone(o)); });
        Array.from(track.children).slice(0, originals.length * repeats).forEach(function (o) { track.appendChild(clone(o as HTMLElement)); });
        track.style.setProperty('--bhc-testi-count', String(originals.length * repeats));
        root.classList.add('is-moving');
    }

    function setupTestimonials(root: HTMLElement) {
        const pop = root.querySelector<HTMLElement>('.bhc-testi-pop');
        if (!pop) return;
        let hideTimer = 0;

        function show(box: HTMLElement) {
            window.clearTimeout(hideTimer);
            pop!.innerHTML = box.innerHTML;
            pop!.hidden = false;
            root.classList.add('is-paused');
            const r = root.getBoundingClientRect();
            const b = box.getBoundingClientRect();
            // Laid over the box at its width, bottoms lined up, so it grows upward from the box.
            pop!.style.width = b.width + 'px';
            const h = pop!.offsetHeight;
            const left = Math.min(Math.max(0, b.left - r.left), Math.max(0, r.width - b.width));
            pop!.style.left = left + 'px';
            pop!.style.top = (b.bottom - r.top - h) + 'px';
        }
        function hideSoon() {
            window.clearTimeout(hideTimer);
            hideTimer = window.setTimeout(function () {
                pop!.hidden = true;
                root.classList.remove('is-paused');
            }, 180);
        }

        root.addEventListener('mouseover', function (e) {
            const box = (e.target as HTMLElement).closest<HTMLElement>('.bhc-testi');
            if (box) show(box);
            else if ((e.target as HTMLElement).closest('.bhc-testi-pop')) window.clearTimeout(hideTimer);
        });
        root.addEventListener('mouseleave', hideSoon);
        root.addEventListener('mouseout', function (e) {
            const to = e.relatedTarget as HTMLElement | null;
            if (!to || !to.closest || !(to.closest('.bhc-testi') || to.closest('.bhc-testi-pop'))) hideSoon();
        });
        root.addEventListener('focusin', function (e) {
            const box = (e.target as HTMLElement).closest<HTMLElement>('.bhc-testi');
            if (box) show(box);
        });
        root.addEventListener('focusout', hideSoon);
        // Phones: a tap opens it, a second tap (or a tap elsewhere) closes it.
        root.addEventListener('click', function (e) {
            // The opened testimonial covers its box, so tapping it is the "close" tap.
            if ((e.target as HTMLElement).closest('.bhc-testi-pop')) {
                pop.hidden = true;
                root.classList.remove('is-paused');
                return;
            }
            const box = (e.target as HTMLElement).closest<HTMLElement>('.bhc-testi');
            if (!box) return;
            if (!pop.hidden && pop.dataset.bhcFor === String(Array.from(box.parentElement!.children).indexOf(box))) {
                pop.hidden = true;
                root.classList.remove('is-paused');
            } else {
                show(box);
                pop.dataset.bhcFor = String(Array.from(box.parentElement!.children).indexOf(box));
            }
        });
        root.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                pop.hidden = true;
                root.classList.remove('is-paused');
            }
        });

        buildDrift(root);
        // The Customize preview swaps the testimonials in place and asks for a rebuild.
        root.addEventListener('bhc:testimonials-changed', function () {
            pop.hidden = true;
            buildDrift(root);
        });
        let resizeTimer = 0;
        window.addEventListener('resize', function () {
            window.clearTimeout(resizeTimer);
            resizeTimer = window.setTimeout(function () { buildDrift(root); }, 250);
        });
    }

    document.querySelectorAll<HTMLElement>('[data-bhc-testimonials]').forEach(setupTestimonials);
})();
