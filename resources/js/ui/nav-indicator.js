/**
 * The shape of the phone's bottom bar: a rounded bar with a NOTCH scooped out of it where the current
 * page is, and a solid circle floating in the notch with that page's icon. Changing page slides the notch
 * and the circle along. The desktop sidebar has none of this (ui/sidebar.js).
 *
 * The bar is drawn as one SVG path (`[data-nav-shape]` in layouts/navigation) because the notch is a real
 * hole that moves: the page shows through it. Until this runs (and without JavaScript) the <aside> has a
 * plain background and the current link draws its own highlight; `has-notch` / `has-indicator` hand
 * both jobs over (resources/css/app.css).
 */

import { isLite } from './perf';

const desktop = window.matchMedia('(min-width: 1024px)');

// half: half the notch's width. depth: how far it cuts in. orbAt: how far inside the edge the circle's middle is.
const BAR = { half: 44, depth: 34, orbAt: 4, corner: 24 };
const DURATION = 480;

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

    cancelAnimationFrame(frame);

    // On a computer the current page is simply filled in: no notch.
    if (desktop.matches) {
        aside.classList.remove('has-notch');
        nav.classList.remove('has-indicator');
        shown = null;

        return;
    }

    const length = aside.offsetWidth;
    const thickness = aside.offsetHeight;
    const active = nav.querySelector('a.sidebar-link[aria-current="page"]');
    const more = nav.querySelector('[data-nav-more]');
    // On a small phone the page may be behind "More": the notch goes to that button.
    const behindMore = !!active && !active.offsetWidth && !!more?.offsetWidth;
    let target;

    more?.toggleAttribute('data-has-page', behindMore);

    if (active) {
        const place = behindMore ? more : active;

        target = { centre: nav.offsetLeft + place.offsetLeft + place.offsetWidth / 2, depth: 1 };

        const icon = active.querySelector('svg');

        // Only for another page: the icon pops in when it is put there.
        if (icon && pictured !== active) {
            pictured = active;
            orb.querySelector('[data-nav-orb-icon]').replaceChildren(icon.cloneNode(true));
        }
    } else {
        // A page that is not in the menu (Profile, Notifications): the notch closes where it is.
        target = { centre: shown?.centre ?? length / 2, depth: 0 };
    }

    pictured = active ? pictured : null;

    const point = (u, v) => u + ' ' + v;

    const render = (state) => {
        shown = state;
        path.setAttribute('d', outline(length, thickness, state.centre, BAR.half, BAR.depth * state.depth, point, BAR.corner));
        orb.style.transform = 'translate(' + state.centre + 'px, ' + BAR.orbAt + 'px) translate(-50%, -50%) scale(' + state.depth + ')';
    };

    aside.classList.add('has-notch');
    nav.classList.add('has-indicator');

    const from = shown;

    // The notch is an SVG path redrawn on every frame, at the very moment the page changes: the lite tier
    // puts it in place at once.
    if (!animate || !from || isLite() || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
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
    // Drawn at once on load, and redrawn when the bar changes size (the other layout, a rotated phone).
    let size = '';

    new ResizeObserver(() => {
        const next = aside.offsetWidth + 'x' + aside.offsetHeight;

        if (next !== size) {
            size = next;
            moveNavIndicator({ animate: false });
        }
    }).observe(aside);

    desktop.addEventListener('change', () => moveNavIndicator({ animate: false }));
    // Phone <-> tablet: the bar can keep its size while the pages in it change.
    window.matchMedia('(max-width: 639.98px)').addEventListener('change', () => moveNavIndicator({ animate: false }));
}
