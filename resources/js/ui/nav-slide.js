/**
 * The highlight slides from the old page's link to the new one's: in the desktop sidebar, and between
 * the status tabs of a list (`data-chip-row`).
 *
 * At rest each link draws its own highlight (resources/css/app.css). Only for the length of a page change
 * is a separate pill drawn, so nothing has to follow the menu when it folds, scrolls or collapses.
 * The phone's bar has its own movement (ui/nav-indicator.js).
 */

const DURATION = 340;
const EASING = 'cubic-bezier(0.22, 1, 0.36, 1)';

const flights = {}; // sidebar / chips => { pill, link, timer }

const activeLink = () => document.querySelector('#app-sidebar nav a.sidebar-link[aria-current="page"]');

/** A link in a folded group is not a place the pill can leave from or land on. */
const inSight = (link) => !!link && link.offsetWidth > 0 && !link.closest('.nav-group[data-closed]');

/** Change a link's look at once, without its own colour fade. */
const snap = (link, change) => {
    link.style.transition = 'none';
    change();
    void link.offsetWidth; // the new look is applied before the fade comes back
    link.style.transition = '';
};

const reducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const land = (name) => {
    if (!flights[name]) {
        return;
    }

    const { pill, link, timer } = flights[name];

    delete flights[name];
    clearTimeout(timer);
    pill.remove();
    snap(link, () => link.removeAttribute('data-arriving'));
};

/** Draws the pill in `nav` and moves it from `from` (a place on screen) to `link`. */
const fly = (name, nav, link, from) => {
    const pill = document.createElement('span');

    pill.className = 'nav-slide';
    pill.setAttribute('aria-hidden', 'true');
    pill.style.borderRadius = window.getComputedStyle(link).borderRadius;
    // Last, not first: a `space-y-*` panel would push its first item down for the length of the slide.
    nav.append(pill);

    // Measured from the pill's own corner: what holds it differs (collapsed, the nav is not positioned).
    const origin = pill.getBoundingClientRect();
    const frame = (rect) => ({
        transform: 'translate(' + (rect.left - origin.left) + 'px, ' + (rect.top - origin.top) + 'px)',
        width: rect.width + 'px',
        height: rect.height + 'px',
    });
    const to = link.getBoundingClientRect();

    pill.animate([frame(from), frame(to)], { duration: DURATION, easing: EASING, fill: 'both' });

    // A timer, not the animation's `finished` promise: that one does not settle in a background tab.
    flights[name] = { pill, link, timer: setTimeout(() => land(name), DURATION) };

    return pill;
};

/** `change` moves `aria-current` (and the classes) to the new page's link; the pill follows it. */
export const slideHighlight = (change) => {
    const before = activeLink();
    // Where the highlight is now: in mid air, if the last slide has not landed.
    const flight = flights.sidebar;
    const from = flight ? flight.pill.getBoundingClientRect() : inSight(before) ? before.getBoundingClientRect() : null;

    change();

    const link = activeLink();

    // The same page again (a button that came back): leave a running slide alone.
    if (link && link === before) {
        return;
    }

    land('sidebar');

    if (!from || !inSight(link)
        || !window.matchMedia('(min-width: 1024px)').matches
        || reducedMotion()) {
        return;
    }

    snap(before ?? link, () => link.setAttribute('data-arriving', ''));
    fly('sidebar', link.closest('nav'), link, from);
};

/**
 * The status tabs of a list: the same slide, carrying the pale shape of the chosen chip. Call this BEFORE
 * the swap, and what it returns after it.
 */
export const slideChips = (root) => {
    const row = () => root.querySelector('[data-chip-row]');
    const current = () => row()?.querySelector('a[aria-current]');
    const old = row()?.querySelector('.nav-slide') ?? current();

    if (!old || reducedMotion()) {
        return () => {};
    }

    const base = row().getBoundingClientRect();
    const rect = old.getBoundingClientRect();
    const [x, y] = [rect.left - base.left, rect.top - base.top];
    // On a phone the row scrolls sideways: the new one stays where this one was.
    const scrolled = row().scrollLeft;

    return () => {
        land('chips');

        const nav = row();

        if (!nav) {
            return;
        }

        nav.scrollLeft = scrolled;

        const link = current();

        if (!link) {
            return;
        }

        const corner = nav.getBoundingClientRect();
        const to = link.getBoundingClientRect();
        const from = { left: corner.left + x, top: corner.top + y, width: rect.width, height: rect.height };

        // The same chip (a search, a filter): nothing moves.
        if (Math.abs(from.left - to.left) < 1 && Math.abs(from.top - to.top) < 1) {
            return;
        }

        const look = window.getComputedStyle(link);
        const paint = { backgroundColor: look.backgroundColor, border: look.borderTopWidth + ' solid ' + look.borderTopColor };

        snap(link, () => link.setAttribute('data-arriving', ''));
        Object.assign(fly('chips', nav, link, from).style, paint);
    };
};
