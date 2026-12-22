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

    /* ---------- the cart panel as the real WooCommerce cart (Store API) ---------- */

    interface Money { currency_minor_unit: number; currency_prefix: string; currency_suffix: string }
    interface StoreItem {
        key: string;
        id: number;
        name: string;
        quantity: number;
        quantity_limits: { minimum: number; maximum: number; multiple_of: number };
        images: { thumbnail: string; alt: string }[];
        totals: Money & { line_total: string };
    }
    interface StoreCart { items: StoreItem[]; totals: Money & { total_price: string } }

    function text(html: string): string {
        return new DOMParser().parseFromString(html, 'text/html').documentElement.textContent || '';
    }

    function money(value: string, m: Money): string {
        const minor = m.currency_minor_unit || 0;
        return m.currency_prefix + (parseInt(value, 10) / Math.pow(10, minor)).toFixed(minor) + m.currency_suffix;
    }

    function el<K extends keyof HTMLElementTagNameMap>(tag: K, cls: string, label?: string): HTMLElementTagNameMap[K] {
        const e = document.createElement(tag);
        if (cls) e.className = cls;
        if (label !== undefined) e.textContent = label;
        return e;
    }

    function setUpCart(dialog: HTMLDialogElement) {
        const base = dialog.dataset.store || '';
        const product = parseInt(dialog.dataset.product || '0', 10);
        const words = JSON.parse(dialog.dataset.words || '{}') as Record<string, string>;
        const list = dialog.querySelector<HTMLElement>('[data-bhc-cart-items]');
        const total = dialog.querySelector<HTMLElement>('[data-bhc-cart-total]');
        const checkout = dialog.querySelector<HTMLAnchorElement>('[data-bhc-cart-checkout]');
        const note = dialog.querySelector<HTMLElement>('.bhc-cart-note');
        if (!base || !product || !list || !total || !checkout) return null;
        const fallback = checkout.href;
        // WHY: the course keeps the cart picture picked in Customize, not the store's product image (the logo).
        const coursePic = list.querySelector('.bhc-cart-thumb img')?.cloneNode(true) as HTMLImageElement | undefined;
        let nonce = '';

        function call(path: string, body?: object): Promise<StoreCart> {
            return fetch(base + path, {
                method: body ? 'POST' : 'GET',
                credentials: 'same-origin',
                headers: body ? { 'Content-Type': 'application/json', Nonce: nonce } : {},
                body: body ? JSON.stringify(body) : undefined,
            }).then(function (r) {
                nonce = r.headers.get('Nonce') || nonce;
                if (!r.ok) throw new Error(String(r.status));
                return r.json() as Promise<StoreCart>;
            });
        }

        function render(cart: StoreCart) {
            list!.replaceChildren();
            dialog.dataset.busy = '';
            if (!cart.items.length) {
                list!.appendChild(el('p', 'bhc-cart-empty', words.empty));
            }
            cart.items.forEach(function (item) {
                const row = el('div', 'bhc-cart-item');
                const thumb = el('div', 'bhc-cart-thumb');
                const pic = item.images[0];
                if (item.id === product && coursePic) {
                    thumb.appendChild(coursePic.cloneNode(true));
                } else if (pic) {
                    const img = el('img', '');
                    img.src = pic.thumbnail;
                    img.alt = text(pic.alt || item.name);
                    thumb.appendChild(img);
                }
                const name = el('div', 'bhc-cart-name');
                name.appendChild(el('strong', '', text(item.name)));
                const tools = el('div', 'bhc-cart-tools');
                // Plus and minus only for things you can have more than one of (not a course).
                if (item.quantity_limits.maximum > 1) {
                    const step = item.quantity_limits.multiple_of || 1;
                    const less = el('button', 'bhc-cart-qty-btn', '−');
                    less.type = 'button';
                    less.setAttribute('aria-label', words.fewer || '');
                    less.disabled = item.quantity - step < item.quantity_limits.minimum;
                    less.addEventListener('click', function () { change('update-item', { key: item.key, quantity: item.quantity - step }); });
                    const more = el('button', 'bhc-cart-qty-btn', '+');
                    more.type = 'button';
                    more.setAttribute('aria-label', words.more || '');
                    more.disabled = item.quantity + step > item.quantity_limits.maximum;
                    more.addEventListener('click', function () { change('update-item', { key: item.key, quantity: item.quantity + step }); });
                    tools.append(less, el('span', 'bhc-cart-qty', String(item.quantity)), more);
                }
                const remove = el('button', 'bhc-cart-remove', words.remove);
                remove.type = 'button';
                remove.addEventListener('click', function () { change('remove-item', { key: item.key }); });
                tools.appendChild(remove);
                name.appendChild(tools);
                row.append(thumb, name, el('span', 'bhc-cart-price', money(item.totals.line_total, item.totals)));
                list!.appendChild(row);
            });
            total!.textContent = money(cart.totals.total_price, cart.totals);
            checkout!.hidden = !cart.items.length;
            checkout!.href = dialog.dataset.checkout || fallback;
            if (note) note.hidden = !cart.items.length;
        }

        function failed() {
            dialog.dataset.busy = '';
            list!.querySelector('.bhc-cart-error')?.remove();
            list!.appendChild(el('p', 'bhc-cart-error', words.error));
            // Without the Store API, Check Out still works: the buy link puts the course in the cart.
            checkout!.href = fallback;
            checkout!.hidden = false;
        }

        function change(path: string, body: object) {
            dialog.dataset.busy = '1';
            call('cart/' + path, body).then(render).catch(function () { call('cart').then(render).catch(failed); });
        }

        // Opening the panel: put the course in the real cart (once), then show what's in it.
        return function open() {
            dialog.dataset.busy = '1';
            call('cart')
                .then(function (cart) {
                    if (cart.items.some(function (i) { return i.id === product; })) return cart;
                    return call('cart/add-item', { id: product, quantity: 1 });
                })
                .then(render)
                .catch(failed);
        };
    }

    const cartOpeners = new Map<HTMLDialogElement, (() => void) | null>();
    document.addEventListener('click', function (e) {
        const opener = (e.target as HTMLElement | null)?.closest<HTMLElement>('[data-bhc-cart-open]');
        const dialog = opener ? document.getElementById(opener.dataset.bhcCartOpen || '') as HTMLDialogElement | null : null;
        if (!dialog || !dialog.dataset.store) return;
        if (!cartOpeners.has(dialog)) cartOpeners.set(dialog, setUpCart(dialog));
        cartOpeners.get(dialog)?.();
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
    const drifts = new Map<HTMLElement, number>();

    /**
     * Moves the row a little every frame. WHY not a CSS animation: Safari played the long
     * slide wrong on some Macs (a fast pass, then empty space), with correct measurements.
     */
    function drift(root: HTMLElement, track: HTMLElement, viewport: HTMLElement, shift: number, seconds: number) {
        window.cancelAnimationFrame(drifts.get(root) || 0);
        const perMs = shift / (seconds * 1000);
        let pos = 0;
        let last = 0;
        function frame(now: number) {
            // WHY is-touched: phones keep :hover on the last spot tapped, which held the row still.
            const held = root.classList.contains('is-paused') || viewport.matches(':focus-within')
                || (!root.classList.contains('is-touched') && viewport.matches(':hover'));
            if (last && !held) pos = (pos + (now - last) * perMs) % shift;
            last = now;
            track.style.transform = 'translateX(' + (-pos).toFixed(2) + 'px)';
            drifts.set(root, window.requestAnimationFrame(frame));
        }
        drifts.set(root, window.requestAnimationFrame(frame));
    }

    function buildDrift(root: HTMLElement) {
        const track = root.querySelector<HTMLElement>('.bhc-testi-track');
        const viewport = root.querySelector<HTMLElement>('.bhc-testi-viewport');
        if (!track || !viewport) return;
        track.querySelectorAll('[data-bhc-clone]').forEach(function (c) { c.remove(); });
        const originals = Array.from(track.children) as HTMLElement[];
        root.classList.remove('is-moving');
        window.cancelAnimationFrame(drifts.get(root) || 0);
        track.style.transform = '';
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
        // Slide exactly to where the repeated set starts, then wrap: a seamless loop.
        const all = track.children;
        const copyStart = all[originals.length * repeats] as HTMLElement | undefined;
        const shift = copyStart ? copyStart.offsetLeft - (all[0] as HTMLElement).offsetLeft : 0;
        if (shift <= 0) return;
        // Customize -> Course boxes -> testimonial speed: seconds per box.
        const perBox = parseFloat(getComputedStyle(root).getPropertyValue('--bh-comp-sales_course-testimonial_speed')) || 8;
        root.classList.add('is-moving');
        drift(root, track, viewport, shift, perBox * originals.length * repeats);
    }

    function setupTestimonials(root: HTMLElement) {
        const pop = root.querySelector<HTMLElement>('.bhc-testi-pop');
        if (!pop) return;
        let hideTimer = 0;
        // WHY: after a touch, phones send a pretend hover and click; those are ignored so a
        // tap is handled once, by the touch code below.
        let lastTouch = 0;
        const fromTouch = function () { return Date.now() - lastTouch < 800; };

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

        function hideNow() {
            window.clearTimeout(hideTimer);
            pop!.hidden = true;
            root.classList.remove('is-paused');
        }
        // Phones: the row stops the moment a finger touches it, so the tap lands on the box
        // under the finger; lifting opens it, and a second tap (or a tap elsewhere) closes it.
        root.addEventListener('pointerdown', function (e) {
            if (e.pointerType === 'mouse') return;
            lastTouch = Date.now();
            root.classList.add('is-paused', 'is-touched');
        });
        root.addEventListener('pointermove', function (e) {
            if (e.pointerType === 'mouse') root.classList.remove('is-touched');
        });
        root.addEventListener('pointercancel', function () {
            if (pop.hidden) root.classList.remove('is-paused');
        });
        root.addEventListener('pointerup', function (e) {
            if (e.pointerType === 'mouse') return;
            lastTouch = Date.now();
            const target = e.target as HTMLElement;
            const box = target.closest<HTMLElement>('.bhc-testi');
            if (target.closest('.bhc-testi-pop') || !box) { hideNow(); return; }
            const index = String(Array.from(box.parentElement!.children).indexOf(box));
            if (!pop.hidden && pop.dataset.bhcFor === index) { hideNow(); return; }
            show(box);
            pop.dataset.bhcFor = index;
        });
        document.addEventListener('pointerup', function (e) {
            if (e.pointerType !== 'mouse' && !pop.hidden && !root.contains(e.target as Node)) hideNow();
        });

        root.addEventListener('mouseover', function (e) {
            if (fromTouch()) return;
            const box = (e.target as HTMLElement).closest<HTMLElement>('.bhc-testi');
            if (box) show(box);
            else if ((e.target as HTMLElement).closest('.bhc-testi-pop')) window.clearTimeout(hideTimer);
        });
        root.addEventListener('mouseleave', function () { if (!fromTouch()) hideSoon(); });
        root.addEventListener('mouseout', function (e) {
            if (fromTouch()) return;
            const to = e.relatedTarget as HTMLElement | null;
            if (!to || !to.closest || !(to.closest('.bhc-testi') || to.closest('.bhc-testi-pop'))) hideSoon();
        });
        // WHY: a tap also focuses the box, which reopened a testimonial the same tap had just closed
        // (and kept the row stopped). Cancelling the pretend mousedown keeps focus where it was.
        root.addEventListener('mousedown', function (e) { if (fromTouch()) e.preventDefault(); });
        root.addEventListener('focusin', function (e) {
            const box = (e.target as HTMLElement).closest<HTMLElement>('.bhc-testi');
            if (box) show(box);
        });
        root.addEventListener('focusout', hideSoon);
        // Keyboard and older browsers without pointer events: a click opens and closes it.
        root.addEventListener('click', function (e) {
            if (fromTouch()) return;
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
