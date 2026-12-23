/**
 * A short "well done" effect for a milestone: a badge pops in over a soft screen, its check draws itself, a line
 * rises under it and (for the big moments) a few specks burst out of it. It is the same effect the driver sees after
 * a correct PIN (app.css, "Celebrate"), in the theme's colour.
 *
 * A controller asks for it with `->with('celebrate', 'trip-closed')` next to its success message. The layout's
 * flash element then carries `data-celebrate`, and this module plays it in the two places a flash is read:
 *   - a full page load: at import, below;
 *   - soft navigation: ui/soft-nav.js calls celebrate() with the flash it reads from the page that came back.
 *
 * Two shapes. Alone it never takes a click (pointer-events none), removes itself, and is gone at once with reduced
 * motion. When the person has more of the same work waiting (`next`, from App\Support\CelebrateNext: the layout's
 * flash element carries data-next-label / -url / -count) it STAYS, with that as the main button ("Confirm another
 * trip") and a Continue button that just closes it; Escape closes it too. It has no timer then: the person decides.
 * Only an ARRIVED milestone gets one: a refused action, a send back or a disapproval never calls it.
 */

// What each milestone says. `big` adds the burst and stays a little longer. A kind not listed here still plays,
// small, with the flash message under a plain "Done".
const KINDS = {
    'trip-closed': { big: true, title: 'Trip closed', sub: 'It waits for the weekly billing.' },
    'bill-closed': { big: true, title: 'Bill closed', sub: 'Paid. Nothing more to do.' },
    'trip-confirmed': { title: 'Trip confirmed' },
    'trip-dispatched': { title: 'Truck dispatched', sub: 'It is on the road.' },
    // The driver's own page (a full load: driver/trips prints the marker).
    'driver-started': { title: 'Trip started', sub: 'Drive safe.' },
    'driver-arrived': { title: 'Arrived', sub: 'Your arrival was saved.' },
    'bills-made': { title: 'Bills made' },
    'schedule-saved': { title: 'Schedule saved', useMessage: true },
    'trip-added': { title: 'Trip added' },
    'incident-approved': { title: 'Incident approved', sub: 'The company is told.' },
    'adjustment-approved': { title: 'Adjustment approved', sub: 'It goes on the next bill.' },
    'incident-validated': { title: 'Report validated', sub: 'A manager adds its charges.' },
    'incident-charged': { title: 'Charge added' },
    'bill-step': { title: 'Done', useMessage: true },
};

const SPECKS = 14;
const SMALL_MS = 1500;
const BIG_MS = 2300;

const make = (tag, className) => {
    const element = document.createElement(tag);

    element.className = className;

    return element;
};

// Only a page of this app can be the next step, whatever the flash said.
const safe = (next) => {
    try {
        return next?.url && new URL(next.url, location.href).origin === location.origin ? next : null;
    } catch (error) {
        return null;
    }
};

// `next` = {label, url, count?}: the screen stays until Continue (or the next button) is pressed.
export function celebrate(kind, message = '', next = null) {
    const what = KINDS[kind];

    if (!what) {
        return;
    }

    document.querySelector('[data-celebrate-screen]')?.cleanup?.();

    const onward = safe(next);
    const screen = make('div', 'celebrate' + (what.big ? ' celebrate-big' : '') + (onward ? ' celebrate-stay' : ''));

    screen.dataset.celebrateScreen = '';
    screen.setAttribute('role', onward ? 'dialog' : 'status');
    screen.setAttribute('aria-label', what.title);

    if (onward) {
        screen.setAttribute('aria-modal', 'true');
    }

    const badge = make('div', 'celebrate-badge');

    // Fixed markup: the only text that varies is set with textContent below.
    badge.innerHTML = '<svg viewBox="0 0 52 52" fill="none" stroke="currentColor" stroke-width="5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path class="celebrate-check" d="M14 27l8 8 16-17"/></svg>';

    if (what.big) {
        for (let index = 0; index < SPECKS; index += 1) {
            const speck = make('span', 'celebrate-speck');
            const angle = (index / SPECKS) * Math.PI * 2 + Math.random() * 0.4;
            const reach = 90 + Math.random() * 70;

            speck.style.setProperty('--dx', Math.round(Math.cos(angle) * reach) + 'px');
            speck.style.setProperty('--dy', Math.round(Math.sin(angle) * reach) + 'px');
            speck.style.setProperty('--turn', Math.round(Math.random() * 360) + 'deg');
            badge.append(speck);
        }
    }

    const title = make('p', 'celebrate-title');

    title.textContent = what.title;

    screen.append(badge, title);

    const line = what.useMessage ? message : what.sub;

    if (line) {
        const sub = make('p', 'celebrate-sub');

        sub.textContent = line;
        screen.append(sub);
    }

    let timer = null;
    const onKey = (event) => {
        if (event.key === 'Escape') {
            screen.cleanup();
        }
    };

    // One way out for everything that closes it: the timer, Continue, the next button, Escape, another celebration.
    screen.cleanup = () => {
        clearTimeout(timer);
        document.removeEventListener('keydown', onKey);
        screen.remove();
    };

    if (onward) {
        const actions = make('div', 'celebrate-actions');
        const go = make('a', 'celebrate-go');
        const stay = make('button', 'celebrate-continue');

        go.href = onward.url;
        // Followed without a reload, like a toast's button (ui/soft-nav.js): the screen is outside the page area.
        go.dataset.softNav = '';
        go.textContent = onward.label;

        if (onward.count) {
            const count = make('span', 'celebrate-count');

            count.textContent = onward.count;
            go.append(count);
        }

        stay.type = 'button';
        stay.textContent = 'Continue';

        go.addEventListener('click', () => screen.cleanup());
        stay.addEventListener('click', () => screen.cleanup());
        actions.append(go, stay);
        screen.append(actions);
        document.addEventListener('keydown', onKey);
        document.body.append(screen);
        go.focus({ preventScroll: true });

        return;
    }

    document.body.append(screen);
    timer = setTimeout(() => screen.cleanup(), what.big ? BIG_MS : SMALL_MS);
}

// What a flash element says about where to go on (set by components/ui/notification).
export const nextOf = (dataset) => (dataset.nextUrl ? { label: dataset.nextLabel, url: dataset.nextUrl, count: Number(dataset.nextCount) || 0 } : null);

// A page that came back with a full load (the first page, a download redirect, an old browser).
const flash = document.querySelector('[data-flash][data-celebrate]');

if (flash) {
    celebrate(flash.dataset.celebrate, flash.dataset.message, nextOf(flash.dataset));
}
