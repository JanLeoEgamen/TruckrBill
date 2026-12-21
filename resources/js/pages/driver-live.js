/*
 * The driver's page, live position (driver/trips.blade.php, a public page without #page-root).
 *
 * "Start driving" is the driver's consent: only after it does this page ask the phone for its location
 * (one fresh reading per interval) and send it, to the driver's own trip while it is on the road. The
 * server says when to stop (the trip is closed, the switch is off, the phone signed out): `stop` in its answer.
 * The choice survives the page reloading (localStorage), so the phone keeps sharing after a refresh without
 * asking again; "Stop", a closed trip or a refusal forgets it.
 *
 * "Start trip" (the form with data-share-trip) also starts it, when live position is on: the press is the consent.
 *
 * A web page can only read the location while it is open and the phone is awake, so the page also asks the phone
 * to keep the screen on (Wake Lock) and says so in words. "I arrived" forms get the place filled in just before
 * they are posted; without a place (denied, slow) they are posted anyway: the time still counts.
 */
import { confirmDialog } from '../ui/confirm-dialog';

const KEY = 'truckrbill.driving';

const remembered = () => {
    try {
        return localStorage.getItem(KEY);
    } catch (error) {
        return null;
    }
};

const remember = (tripId) => {
    try {
        if (tripId === null) {
            localStorage.removeItem(KEY);
        } else {
            localStorage.setItem(KEY, String(tripId));
        }
    } catch (error) {
        // A phone that cannot keep it only asks again after a reload.
    }
};

const here = (timeout) => new Promise((resolve, reject) => {
    if (!('geolocation' in navigator)) {
        reject(new Error('unavailable'));

        return;
    }

    navigator.geolocation.getCurrentPosition(resolve, reject, { enableHighAccuracy: true, timeout, maximumAge: 30000 });
});

const start = ({ signal } = {}) => {
    const blocks = [...document.querySelectorAll('[data-live-trip]')];
    const arriveForms = [...document.querySelectorAll('form[data-arrive]')];
    const timers = new Set();

    /* ---- "I arrived": the place, then the post ---- */
    arriveForms.forEach((form) => {
        // The place is read, then the form is posted. Nothing is asked of the phone before the driver has said yes.
        const send = () => {
            // Start trip with live position on is also the consent to share the truck's place (the question says so in words): the
            // choice is remembered like Start driving, and the page that loads after the post carries on by itself.
            if (form.dataset.shareTrip && blocks.some((block) => block.dataset.liveTrip === form.dataset.shareTrip)) {
                remember(form.dataset.shareTrip);
            }

            const button = form.querySelector('button');

            if (button) {
                button.disabled = true;
            }

            here(8000)
                .then((position) => {
                    form.elements.latitude.value = position.coords.latitude;
                    form.elements.longitude.value = position.coords.longitude;
                })
                .catch(() => {})
                .finally(() => form.submit());
        };

        form.addEventListener('submit', (event) => {
            event.preventDefault();

            // A press that cannot be undone (the first one stands) asks first, in the same dialog as the rest of the app.
            if (!form.dataset.confirm) {
                send();

                return;
            }

            confirmDialog({
                title: form.dataset.confirmTitle ?? '',
                text: form.dataset.confirm,
                yes: form.dataset.confirmYes ?? 'OK',
                no: form.dataset.confirmNo ?? 'Cancel',
            }).then((yes) => {
                if (yes) {
                    send();
                }
            });
        }, { signal });
    });

    /* ---- Start driving ---- */
    let active = null; // { block, timer, wake, busy }

    const say = (block, text) => {
        const line = block.querySelector('[data-live-status]');

        line.textContent = text ?? '';
        line.classList.toggle('hidden', !text);
    };

    const clock = () => new Date().toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });

    const buttons = (block, driving) => {
        block.querySelector('[data-live-start]').classList.toggle('hidden', driving);
        block.querySelector('[data-live-stop]').classList.toggle('hidden', !driving);
    };

    const halt = (message, { forget = true, reload = false } = {}) => {
        if (!active) {
            return;
        }

        const { block } = active;

        clearInterval(active.timer);
        timers.delete(active.timer);
        active.wake?.release?.().catch(() => {});
        active = null;

        if (forget) {
            remember(null);
        }

        buttons(block, false);
        say(block, message);

        // The trip moved on (closed, taken off the road): show the page as it is now.
        if (reload) {
            const later = setTimeout(() => location.reload(), 2500);

            timers.add(later);
        }
    };

    const hold = async () => {
        try {
            if (active && 'wakeLock' in navigator) {
                active.wake = await navigator.wakeLock.request('screen');
            }
        } catch (error) {
            // Not every phone lets a page keep the screen on; the words under the button already say to.
        }
    };

    // One reading, one post. A reading that fails is told in words and tried again at the next tick.
    const tick = async () => {
        const mine = active;

        if (!mine || mine.busy) {
            return;
        }

        mine.busy = true;

        try {
            let position;

            try {
                position = await here(20000);
            } catch (error) {
                if (active === mine) {
                    if (error.code === 1) {
                        // A phone never asks on a page that is not https (or localhost): say that, not "allow it in settings".
                        halt(window.isSecureContext ? mine.block.dataset.denied : mine.block.dataset.insecure);
                    } else {
                        say(mine.block, mine.block.dataset.lost);
                    }
                }

                return;
            }

            const { block } = mine;
            const response = await fetch(block.dataset.url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': block.dataset.token },
                body: JSON.stringify({ latitude: position.coords.latitude, longitude: position.coords.longitude, accuracy: position.coords.accuracy }),
            });

            if (response.status === 419) {
                // The page is old (its token ended): load it again; the choice is remembered.
                location.reload();

                return;
            }

            const body = await response.json().catch(() => ({}));

            if (body.stop) {
                halt(body.message || block.dataset.ended, { reload: true });

                return;
            }

            if (active === mine) {
                say(block, response.ok ? block.dataset.on.replace(':time', clock()) : (body.message || block.dataset.lost));
            }
        } catch (error) {
            // Offline for a moment (a tunnel): the next tick tries again.
            if (active === mine) {
                say(mine.block, mine.block.dataset.lost);
            }
        } finally {
            mine.busy = false;
        }
    };

    const begin = (block) => {
        if (!('geolocation' in navigator)) {
            say(block, block.dataset.unavailable);

            return;
        }

        halt(null, { forget: false });
        remember(block.dataset.liveTrip);

        const mine = { block, timer: null, wake: null, busy: false };

        active = mine;
        buttons(block, true);
        say(block, block.dataset.waiting);

        // The first reading goes at once (this is where the phone asks for permission); the rest follow the interval.
        tick();
        mine.timer = setInterval(tick, Math.max(30, Number(block.dataset.every)) * 1000);
        timers.add(mine.timer);
        hold();
    };

    blocks.forEach((block) => {
        block.querySelector('[data-live-start]').addEventListener('click', () => begin(block), { signal });
        block.querySelector('[data-live-stop]').addEventListener('click', () => halt(null), { signal });
    });

    // The screen woke again: the wake lock ended when it went dark.
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden && active) {
            hold();
            tick();
        }
    }, { signal });

    // After a reload the phone carries on without asking again (it already has the permission).
    const again = blocks.find((block) => block.dataset.liveTrip === remembered());

    if (again) {
        begin(again);
    } else if (remembered() !== null && blocks.length > 0) {
        // The remembered trip is not on the road any more.
        remember(null);
    }

    // The page used to refresh itself with a meta tag; while the phone is sharing that would cut it off, so the
    // script refreshes it instead, and only when nothing is being shared.
    if (document.querySelector('[data-live-refresh]')) {
        const refresh = setInterval(() => {
            if (!active && !document.hidden) {
                location.reload();
            }
        }, 120000);

        timers.add(refresh);
    }

    signal?.addEventListener('abort', () => {
        halt(null, { forget: false });
        timers.forEach((timer) => { clearInterval(timer); clearTimeout(timer); });
    });
};

export default start;
