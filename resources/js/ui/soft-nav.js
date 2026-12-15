/**
 * Soft navigation: moving between pages and pressing a page's buttons do not reload the browser.
 * The shell stays alive (sidebar, notification bell, theme switch, the account menu, the
 * notification poll, Alpine's state) and only the page area, `#page-root` in
 * layouts/app.blade.php, is swapped for the one the server renders.
 *
 * Why not Turbo / htmx: every page here has its own script module that wires its DOM and
 * adds document level listeners. Those have to be started and torn down on every visit, which
 * is the part a generic library cannot do for us; the rest is small enough to own.
 *
 * How it works
 *   click on a link inside [data-soft-nav]  -> fetch(url) as HTML
 *   -> swap #page-root, the title, the sidebar's active link
 *   -> unmount the old page (aborts its listeners), mount the new one's modules
 *
 * `#page-root` is itself marked data-soft-nav, so every link and form of a page works this way.
 * A form is posted with fetch; the server redirects as it always did, and the page it lands on is
 * swapped in, with its flash message shown as a toast. The same page again (a button that comes
 * back) is swapped quietly: no fade, the scroll stays. A refused <x-work.dialog> stays open with
 * what was typed and shows why. A form a script handles itself (preventDefault) is left alone;
 * `data-soft-nav="off"` opts a link or form out (downloads).
 *
 * Page modules (resources/js/pages/*.js) export a default `start()`. A view lists the ones it
 * needs with <x-page-module name="companies" /> (a hidden marker); this file imports them and
 * calls `start()` once per visit. Everything `start()` registers on `document` / `window` while
 * it runs is removed when the page is left (see `scoped`), so a page can not leak listeners
 * into the next one. Anything else that outlives a visit (a timer) must stop by itself when its
 * root is no longer in the document (menu.js does).
 *
 * Safety net: whatever is not a clean HTML page of the same layout (an error page, a login
 * redirect, a download, a new deploy, a view with an inline <script>, a failed request) falls
 * back to a normal full page load of that URL, so a soft visit can never leave a blank page.
 */

import { moveNavIndicator } from './nav-indicator';
import { slideChips, slideHighlight, slideTabs } from './nav-slide';
import { showToast } from './toast';
import { confirmDiscard, forgetChanges, hasUnsavedChanges } from './unsaved-guard';

// One lazy chunk per page module; the key is './../pages/<name>.js'.
const modules = import.meta.glob('../pages/*.js');

const ROOT_ID = 'page-root';

let controller = null; // aborts the listeners of the page on screen
let request = null; // the fetch in flight
let currentPath = location.pathname + location.search;

const moduleName = (element) => element.getAttribute('data-page-module');

const namesIn = (doc) => [...doc.querySelectorAll('[data-page-module]')].map(moduleName).filter(Boolean);

/**
 * Run `run` with document / window listeners tied to `signal`: they are removed when it aborts.
 * Only the synchronous part of `run` is covered, which is where the page modules wire themselves.
 */
const scoped = (signal, run) => {
    const targets = [document, window];

    for (const target of targets) {
        const original = target.addEventListener;

        target.addEventListener = function (type, listener, options) {
            const given = typeof options === 'object' && options !== null ? options : { capture: Boolean(options) };

            return original.call(this, type, listener, { ...given, signal });
        };
    }

    try {
        run();
    } finally {
        // Back to the prototype's own method.
        for (const target of targets) {
            delete target.addEventListener;
        }
    }
};

const unmount = () => {
    controller?.abort();
    controller = null;
};

const mount = async (names) => {
    const mine = new AbortController();

    controller = mine;

    for (const name of names) {
        const load = modules['../pages/' + name + '.js'];

        if (!load) {
            console.warn('Unknown page module: ' + name);

            continue;
        }

        try {
            const loaded = await load();

            // The person already moved on while the chunk downloaded.
            if (mine.signal.aborted) {
                return;
            }

            if (typeof loaded.default === 'function') {
                scoped(mine.signal, () => loaded.default({ signal: mine.signal }));
            }
        } catch (error) {
            console.error('Page module "' + name + '" failed.', error);
        }
    }
};

/* ---- the top progress bar ---------------------------------------------------- */

let bar = null;
let barTimer = null;
let creepTimer = null;

const progress = {
    start() {
        clearTimeout(barTimer);

        // A quick page never shows it: the bar only appears when the wait is noticeable.
        barTimer = setTimeout(() => {
            if (!bar) {
                bar = document.createElement('div');
                bar.setAttribute('aria-hidden', 'true');
                bar.className = 'pointer-events-none fixed left-0 top-0 z-[70] h-0.5 w-full origin-left bg-accent transition-[transform,opacity] duration-300 ease-out motion-reduce:transition-none';
                document.body.appendChild(bar);
            }

            let value = 0.15;

            bar.style.opacity = '1';
            bar.style.transform = 'scaleX(' + value + ')';

            clearInterval(creepTimer);
            creepTimer = setInterval(() => {
                value += (0.9 - value) * 0.15;
                bar.style.transform = 'scaleX(' + value + ')';
            }, 250);
        }, 150);
    },

    done() {
        clearTimeout(barTimer);
        clearInterval(creepTimer);

        if (!bar) {
            return;
        }

        const finished = bar;

        finished.style.transform = 'scaleX(1)';
        finished.style.opacity = '0';
        bar = null;
        setTimeout(() => finished.remove(), 350);
    },
};

/* ---- sidebar: the active link ------------------------------------------------------ */

// Which way the last menu choice went: 1 = further down the menu (right, on the phone's bar), -1 = back.
let menuStep = 0;

const currentIn = (links) => links.findIndex((link) => link.getAttribute('aria-current') === 'page');
const stepBetween = (was, now) => (was < 0 || now < 0 ? 0 : Math.sign(now - was));

const syncNav = (doc) => {
    const current = document.querySelector('#app-sidebar nav');
    const next = doc.querySelector('#app-sidebar nav');

    if (!current || !next) {
        return false;
    }

    // The sidebar and, for a customer, the phone's bottom bar.
    const links = '#app-sidebar nav a[href], #bottom-nav a[href]';
    const from = [...document.querySelectorAll(links)];
    const to = [...doc.querySelectorAll(links)];

    // Another set of links (the person's permissions changed): do not guess, load the page.
    if (from.length !== to.length || from.some((link, index) => link.getAttribute('href') !== to[index].getAttribute('href'))) {
        return false;
    }

    const menu = [...current.querySelectorAll('a[href]')];
    const was = currentIn(menu);

    slideHighlight(() => from.forEach((link, index) => {
        // The pill's colours are classes.
        link.className = to[index].className;

        if (to[index].hasAttribute('aria-current')) {
            link.setAttribute('aria-current', 'page');
        } else {
            link.removeAttribute('aria-current');
        }
    }));

    menuStep = stepBetween(was, currentIn(menu));
    moveNavIndicator();

    return true;
};

/* ---- the page change ----------------------------------------------------------- */

const LEAVE_MS = 140;
// The time and curve of the menu highlight (nav-slide.js): the page and the pill move as one.
const ENTER_MS = 340;
const ENTER_EASING = 'cubic-bezier(0.22, 1, 0.36, 1)';
// How far the page travels, in pixels: enough to be seen, not a slide show.
const LEAVE_PX = 18;
const ENTER_PX = 40;
const WAIT_FOR_ROWS_MS = 900;

const reducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

/** Download the new page's scripts while the old page is still on screen. */
const preload = (names) => Promise.all(names.map((name) => modules['../pages/' + name + '.js']?.().catch(() => {})));

const depth = (path) => new URL(path, location.origin).pathname.split('/').filter(Boolean).length;

/**
 * Which way the content travels, so that it follows the highlight: up and down with the desktop sidebar,
 * sideways with the phone's bottom bar and a row of tabs. Within one menu entry, a deeper address (a
 * record opened from its list) goes forward and the way back goes back.
 */
const direction = (outgoing, incoming, tabbed, destination) => {
    if (tabbed) {
        const links = (root) => [...root.querySelectorAll('[data-tabs] a[href]')];
        const old = links(outgoing);
        const stacked = old.length > 1 && old[0].offsetTop !== old[1].offsetTop;

        return { axis: stacked ? 'Y' : 'X', step: stepBetween(currentIn(old), currentIn(links(incoming))) || 1 };
    }

    return {
        axis: window.matchMedia('(min-width: 1024px)').matches ? 'Y' : 'X',
        step: menuStep || (depth(destination) < depth(currentPath) ? -1 : 1),
    };
};

// What travels. Never the whole page area or its header: a transform there would drag the floating
// "Add" button along for as long as it runs.
const movers = (element) => (element.id === ROOT_ID
    ? [element.querySelector('header h2'), element.querySelector('main')].filter(Boolean)
    : [element]);

const shifted = ({ axis }, pixels) => 'translate' + axis + '(' + pixels + 'px)';

/**
 * Fade the page on screen out, a little way towards where it is going, before it is swapped. Returns the
 * function that undoes this. A timer, not the animation's `finished` promise: that one does not settle in
 * a background tab.
 */
const leave = async (element, way) => {
    if (reducedMotion()) {
        return () => {};
    }

    const options = { duration: LEAVE_MS, easing: 'ease-in', fill: 'forwards' };
    const running = [
        element.animate([{ opacity: 0 }], options),
        ...movers(element).map((part) => part.animate([{ transform: shifted(way, -way.step * LEAVE_PX) }], options)),
    ];

    await sleep(LEAVE_MS);

    return () => running.forEach((animation) => animation.cancel());
};

// A table fed by AJAX that is not built yet, or still says "Loading...".
const unfinished = (root) => [...root.querySelectorAll('table[data-endpoint]')].some((table) => !table.closest('.dt-container')
    || !table.querySelector('tbody tr')
    || table.querySelector('td.dt-empty')?.textContent.trim().startsWith('Loading'));

/**
 * Wait until the new page's tables have their rows, so it is shown once, finished, instead of as a bare
 * table that jumps into shape. A slow server is not waited for: the table then shows its own "Loading...".
 */
const settled = async (root, signal) => {
    const until = Date.now() + WAIT_FOR_ROWS_MS;

    while (!signal.aborted && Date.now() < until && unfinished(root)) {
        await sleep(30);
    }
};

const reveal = (element, way) => {
    element.style.opacity = '';

    if (reducedMotion()) {
        return;
    }

    const options = { duration: ENTER_MS, easing: ENTER_EASING };

    // Content that starts lower or further right must not flash a scrollbar.
    const frame = document.getElementById(ROOT_ID).parentElement;

    frame.style.overflow = 'clip';
    setTimeout(() => (frame.style.overflow = ''), ENTER_MS);

    element.animate([{ opacity: 0 }, { opacity: 1 }], options);

    for (const part of movers(element)) {
        part.animate([{ transform: shifted(way, way.step * ENTER_PX) }, { transform: 'none' }], options);
    }
};

/**
 * The same page again, so nothing leaves first: what changed just arrives. After a filter that is the
 * list under the filter card; otherwise the content fades up from part way, without moving.
 */
const refresh = (root, { filtered, typing }) => {
    if (reducedMotion()) {
        return;
    }

    const options = { duration: ENTER_MS, easing: ENTER_EASING };
    const list = [];

    // Not while someone types in the search box: a list that jumps at every pause is tiring.
    if (filtered && !typing) {
        const card = root.querySelector('[data-in-place], [data-chip-row]');

        for (let part = card?.nextElementSibling; part; part = part.nextElementSibling) {
            list.push(part);
        }
    }

    for (const part of list) {
        part.animate([{ opacity: 0, transform: 'translateY(16px)' }, { opacity: 1, transform: 'none' }], options);
    }

    if (!list.length) {
        root.querySelector('main')?.animate([{ opacity: 0.4 }, { opacity: 1 }], options);
    }
};

/* ---- visiting a page --------------------------------------------------------------- */

const fullLoad = (url) => {
    progress.done();
    window.location.assign(url);
};

const remember = () => {
    try {
        history.replaceState({ ...(history.state ?? {}), scrollY: window.scrollY }, '');
    } catch (error) {
        // Without it, going back simply starts at the top.
    }
};

const meta = (doc, name) => doc.querySelector('meta[name="' + name + '"]')?.content ?? '';

const parse = (text) => new DOMParser().parseFromString(text, 'text/html');

/**
 * A page of this layout that can be swapped in. Not: an error page, the login page after a
 * redirect, another build of the assets, a script that an innerHTML swap would not run.
 */
const swappable = (response, doc) => {
    const incoming = doc.getElementById(ROOT_ID);

    return response.ok
        && Boolean(incoming)
        && Boolean(document.getElementById(ROOT_ID))
        && meta(doc, 'asset-hash') === meta(document, 'asset-hash')
        && new URL(response.url, location.href).origin === location.origin
        && !incoming.querySelector('script');
};

// The search box of a filter bar (`data-in-place`, see ui/work.js).
const SEARCH_BOX = '[data-in-place] input[type="search"]';

// Pages that share a panel of tabs name it (`data-tabs`): between them the title and the panel stay as they
// are, and only the tab's own part (`data-tab-body`) fades.
const tabsOf = (root) => root.querySelector('[data-tabs]')?.getAttribute('data-tabs') ?? null;

/**
 * Put the page the server sent on screen, as `destination`. `quiet` = the same page again (after a
 * button, a filter chip or a search): no fade, no entrance animations, and the scroll stays where it is.
 */
const show = async (doc, destination, { push, mine, scrollY = 0, quiet = false, filtered = false }) => {
    const incoming = doc.getElementById(ROOT_ID);
    const outgoing = document.getElementById(ROOT_ID);
    const names = namesIn(doc);

    await preload(names);

    const tabbed = !quiet && tabsOf(outgoing) !== null && tabsOf(outgoing) === tabsOf(incoming);
    const changing = () => (tabbed ? outgoing.querySelector('[data-tab-body]') : outgoing);

    // Worked out now: the old page's tabs and address are gone after the swap.
    const way = quiet ? null : direction(outgoing, incoming, tabbed, destination);

    const appear = quiet ? () => {} : await leave(changing(), way);

    // A newer click came in during the fade: it takes over.
    if (mine.signal.aborted) {
        appear();

        return;
    }

    const place = window.scrollY;

    if (push) {
        remember();
        history.pushState({ scrollY: 0 }, '', destination);
    } else {
        history.replaceState(history.state, '', destination);
    }

    unmount();

    document.title = doc.title;

    // The token can change with the session (a new password); scripts read it from here.
    const token = document.querySelector('meta[name="csrf-token"]');

    if (token && meta(doc, 'csrf-token')) {
        token.content = meta(doc, 'csrf-token');
    }

    // A modal of the page being left may still hold the page still.
    document.body.classList.remove('overflow-hidden', 'overflow-y-hidden');

    // `data-swapped` switches off the CSS entrance of a full page load, which would otherwise run unseen.
    outgoing.dataset.swapped = '';
    outgoing.toggleAttribute('data-quiet', quiet || tabbed);

    // Someone may still be typing in the search box: its text and cursor go to the new one (below).
    const typing = quiet && document.activeElement?.matches(SEARCH_BOX) ? document.activeElement : null;

    const slideTab = tabbed ? slideTabs(outgoing) : null;
    const slideChip = quiet && filtered ? slideChips(outgoing) : null;

    outgoing.replaceChildren(...document.adoptNode(incoming).childNodes);

    // A visit cut short may have left the whole area hidden.
    outgoing.style.opacity = '';

    // Hidden while its script builds it (below).
    if (!quiet) {
        changing().style.opacity = '0';
    }

    appear();
    slideTab?.();
    slideChip?.();

    if (quiet) {
        refresh(outgoing, { filtered, typing: Boolean(typing) });
    }

    currentPath = location.pathname + location.search;

    const anchor = location.hash ? document.getElementById(decodeURIComponent(location.hash.slice(1))) : null;

    if (anchor) {
        anchor.scrollIntoView();
    } else {
        window.scrollTo({ top: quiet ? place : scrollY, behavior: 'instant' });
    }

    // Keyboard and screen reader users start at the new page, not on the link they used.
    const main = outgoing.querySelector('main');

    if (main) {
        main.setAttribute('tabindex', '-1');
        main.style.outline = 'none';
        main.focus({ preventScroll: true });
    }

    const box = typing && outgoing.querySelector(SEARCH_BOX);

    if (box) {
        box.value = typing.value;
        // It widens on focus (components/work/filters): the box being typed in must arrive already wide,
        // not grow again at every pause.
        box.parentElement.style.transition = 'none';
        box.focus({ preventScroll: true });
        void box.parentElement.offsetWidth;
        box.parentElement.style.transition = '';
        box.setSelectionRange(typing.selectionStart, typing.selectionEnd);
    }

    // One tick, so Alpine has initialised the new markup (x-data drawers, modals) before the
    // page module looks for it, as it has on a full page load.
    await sleep(0);

    await mount(names);
    await settled(outgoing, mine.signal);

    // A newer visit owns the page area (and the progress bar) now.
    if (mine.signal.aborted) {
        return;
    }

    if (!quiet) {
        reveal(changing(), way);
    }

    progress.done();

    document.dispatchEvent(new CustomEvent('soft-nav:load', { detail: { url: destination } }));
};

// `inPlace`: a filter of the list on screen, so the same page is updated where it is.
const visit = async (target, { push = true, scrollY = 0, inPlace = false } = {}) => {
    request?.abort();

    const mine = new AbortController();

    request = mine;
    progress.start();

    let response;
    let text;

    try {
        response = await fetch(target, {
            headers: { Accept: 'text/html' },
            credentials: 'same-origin',
            signal: mine.signal,
        });

        if (!(response.headers.get('content-type') || '').includes('text/html')) {
            return fullLoad(target);
        }

        text = await response.text();
    } catch (error) {
        // A newer click replaced this one; anything else (offline) is shown by the browser.
        if (error?.name === 'AbortError') {
            return undefined;
        }

        return fullLoad(target);
    }

    if (mine.signal.aborted) {
        return undefined;
    }

    const doc = parse(text);

    if (!swappable(response, doc) || !syncNav(doc)) {
        return fullLoad(response.url || target);
    }

    const finalUrl = new URL(response.url, location.href);
    const destination = finalUrl.pathname + finalUrl.search + (finalUrl.hash || new URL(target, location.href).hash);

    return show(doc, destination, { push, scrollY, mine, filtered: inPlace, quiet: inPlace && finalUrl.pathname === location.pathname });
};

// Filter chips and filter bars: what they change is the list on screen.
const filtersInPlace = (element) => Boolean(element.closest('[data-chip-row], [data-in-place]'));

/* ---- sending a form -------------------------------------------------------------- */

const FAILED = {
    403: 'You are not allowed to do that.',
    413: 'That file is too big.',
    429: 'Too many tries. Wait a moment, then try again.',
};

// The flash message of the page that came back (components/ui/notification).
const flash = (doc) => {
    const note = doc.querySelector('[data-flash]');

    if (note) {
        const { message, flash: type, linkLabel, linkUrl } = note.dataset;

        showToast(message, ['success', 'error'].includes(type) ? type : 'warning', linkUrl ? { label: linkLabel, url: linkUrl } : null);
    }
};

// The button stops spinning and the form can be sent again (ui/work.js set both).
const release = (form, button) => {
    form.removeAttribute('data-sending');
    button?.removeAttribute('aria-busy');
};

const send = async (form, button) => {
    const body = new FormData(form);

    if (button?.name) {
        body.append(button.name, button.value);
    }

    request?.abort();

    const mine = new AbortController();

    request = mine;
    progress.start();

    const giveUp = (message) => {
        release(form, button);
        progress.done();
        showToast(message, 'error');
    };

    let response;
    let text;

    try {
        // No abort signal: a click elsewhere must not cut off something being saved.
        response = await fetch(button?.getAttribute('formaction') ?? form.getAttribute('action') ?? location.href, {
            method: 'POST',
            body,
            headers: { Accept: 'text/html' },
            credentials: 'same-origin',
        });
        text = await response.text();
    } catch (error) {
        return giveUp('It could not be sent. Check your connection and try again.');
    }

    // The page is too old (its token expired): load it again.
    if (response.status === 419) {
        return window.location.reload();
    }

    if (!response.ok) {
        return giveUp(FAILED[response.status] ?? 'Something went wrong. Reload the page and try again.');
    }

    const doc = parse(text);

    // Signed out, or somewhere that is not a page of the app.
    if (!swappable(response, doc)) {
        return fullLoad(response.url);
    }

    // The person moved on while it was being saved: only say how it went.
    if (mine.signal.aborted) {
        return flash(doc);
    }

    const refusal = doc.querySelector('#page-root [data-form-errors]');
    const dialog = form.closest('[data-work-dialog]');

    // A refused dialog stays open with what was typed, and says why.
    if (refusal && dialog) {
        release(form, button);
        progress.done();
        dialog.querySelector('[data-ajax-errors]')?.remove();

        const copy = document.importNode(refusal, true);

        copy.setAttribute('data-ajax-errors', '');
        dialog.querySelector('[data-dialog-body]').prepend(copy);

        return undefined;
    }

    if (!syncNav(doc)) {
        return fullLoad(response.url);
    }

    const finalUrl = new URL(response.url, location.href);
    const destination = response.redirected ? finalUrl.pathname + finalUrl.search : currentPath;

    forgetChanges();
    flash(doc);

    return show(doc, destination, {
        push: destination !== currentPath,
        // A refusal is written at the top, so that page is shown from the top.
        quiet: !refusal && new URL(destination, location.href).pathname === location.pathname,
        mine,
    });
};

/* ---- wiring (once, for the life of the tab) ------------------------------------------- */

const eligible = (event) => {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
        return null;
    }

    const link = event.target.closest?.('a[href]');

    if (!link || !link.closest('[data-soft-nav]') || link.hasAttribute('download') || link.dataset.softNav === 'off') {
        return null;
    }

    if (link.target && link.target !== '_self') {
        return null;
    }

    // "#" and a picture that opens in the viewer are not pages.
    if (link.getAttribute('href').startsWith('#') || link.hasAttribute('data-zoom')) {
        return null;
    }

    const url = new URL(link.href, location.href);

    if (url.origin !== location.origin || !['http:', 'https:'].includes(url.protocol)) {
        return null;
    }

    // A jump inside the page is the browser's business.
    if (url.pathname === location.pathname && url.search === location.search && url.hash) {
        return null;
    }

    return { url, inPlace: filtersInPlace(link) };
};

if (document.getElementById(ROOT_ID)) {
    try {
        // We save and restore the scroll ourselves: the browser would do it before the page is there.
        history.scrollRestoration = 'manual';

        if (history.state?.scrollY) {
            window.scrollTo(0, history.state.scrollY);
        }
    } catch (error) {
        // Fine: the browser keeps its own behaviour.
    }

    window.addEventListener('pagehide', remember);

    document.addEventListener('click', (event) => {
        const link = eligible(event);

        if (!link) {
            return;
        }

        const { url, inPlace } = link;

        event.preventDefault();

        // The link of the page you are on is a refresh, not a new history entry.
        visit(url.href, { push: url.pathname + url.search !== location.pathname + location.search, inPlace });
    });

    // Every form of a page is sent in the background. On `window`, which hears a submit last: a form a
    // script handles itself is already prevented by then.
    window.addEventListener('submit', (event) => {
        const form = event.target;

        if (event.defaultPrevented || !(form instanceof HTMLFormElement) || !form.closest('#' + ROOT_ID)
            || form.target || form.dataset.softNav === 'off') {
            return;
        }

        if (form.method === 'post') {
            event.preventDefault();
            send(form, event.submitter);

            return;
        }

        // A search or filter form: the same as following a link.
        if (form.method === 'get') {
            const url = new URL(form.getAttribute('action') ?? location.href, location.href);

            // Empty fields stay out of the address.
            url.search = new URLSearchParams([...new FormData(form)].filter(([, value]) => value !== '')).toString();

            event.preventDefault();
            // `data-replace`: sent while typing (ui/work.js), which must not fill the history.
            visit(url.href, {
                push: !form.hasAttribute('data-replace') && url.pathname + url.search !== location.pathname + location.search,
                inPlace: filtersInPlace(form),
            });
        }
    });

    window.addEventListener('popstate', (event) => {
        // Only the hash changed (a #link inside the page): nothing to fetch.
        if (location.pathname + location.search === currentPath) {
            return;
        }

        if (!hasUnsavedChanges()) {
            visit(location.href, { push: false, scrollY: event.state?.scrollY ?? 0 });

            return;
        }

        // Back / Forward already moved: put the address back, and move again only if they agree.
        const wanted = location.href;

        history.pushState(null, '', currentPath);
        confirmDiscard().then((yes) => {
            if (yes) {
                history.replaceState(null, '', wanted);
                visit(wanted, { push: false });
            }
        });
    });

    const first = () => mount(namesIn(document));

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', first);
    } else {
        first();
    }
}
