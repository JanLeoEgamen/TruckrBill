/**
 * The floating stickers (<x-ui.action-stickers>, a corner of every signed-in page): one sticker for each thing the
 * person has to act on, with a count, linking to the page that does it. The list is the dashboard's "Waiting for
 * you" (GET /action-stickers, JSON), so it is always the person's own work and nothing else.
 *
 * Built to be cheap and to be noticed:
 *   - it asks on page load, after every soft navigation (the person may just have approved something), as soon as
 *     the bell announces something new (`notif-arrived`, sent by ui/notifications.js), when the tab comes back, and
 *     otherwise once a minute while the tab is visible. One request at a time;
 *   - the way out is animated too: a sticker whose work is done shrinks back towards the horn, folding the list
 *     does the same, and when nothing is left the whole corner goes. The way in is the landing of each sticker;
 *   - when a sticker is new, or its count went up, the corner opens by itself and that sticker wiggles; the first
 *     answer of a page load never does (what was already there is not news);
 *   - it rests at full strength and only fades while the person is busy
 *     with the page (scrolling, clicking elsewhere, or typing in a field), and is fully there when pointed at, when it is picked up,
 *     for a few seconds after it appears and when new work arrives;
 *   - the horn is the handle: drag it anywhere (a finger too); the place is kept in this browser and
 *     always kept on screen. A click folds the list into the horn with the total, a click again opens it
 *     (remembered too). Arrow keys move it when it has focus (Shift = bigger steps);
 *   - the pictures are line icons drawn here (no emoji, they look different on every device);
 *   - it draws with textContent only, never innerHTML: titles and counts are data.
 *
 * Loaded once on every page (resources/js/app.js) and does nothing unless the layout drew the corner.
 */
import { leaveToLogin } from './session-guard';

const REFRESH_MS = 60000;
const FOLDED_KEY = 'truckrbill.stickers.folded';
const POSITION_KEY = 'truckrbill.stickers.position';
// How far a pointer must travel before a press is a drag and not a click.
const DRAG_PX = 6;
// The horn never goes closer than this to an edge of the screen.
const EDGE_PX = 8;

// Line icons on a 24 x 24 grid, by the name ActionStickers::CATALOGUE gives. Each is a list of path data.
const SVG_NS = 'http://www.w3.org/2000/svg';
const ICONS = {
    clipboard: ['M9 4h6v3H9z', 'M8 5.5H6.5A1.5 1.5 0 0 0 5 7v12.5A1.5 1.5 0 0 0 6.5 21h11a1.5 1.5 0 0 0 1.5-1.5V7a1.5 1.5 0 0 0-1.5-1.5H16', 'M9 14l2 2 4-4'],
    message: ['M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z'],
    repeat: ['M17 2l4 4-4 4', 'M3 11V9a3 3 0 0 1 3-3h15', 'M7 22l-4-4 4-4', 'M21 13v2a3 3 0 0 1-3 3H3'],
    truck: ['M3 6h11v10H3z', 'M14 9h4l3 3v4h-7', 'M5.5 18.5a1.75 1.75 0 1 0 3.5 0a1.75 1.75 0 1 0-3.5 0', 'M15 18.5a1.75 1.75 0 1 0 3.5 0a1.75 1.75 0 1 0-3.5 0'],
    pin: ['M12 21s7-6.2 7-11.5A7 7 0 0 0 5 9.5C5 14.8 12 21 12 21z', 'M9.5 9.5a2.5 2.5 0 1 0 5 0a2.5 2.5 0 1 0-5 0'],
    check: ['M3 12a9 9 0 1 0 18 0a9 9 0 1 0-18 0', 'M8 12.5l2.7 2.7L16 9.8'],
    pen: ['M4 20h4L19 9a2.8 2.8 0 0 0-4-4L4 16v4z', 'M13.5 6.5l4 4'],
    shield: ['M12 3l7 3v5.5c0 4.4-3 8-7 9.5-4-1.5-7-5.1-7-9.5V6z', 'M9 12l2.2 2.2L15.5 10'],
    search: ['M4 11a7 7 0 1 0 14 0a7 7 0 1 0-14 0', 'M20 20l-4-4'],
    receipt: ['M6 3h12v18l-3-2-3 2-3-2-3 2z', 'M9 8h6', 'M9 12h6'],
    folder: ['M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z'],
    banknote: ['M3 7h18v10H3z', 'M9.5 12a2.5 2.5 0 1 0 5 0a2.5 2.5 0 1 0-5 0', 'M6.5 12v.01', 'M17.5 12v.01'],
    mail: ['M3 6h18v12H3z', 'M3 7l9 6 9-6'],
    undo: ['M9 14L4 9l5-5', 'M4 9h10a6 6 0 0 1 0 12h-3'],
    alert: ['M12 3.5l9.5 16.5h-19z', 'M12 10v4.5', 'M12 17.5v.01'],
};

const buildIcon = (name) => {
    const svg = document.createElementNS(SVG_NS, 'svg');

    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('fill', 'none');
    svg.setAttribute('stroke', 'currentColor');
    svg.setAttribute('stroke-width', '1.8');
    svg.setAttribute('stroke-linecap', 'round');
    svg.setAttribute('stroke-linejoin', 'round');
    svg.setAttribute('aria-hidden', 'true');
    svg.setAttribute('class', 'h-5 w-5');

    for (const d of ICONS[name] ?? ICONS.pin) {
        const path = document.createElementNS(SVG_NS, 'path');

        path.setAttribute('d', d);
        svg.append(path);
    }

    return svg;
};

const readPosition = () => {
    try {
        const saved = JSON.parse(localStorage.getItem(POSITION_KEY) ?? 'null');

        return saved && Number.isFinite(saved.fx) && Number.isFinite(saved.fy) ? saved : null;
    } catch (error) {
        return null;
    }
};

const writePosition = (position) => {
    try {
        localStorage.setItem(POSITION_KEY, JSON.stringify(position));
    } catch (error) {
        // Private mode: it goes back to the corner next time.
    }
};
// More than this and the rest is a "+N more" link, so the corner never covers the page.
const MAX_SHOWN = 5;
// How long the page must be still (no scrolling, no field in use) before the corner comes forward again.
const CALM_MS = 900;
// A click on the page says "I am busy here" more firmly than a scroll tick, so the corner stays back longer.
const CLICK_CALM_MS = 2500;
// How long new work keeps the corner forward while the person is still busy.
const ALERT_MS = 4000;
// How long the way out of a sticker (or of the whole corner) takes: `sticker-leave` in app.css.
const LEAVE_MS = 260;

const readFolded = () => {
    try {
        return localStorage.getItem(FOLDED_KEY) === '1';
    } catch (error) {
        return false;
    }
};

const writeFolded = (folded) => {
    try {
        localStorage.setItem(FOLDED_KEY, folded ? '1' : '0');
    } catch (error) {
        // Private mode: it just opens again next time.
    }
};

const start = () => {
    const root = document.querySelector('[data-action-stickers]');

    if (!root) {
        return;
    }

    const list = root.querySelector('[data-stickers-list]');
    const toggle = root.querySelector('[data-stickers-toggle]');
    const totalBadge = root.querySelector('[data-stickers-total]');
    const url = root.dataset.url;

    // key => count of the last answer; null until the first one.
    let seen = null;
    let folded = readFolded();
    let busy = false;
    let again = false;
    let latest = [];
    let debounce = null;

    const wiggle = (element) => {
        element.classList.remove('sticker-wiggle');
        // Reading offsetWidth restarts the animation when it was still running.
        void element.offsetWidth;
        element.classList.add('sticker-wiggle');
    };

    const buildSticker = (sticker, index, isNew) => {
        const item = document.createElement('li');
        const link = document.createElement('a');

        link.href = sticker.url;
        link.dataset.stickerKey = sticker.key;
        // Urgent = solid (something is waiting on this person); the rest is a pale shape with a border.
        link.className = 'sticker pointer-events-auto group flex max-w-xs items-center gap-3 rounded-2xl border px-3 py-2.5 shadow-card-lift '
            + 'transition focus:outline-none focus-visible:ring-4 focus-visible:ring-indigo-200 '
            + (sticker.urgent
                ? 'sticker-urgent border-transparent bg-accent text-accent-on'
                : 'border-indigo-300 bg-white text-gray-900 hover:bg-gray-50 dark:border-indigo-400/60 dark:bg-gray-800 dark:text-white dark:hover:bg-gray-700');
        link.style.setProperty('--tilt', (index % 2 === 0 ? -1.2 : 1) + 'deg');
        // Each one lands a little after the one before it.
        link.style.setProperty('--delay', (index * 60) + 'ms');

        // A line icon in a round chip: dark on white over a solid sticker, the theme colour over a pale one.
        const chip = document.createElement('span');
        chip.className = 'flex h-9 w-9 shrink-0 items-center justify-center rounded-full '
            + (sticker.urgent ? 'bg-white text-gray-900' : 'bg-indigo-50 text-indigo-700 dark:bg-gray-700 dark:text-indigo-200');
        chip.setAttribute('aria-hidden', 'true');
        chip.append(buildIcon(sticker.icon));

        const text = document.createElement('span');
        text.className = 'min-w-0 flex-1';

        const title = document.createElement('span');
        title.className = 'block truncate text-sm font-semibold';
        title.textContent = sticker.title;

        const group = document.createElement('span');
        group.className = 'block truncate text-xs opacity-75';
        group.textContent = sticker.group;

        text.append(title, group);

        const count = document.createElement('span');
        count.className = 'flex h-7 min-w-7 shrink-0 items-center justify-center rounded-full px-2 text-sm font-bold tabular-nums '
            + (sticker.urgent ? 'bg-white text-gray-900' : 'bg-accent text-accent-on');
        count.textContent = String(sticker.count);

        link.append(chip, text, count);
        item.append(link);

        if (isNew) {
            link.classList.add('sticker-new');
        }

        return item;
    };

    // What the list on screen was drawn from, so an answer that changed nothing redraws nothing (a redraw would
    // make every sticker land again, once a minute).
    let signature = '';
    // Each answer (and each fold) takes a number; a way out that was overtaken by a newer one does not finish.
    let turn = 0;

    const stickerLinks = () => [...list.querySelectorAll('[data-sticker-key]')];

    // The way out: the given stickers shrink back towards the horn, one after the other, then `then` runs.
    const leave = (links, then) => {
        if (links.length === 0) {
            then();

            return;
        }

        links.forEach((link, index) => {
            link.style.setProperty('--out-delay', (index * 40) + 'ms');
            link.classList.add('sticker-out');
        });

        setTimeout(then, LEAVE_MS + (links.length - 1) * 40);
    };

    const render = (stickers, news) => {
        // Stickers that were already on screen do not land again; only new ones do.
        const before = new Set(stickerLinks().map((link) => link.dataset.stickerKey));
        const shown = stickers.slice(0, MAX_SHOWN);
        const rest = stickers.length - shown.length;
        const nodes = shown.map((sticker, index) => {
            const item = buildSticker(sticker, index, news.has(sticker.key));

            if (before.has(sticker.key) && !news.has(sticker.key)) {
                item.firstElementChild.classList.add('sticker-still');
            }

            return item;
        });

        if (rest > 0) {
            const item = document.createElement('li');
            const more = document.createElement('a');

            more.href = root.dataset.moreUrl;
            more.className = 'pointer-events-auto inline-flex rounded-full border border-gray-300 bg-white px-3 py-1.5 text-xs font-semibold text-gray-700 shadow-sm hover:bg-gray-50 focus:outline-none focus-visible:ring-4 focus-visible:ring-indigo-200 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-700';
            more.textContent = '+' + rest + ' · ' + root.dataset.moreText;
            item.append(more);
            nodes.push(item);
        }

        list.replaceChildren(...nodes);
    };

    const applyFolded = () => {
        list.classList.toggle('hidden', folded);
        toggle.setAttribute('aria-expanded', folded ? 'false' : 'true');
        // Open: just the button, with the total beside it. Folded: the same, the list is out of sight.
        root.classList.toggle('is-folded', folded);

        // Opened again: every sticker lands afresh, none is left half way out.
        if (!folded) {
            for (const link of stickerLinks()) {
                link.classList.remove('sticker-out', 'sticker-still');
            }
        }
    };

    // Fold or open the list. Folding plays the way out first.
    const setFolded = (value, remember = true) => {
        const mine = ++turn;

        folded = value;

        if (remember) {
            writeFolded(folded);
        }

        if (!folded) {
            applyFolded();
            keepOnScreen();

            return;
        }

        leave(stickerLinks(), () => {
            if (mine === turn) {
                applyFolded();
                keepOnScreen();
            }
        });
    };

    // Nothing is waiting any more: the whole corner shrinks away and is hidden.
    const hideCorner = (mine) => {
        seen = {};
        signature = '';

        if (root.classList.contains('hidden')) {
            return;
        }

        root.classList.add('is-leaving');

        setTimeout(() => {
            if (mine === turn) {
                root.classList.add('hidden');
                root.classList.remove('is-leaving');
                list.replaceChildren();
            }
        }, LEAVE_MS);
    };

    const showCorner = () => {
        if (root.classList.contains('hidden') || root.classList.contains('is-leaving')) {
            root.classList.remove('hidden', 'is-leaving');
            // The horn pops in.
            root.classList.add('is-entering');
            setTimeout(() => root.classList.remove('is-entering'), 600);
            // Shown in full for a few seconds, so it is seen before it settles down.
            noticeWork();
        }
    };

    const apply = (payload) => {
        const stickers = payload.stickers ?? [];
        const mine = ++turn;

        latest = stickers;

        if (stickers.length === 0) {
            hideCorner(mine);

            return;
        }

        // What is new since the last answer: a sticker that was not there, or one whose count went up.
        const news = new Set();

        if (seen !== null) {
            for (const sticker of stickers) {
                if ((seen[sticker.key] ?? 0) < sticker.count) {
                    news.add(sticker.key);
                }
            }
        }

        seen = Object.fromEntries(stickers.map((sticker) => [sticker.key, sticker.count]));

        const keys = new Set(stickers.map((sticker) => sticker.key));
        // Work that was done (or taken by someone else) leaves with an animation before the list is redrawn.
        const gone = list.classList.contains('hidden') ? [] : stickerLinks().filter((link) => !keys.has(link.dataset.stickerKey));

        const commit = () => {
            if (mine !== turn) {
                return;
            }

            const next = JSON.stringify(stickers);

            const total = String(payload.total ?? 0);

            // The number pops when it grows, so the change is seen (same bump as the bell's).
            if (totalBadge.textContent !== '' && Number(total) > Number(totalBadge.textContent)) {
                totalBadge.classList.remove('animate-cart-bump');
                void totalBadge.offsetWidth;
                totalBadge.classList.add('animate-cart-bump');
            }

            totalBadge.textContent = total;

            if (next !== signature || news.size > 0) {
                render(stickers, news);
                signature = next;
            }

            if (news.size > 0) {
                // Something needs the person: open the corner and make the button hard to miss.
                folded = false;
                wiggle(toggle);
                noticeWork();
            }

            applyFolded();
            showCorner();
            keepOnScreen();
        };

        leave(gone, commit);
    };

    const refresh = async () => {
        if (!url || document.hidden) {
            return;
        }

        // One at a time; a request asked for meanwhile runs right after.
        if (busy) {
            again = true;

            return;
        }

        busy = true;

        try {
            const response = await fetch(url, {
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
                cache: 'no-store',
            });

            if (response.status === 401) {
                leaveToLogin();

                return;
            }

            // 403 (the permission was taken away) or any error: keep what is on screen, try again later.
            if (response.ok) {
                apply(await response.json());
            }
        } catch (error) {
            // Offline or a hiccup: the next tick tries again.
        } finally {
            busy = false;

            if (again) {
                again = false;
                refresh();
            }
        }
    };

    // Several things can ask at once (a navigation and a notification): they become one request.
    const refreshSoon = () => {
        clearTimeout(debounce);
        debounce = setTimeout(refresh, 250);
    };

    // ---- Moving the horn -------------------------------------------------------------------------------------
    // The corner IS the horn: a fixed box of its size, placed with `left` and `top` only (nothing is measured from the
    // right or bottom edge, so the page's scrollbar cannot nudge it). The list hangs off it: above it, or below when
    // the horn is in the upper half, and lined up to its right edge when the horn is in the right half. The place is
    // kept as a share of the room there is, so a resized window or a sidebar that folds keeps it on screen.
    let dragged = false;
    let moved = null;
    // The last place, as { fx, fy } (0 to 1 across the free room).
    let where = null;

    // The room a fixed box can use. html's own box is what is left of the window when the page has a scrollbar.
    const viewWidth = () => Math.min(document.documentElement.clientWidth, document.documentElement.getBoundingClientRect().width || Infinity);
    const viewHeight = () => document.documentElement.clientHeight;
    const hornSize = () => root.offsetWidth || 56;

    // Keeps the horn inside the window, whatever it was told.
    const clamp = (left, top) => [
        Math.min(Math.max(left, EDGE_PX), Math.max(EDGE_PX, viewWidth() - hornSize() - EDGE_PX)),
        Math.min(Math.max(top, EDGE_PX), Math.max(EDGE_PX, viewHeight() - hornSize() - EDGE_PX)),
    ];

    const room = () => [
        Math.max(1, viewWidth() - hornSize() - 2 * EDGE_PX),
        Math.max(1, viewHeight() - hornSize() - 2 * EDGE_PX),
    ];

    const place = (position) => {
        const [roomX, roomY] = room();
        const left = EDGE_PX + position.fx * roomX;
        const top = EDGE_PX + position.fy * roomY;

        root.style.left = left + 'px';
        root.style.top = top + 'px';
        root.style.right = 'auto';
        root.style.bottom = 'auto';

        // Which way the list opens: towards the middle of the page.
        root.classList.toggle('is-right', left + hornSize() / 2 > viewWidth() / 2);
        root.classList.toggle('is-top', top + hornSize() / 2 <= viewHeight() / 2);
    };

    // The horn's top left corner on the screen -> a saved place, put there and kept.
    const settle = (left, top, save = true) => {
        const [x, y] = clamp(left, top);
        const [roomX, roomY] = room();

        where = { fx: (x - EDGE_PX) / roomX, fy: (y - EDGE_PX) / roomY };
        place(where);

        if (save) {
            writePosition(where);
        }
    };

    // After a resize, or when the corner was hidden and is shown again: put it where it belongs for the room there is.
    // The same place gives the same pixels, so this never nudges a horn that is fine.
    const keepOnScreen = () => {
        if (where && !root.classList.contains('hidden')) {
            place(where);
        }
    };

    const startDrag = (event) => {
        if (event.button !== undefined && event.button !== 0) {
            return;
        }

        // Captured from the first moment: a quick drag leaves the button before any later capture could start, and
        // the moves would then go to whatever is under the pointer.
        toggle.setPointerCapture?.(event.pointerId);

        const box = root.getBoundingClientRect();
        const originX = event.clientX;
        const originY = event.clientY;
        let moving = false;
        let listWasShown = false;
        let lastLeft = box.left;
        let lastTop = box.top;

        const move = (next) => {
            if (!moving && Math.hypot(next.clientX - originX, next.clientY - originY) < DRAG_PX) {
                return;
            }

            if (!moving) {
                moving = true;
                dragged = true;
                root.classList.add('is-dragging');
                // The list stays behind while the horn is carried.
                listWasShown = !list.classList.contains('hidden');
                list.classList.add('hidden');
            }

            const [left, top] = clamp(box.left + next.clientX - originX, box.top + next.clientY - originY);

            lastLeft = left;
            lastTop = top;
            root.style.left = left + 'px';
            root.style.top = top + 'px';
            root.style.right = 'auto';
            root.style.bottom = 'auto';
        };

        const finish = () => {
            toggle.removeEventListener('pointermove', move);
            toggle.removeEventListener('pointerup', finish);
            toggle.removeEventListener('pointercancel', finish);

            if (!moving) {
                return;
            }

            root.classList.remove('is-dragging');
            list.classList.toggle('hidden', !listWasShown);

            moved = true;
            settle(lastLeft, lastTop);
            // The click that ends this press is not a click on the horn.
            setTimeout(() => { dragged = false; }, 0);
        };

        toggle.addEventListener('pointermove', move);
        toggle.addEventListener('pointerup', finish);
        toggle.addEventListener('pointercancel', finish);
    };

    toggle.addEventListener('pointerdown', startDrag);

    toggle.addEventListener('click', () => {
        if (dragged) {
            return;
        }

        setFolded(!folded);
    });

    // The arrow keys move it too, for anyone who cannot drag.
    toggle.addEventListener('keydown', (event) => {
        const step = event.shiftKey ? 80 : 20;
        const delta = { ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, -step], ArrowDown: [0, step] }[event.key];

        if (!delta) {
            return;
        }

        event.preventDefault();

        const box = root.getBoundingClientRect();

        moved = true;
        settle(box.left + delta[0], box.top + delta[1]);
    });

    window.addEventListener('resize', keepOnScreen);

    const saved = readPosition();

    if (saved) {
        moved = true;
        where = saved;
        place(saved);
    }

    // The place is only right once the corner is on screen and has its size: showCorner() calls keepOnScreen().
    // ---- Fading while the person is busy ---------------------------------------------------------------
    // Scrolling (any scrolling box, so a table or a drawer counts) or typing in a field: the corner fades so it
    // does not sit on what they are reading. Pointing at it (or tabbing to it) brings it back, as does new work; a
    // moment of calm does too.
    // Two timers on purpose: sharing one made a scroll during an alert cancel the alert's end, which left
    // `is-alert` (full strength) on for good and the corner never faded again.
    let calm = null;
    let alertTimer = null;
    let alerted = false;

    const fieldInUse = () => {
        const active = document.activeElement;

        return !!active && !root.contains(active) && active.matches('input:not([type=checkbox]):not([type=radio]):not([type=button]):not([type=submit]), textarea, select, [contenteditable="true"]');
    };

    const pointedAt = () => root.matches(':hover') || !!root.querySelector(':focus-visible');

    const comeForward = () => root.classList.remove('is-receded');

    const stepBack = () => {
        if (!alerted && !pointedAt() && !root.classList.contains('is-dragging')) {
            root.classList.add('is-receded');
        }
    };

    const occupied = (calmMs = CALM_MS) => {
        stepBack();
        clearTimeout(calm);
        calm = setTimeout(() => {
            // Still typing: it stays back until the field is left.
            if (!fieldInUse()) {
                comeForward();
            }
        }, calmMs);
    };

    const endAlert = () => {
        clearTimeout(alertTimer);
        alerted = false;
        root.classList.remove('is-alert');
    };

    // New work: forward and noticed, and back again after a while if the person is still busy.
    const noticeWork = () => {
        comeForward();
        alerted = true;
        root.classList.add('is-alert');
        clearTimeout(alertTimer);
        alertTimer = setTimeout(() => {
            endAlert();

            if (fieldInUse()) {
                stepBack();
            }
        }, ALERT_MS);
    };

    // `true` catches the scroll of every box, not only the window's (scroll does not bubble).
    document.addEventListener('scroll', () => occupied(), { capture: true, passive: true });
    // A press anywhere else on the page: the person is working there, so the alert is over and the corner steps back.
    document.addEventListener('pointerdown', (event) => {
        if (root.contains(event.target)) {
            return;
        }

        endAlert();
        occupied(CLICK_CALM_MS);
    }, { capture: true, passive: true });
    document.addEventListener('focusin', () => {
        if (fieldInUse()) {
            occupied();
        }
    });
    document.addEventListener('focusout', () => {
        clearTimeout(calm);
        calm = setTimeout(() => {
            if (!fieldInUse()) {
                comeForward();
            }
        }, CALM_MS);
    });
    root.addEventListener('pointerenter', comeForward);

    document.addEventListener('soft-nav:load', refreshSoon);
    document.addEventListener('notif-arrived', refreshSoon);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
            refreshSoon();
        }
    });
    window.addEventListener('online', refreshSoon);

    setInterval(refresh, REFRESH_MS);

    applyFolded();
    refresh();
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
} else {
    start();
}
