/**
 * Sales Page (BHC_Sales_Page): Add to Cart opens the course's cart panel (a <dialog>), and
 * Pay with PayPal opens the PayPal link in a small window over the page.
 */
(function () {
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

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

    /* ---------- trailer: starts silent, "Play with sound" starts it over, ends on a still card ---------- */

    interface TrailerPlayer {
        on(event: string, cb: (v?: { seconds?: number; duration?: number }) => void): void;
        play(): void;
        mute(): void;
        unmute(): void;
        setVolume(percent: number): void;
        setCurrentTime(seconds: number): void;
        getMuted(cb: (muted: boolean) => void): void;
    }

    // WHY: Bunny remembers "muted" for all its videos, so our silent start would leave the
    // lessons silent too. This note tells courses.ts to turn the sound back on, once.
    function noteMuted(byUs: boolean) {
        try {
            if (byUs) localStorage.setItem('bhc_trailer_muted', '1');
            else localStorage.removeItem('bhc_trailer_muted');
        } catch (e) { /* storage blocked: nothing to remember */ }
    }

    document.querySelectorAll<HTMLElement>('[data-bhc-trailer]').forEach(function (box) {
        const frame = box.querySelector('iframe');
        const button = box.querySelector<HTMLButtonElement>('[data-bhc-play-sound]');
        const lib = (window as unknown as { playerjs?: { Player: new (f: HTMLIFrameElement) => TrailerPlayer } }).playerjs;
        if (!frame || !button || !lib) return;
        const player = new lib.Player(frame);
        let time = 0;
        let lastCheck = Date.now();
        let leaving = false;
        function fadeAway() {
            leaving = true;
            button!.classList.add('is-leaving');
            window.setTimeout(function () { button!.hidden = true; }, 700); // after the fade in sales.css
        }
        player.on('ready', function () {
            button.hidden = false;
            player.getMuted(function (muted) { if (!muted) noteMuted(true); });
            player.mute();
            if (!reduceMotion) player.play();
        });
        player.on('ended', function () { box.classList.add('is-ended'); });
        // WHY not :hover: once the card is gone the mouse is over Bunny's frame, which not every
        // browser reports here, so the card returns when the mouse shows up elsewhere on the page.
        const card = box.querySelector('.bhc-sales-end');
        const peek = function () { box.classList.add('is-peeking'); };
        card?.addEventListener('pointerenter', peek);
        card?.addEventListener('pointermove', peek);
        const unpeek = function (e: Event) {
            if (!box.contains(e.target as Node)) box.classList.remove('is-peeking');
        };
        document.addEventListener('pointermove', unpeek);
        document.addEventListener('pointerdown', unpeek);
        document.documentElement.addEventListener('pointerleave', function () { box.classList.remove('is-peeking'); });
        player.on('timeupdate', function (v) {
            time = v?.seconds ?? time;
            const left = (v?.duration || 0) - time;
            // A hair before the end, so the controls never flash up first.
            if (v?.duration && left < 0.3) box.classList.add('is-ended');
            else if (left > 1) box.classList.remove('is-ended');
            // Sound turned on with the player's own control: the button has nothing left to offer.
            if (button.hidden || leaving || Date.now() - lastCheck < 2000) return;
            lastCheck = Date.now();
            player.getMuted(function (muted) {
                if (muted || leaving) return;
                noteMuted(false);
                fadeAway();
            });
        });
        button.addEventListener('click', function () {
            if (leaving) return;
            fadeAway();
            noteMuted(false);
            box.classList.remove('is-ended');
            player.unmute();
            player.setVolume(100);
            player.setCurrentTime(0);
            player.play();
            // WHY: the player can drop a jump while it's still loading, so ask once more.
            window.setTimeout(function () { if (time > 3) player.setCurrentTime(0); }, 800);
            frame.focus();
        });
    });

    /* ---------- testimonials: a slow, endless drift; full text on hover, focus or tap ---------- */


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
