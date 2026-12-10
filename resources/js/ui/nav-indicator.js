/**
 * The shape of the sidebar and of the phone's bottom bar: a rounded bar with a NOTCH scooped out of it
 * where the current page is, and a solid circle floating in the notch with that page's icon. Changing
 * page slides the notch and the circle along.
 *
 * The bar is drawn as one SVG path (`[data-nav-shape]` in layouts/navigation) because the notch is a real
 * hole that moves: the page shows through it. Until this runs (and without JavaScript) the <aside> has a
 * plain background and the current link draws its own highlight; `has-notch` / `has-indicator` hand
 * both jobs over (resources/css/app.css).
 *
 * From lg the circle is also a button: it collapses the sidebar to icons and expands it again, and the
 * browser remembers which (layouts/app.blade.php reads it before the first paint).
 */

// From lg the bar stands upright (the notch is in its right side), below that it lies at the bottom
// of the screen (the notch is in its top).
const desktop = window.matchMedia('(min-width: 1024px)');

// half: half the notch's width. depth: how far it cuts in. orbAt: how far inside the edge the circle's middle is.
// corner: the sidebar stands against the window's edge, so it is square; the phone's bar floats, so it is round.
const DOCK = { half: 40, depth: 32, orbAt: 2, corner: 0 };
const BAR = { half: 44, depth: 34, orbAt: 4, corner: 24 };
const DURATION = 480;
const COLLAPSED = 'truckrbill-sidebar-collapsed';
const STORED = 'truckrbill.sidebar.collapsed';

let shown = null; // where the notch is now: { centre, depth: 0..1 }
let frame = 0;
let pictured = null; // the link whose icon the circle holds

/**
 * The bar's outline, written for a bar lying flat: u runs along the edge that has the notch, v goes into
 * the bar. `point` turns that into screen coordinates. A corner shrinks when the notch comes close to it.
 */
const outline = (length, thickness, centre, half, depth, point, radius) => {
    const corner = Math.min(radius, thickness / 2);
    const first = Math.max(0, Math.min(corner, centre - half));
    const last = Math.max(0, Math.min(corner, length - centre - half));
    const k = 0.45; // how far a corner's control points are from the corner itself

    return [
        'M', point(first, 0),
        'L', point(centre - half, 0),
        'C', point(centre - half * 0.59, 0), point(centre - half * 0.64, depth), point(centre, depth),
        'C', point(centre + half * 0.64, depth), point(centre + half * 0.59, 0), point(centre + half, 0),
        'L', point(length - last, 0),
        'C', point(length - last * k, 0), point(length, last * k), point(length, last),
        'L', point(length, thickness - corner),
        'C', point(length, thickness - corner * k), point(length - corner * k, thickness), point(length - corner, thickness),
        'L', point(corner, thickness),
        'C', point(corner * k, thickness), point(0, thickness - corner * k), point(0, thickness - corner),
        'L', point(0, first),
        'C', point(0, first * k), point(first * k, 0), point(first, 0),
        'Z',
    ].join(' ');
};

export const moveNavIndicator = ({ animate = true } = {}) => {
    const aside = document.getElementById('app-sidebar');
    const nav = aside?.querySelector('nav');
    const path = aside?.querySelector('[data-nav-shape] path');
    const orb = aside?.querySelector('[data-nav-indicator]');

    if (!nav || !path || !orb || !aside.offsetWidth) {
        return;
    }

    const upright = desktop.matches;
    const look = upright ? DOCK : BAR;
    const length = upright ? aside.offsetHeight : aside.offsetWidth;
    const thickness = upright ? aside.offsetWidth : aside.offsetHeight;
    const active = nav.querySelector('a[aria-current="page"]');
    let target;

    if (active) {
        target = {
            centre: upright
                ? nav.offsetTop + active.offsetTop + active.offsetHeight / 2
                : nav.offsetLeft + active.offsetLeft + active.offsetWidth / 2,
            depth: 1,
        };

        const icon = active.querySelector('svg');

        // Only for another page: the icon pops in when it is put there, and this also runs on every frame
        // while the sidebar is opening or closing.
        if (icon && pictured !== active) {
            pictured = active;
            orb.querySelector('[data-nav-orb-icon]').replaceChildren(icon.cloneNode(true));
        }
    } else {
        // A page that is not in the menu (Profile, Notifications): on a phone the notch closes where it
        // is. On desktop it moves under the menu, with only the arrow, or there would be nothing to collapse
        // the menu with.
        target = upright
            ? { centre: nav.offsetTop + nav.offsetHeight + look.half, depth: 1 }
            : { centre: shown?.centre ?? length / 2, depth: 0 };
    }

    orb.classList.toggle('is-bare', !active);
    pictured = active ? pictured : null;

    const point = upright
        ? (u, v) => (thickness - v) + ' ' + u
        : (u, v) => u + ' ' + v;

    const render = (state) => {
        shown = state;
        path.setAttribute('d', outline(length, thickness, state.centre, look.half, look.depth * state.depth, point, look.corner));

        const x = upright ? thickness - look.orbAt : state.centre;
        const y = upright ? state.centre : look.orbAt;

        orb.style.transform = 'translate(' + x + 'px, ' + y + 'px) translate(-50%, -50%) scale(' + state.depth + ')';
    };

    cancelAnimationFrame(frame);
    aside.classList.add('has-notch');
    nav.classList.add('has-indicator');

    const from = shown;

    if (!animate || !from || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        render(target);

        return;
    }

    const started = performance.now();

    const step = (now) => {
        const t = Math.max(0, Math.min(1, (now - started) / DURATION));
        const rest = t - 1;
        const spring = 1 + 2.1 * rest ** 3 + 1.1 * rest ** 2; // goes a little past, then settles
        const ease = 1 - (1 - t) ** 3;

        render({
            centre: from.centre + (target.centre - from.centre) * spring,
            depth: from.depth + (target.depth - from.depth) * ease,
        });

        if (t < 1) {
            frame = requestAnimationFrame(step);
        }
    };

    frame = requestAnimationFrame(step);
};

const aside = document.getElementById('app-sidebar');

if (aside) {
    const toggle = aside.querySelector('[data-nav-indicator]');
    const root = document.documentElement;
    let switching = 0;

    // What the button says, and whether it is one at all: on a phone the circle is only decoration.
    const describe = () => {
        const collapsed = root.classList.contains(COLLAPSED);
        const label = collapsed ? toggle.dataset.labelExpand : toggle.dataset.labelCollapse;

        toggle.setAttribute('aria-label', label);
        toggle.setAttribute('aria-expanded', String(!collapsed));
        toggle.title = label;
        toggle.tabIndex = desktop.matches ? 0 : -1;
        toggle.toggleAttribute('aria-hidden', !desktop.matches);
    };

    toggle.addEventListener('click', () => {
        if (!desktop.matches) {
            return;
        }

        root.classList.add('sidebar-switching');
        const collapsed = root.classList.toggle(COLLAPSED);

        try {
            localStorage.setItem(STORED, collapsed ? '1' : '0');
        } catch (error) {
            // Private mode: it still collapses, it is just not remembered.
        }

        describe();
        clearTimeout(switching);
        switching = setTimeout(() => root.classList.remove('sidebar-switching'), 350);
    });

    describe();

    // Drawn at once on load, and redrawn when the bar changes size (the other layout, a rotated phone).
    let size = '';

    new ResizeObserver(() => {
        const next = aside.offsetWidth + 'x' + aside.offsetHeight;

        if (next !== size) {
            size = next;
            moveNavIndicator({ animate: false });
        }
    }).observe(aside);

    desktop.addEventListener('change', () => {
        describe();
        moveNavIndicator({ animate: false });
    });
}
