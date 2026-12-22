/**
 * Trips -> Add trip: the stores of the trip, one box per store code (the same rows as the invites on the
 * Users page). The boxes have no name; the hidden `store_codes` is kept one code per line, which is what
 * the server reads. Enter adds the next box, a list pasted into a box (one per line, or split by commas,
 * spaces or semicolons) fills that box and new ones after it, and an empty box is ignored.
 * A box also suggests stores while it is typed in (searched by the server by code, name or city): arrow
 * keys and Enter, or a click, put the code in the box; a code typed by hand is still taken.
 */
const start = () => {
    const root = document.querySelector('#page-root #trip-stores');

    if (!root) {
        return;
    }

    const rows = root.querySelector('[data-stores-rows]');
    const template = root.querySelector('[data-stores-row]');
    const hidden = root.querySelector('input[name="store_codes"]');
    const add = root.querySelector('[data-stores-add]');
    const counter = root.querySelector('[data-stores-count]');
    const max = Number(root.dataset.max) || 100;
    // A pasted list may be split by spaces too; what is TYPED in a box is one code, or a name being searched, so a space stays in it.
    const split = (text) => text.split(/[\s,;]+/).filter(Boolean);
    const codesOf = (text) => text.split(/[,;\n]+/).map((code) => code.trim()).filter(Boolean);
    const boxes = () => [...rows.querySelectorAll('[data-field="store"]')];

    // ---- Names: the store behind each code is written under its box. ------------------------------
    // Learned from the suggestions, or from one exact lookup (`?codes=`) for a pasted or restored list.
    // Keyed in lower case: the database matches a code without regard to case.
    const known = new Map();
    const missing = new Set();   // codes the lookup did not find (shown only once asked, never guessed)
    const keyOf = (code) => code.trim().toLowerCase();
    const remember = (stores) => stores.forEach((store) => known.set(keyOf(store.code), store));

    const showName = (box) => {
        const note = box.parentElement.querySelector('[data-store-name]');
        const codes = codesOf(box.value);
        const store = codes.length === 1 ? known.get(keyOf(codes[0])) : null;
        const absent = codes.length === 1 && !store && missing.has(keyOf(codes[0]));

        note.hidden = !store && !absent;
        note.textContent = store ? [store.name, store.city].filter(Boolean).join(' · ') : (absent ? root.dataset.unknown || '' : '');

        // The name comes first: the code is pushed to the right of it (the name is at most 60% of the box).
        box.style.paddingLeft = note.hidden ? '' : 'calc(' + note.offsetWidth + 'px + 1.875rem)';

        note.classList.toggle('text-amber-600', absent);
        note.classList.toggle('dark:text-amber-400', absent);
        note.classList.toggle('text-gray-500', !absent);
        note.classList.toggle('dark:text-gray-400', !absent);
    };

    // Ask the server for the codes it does not know yet (50 at a time), then redraw every name.
    const resolve = async (codes) => {
        const wanted = [...new Set(codes.map(keyOf))].filter((code) => code && !known.has(code) && !missing.has(code));

        for (let at = 0; at < wanted.length; at += 50) {
            const chunk = wanted.slice(at, at + 50);

            try {
                const response = await fetch(root.dataset.searchUrl + '?codes=' + encodeURIComponent(chunk.join(',')), {
                    headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
                });

                if (!response.ok) {
                    return;
                }

                remember(await response.json());
                chunk.forEach((code) => known.has(code) || missing.add(code));
            } catch {
                return;   // offline: the codes are still taken, only the names are missing
            }
        }

        boxes().forEach(showName);
    };

    // The hidden value, the count, the last row that cannot go and the limit on adding.
    const sync = () => {
        const codes = [...new Set(boxes().flatMap((box) => codesOf(box.value)))];

        boxes().forEach(showName);
        hidden.value = codes.join('\n');
        counter.textContent = codes.length === 0 ? '' : codes.length + (codes.length === 1 ? ' stop' : ' stops');
        rows.querySelectorAll('[data-remove-row]').forEach((button) => {
            button.disabled = rows.children.length === 1;
        });
        add.disabled = rows.children.length >= max;
    };

    const addRow = (code = '', after = null) => {
        const row = template.content.firstElementChild.cloneNode(true);
        const box = row.querySelector('[data-field="store"]');

        box.value = code;
        after ? after.after(row) : rows.append(row);
        sync();

        return box;
    };

    // ---- Suggestions: ONE list, moved into the wrapper of the box being typed in. -----------------
    // The server searches (there are thousands of stores). A suggestion is a convenience: a code typed
    // by hand is still accepted, and the server checks it on save.
    const list = document.createElement('div');

    list.setAttribute('role', 'listbox');
    list.hidden = true;
    list.className = 'absolute left-0 right-0 top-full z-30 mt-1 max-h-60 overflow-y-auto rounded-lg border border-gray-200 bg-white p-1 shadow-lg dark:border-gray-600 dark:bg-gray-800';
    root.append(list);

    let current = null;      // the box the list belongs to
    let found = [];
    let active = -1;
    let timer = null;
    let request = null;

    const taken = (box) => new Set(boxes().filter((other) => other !== box).flatMap((other) => codesOf(other.value)));

    const close = () => {
        clearTimeout(timer);
        request?.abort();
        list.hidden = true;
        active = -1;
        current?.setAttribute('aria-expanded', 'false');
    };

    const mark = () => {
        [...list.children].forEach((item, index) => {
            const on = index === active;

            item.classList.toggle('bg-gray-100', on);
            item.classList.toggle('dark:bg-gray-700', on);
            item.setAttribute('aria-selected', on ? 'true' : 'false');
            on && item.scrollIntoView({ block: 'nearest' });
        });
    };

    const pick = (store) => {
        remember([store]);
        current.value = store.code;
        sync();
        // The box still has focus (a click on a suggestion does not take it), so nothing to refocus.
        close();
    };

    // Dragging the list's scrollbar must not take focus from the box, or the list would close.
    list.addEventListener('mousedown', (event) => event.preventDefault());

    const draw = () => {
        const skip = taken(current);

        found = found.filter((store) => !skip.has(store.code)).slice(0, 12);
        active = -1;
        list.replaceChildren();

        found.forEach((store) => {
            const item = document.createElement('button');
            const code = document.createElement('span');
            const name = document.createElement('span');

            item.type = 'button';
            item.setAttribute('role', 'option');
            item.className = 'flex w-full items-baseline gap-3 rounded-md px-3 py-2 text-left text-sm transition hover:bg-gray-50 dark:hover:bg-gray-700/60';
            code.className = 'shrink-0 font-mono text-gray-900 dark:text-white';
            code.textContent = store.code;
            name.className = 'min-w-0 flex-1 truncate text-gray-500 dark:text-gray-400';
            name.textContent = [store.name, store.city].filter(Boolean).join(' · ');
            item.append(code, name);
            // mousedown, not click: the box loses focus first and would close the list.
            item.addEventListener('mousedown', (event) => {
                event.preventDefault();
                pick(store);
            });
            list.append(item);
        });

        if (found.length === 0) {
            const none = document.createElement('p');

            none.className = 'px-3 py-2 text-sm text-gray-500 dark:text-gray-400';
            none.textContent = root.dataset.empty || '';
            list.append(none);
        }
    };

    const search = async (box) => {
        const text = box.value.trim();

        // A pasted list is for the paste handler, not a search.
        if (codesOf(text).length > 1) {
            close();

            return;
        }

        request?.abort();
        request = new AbortController();

        try {
            const response = await fetch(root.dataset.searchUrl + '?q=' + encodeURIComponent(text), {
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
                signal: request.signal,
            });

            if (!response.ok || current !== box) {
                return;
            }

            found = await response.json();
            remember(found);
            showName(box);
            draw();
            box.parentElement.append(list);
            list.hidden = false;
            box.setAttribute('aria-expanded', 'true');
        } catch {
            // Aborted by the next keystroke, or offline: the box still takes a typed code.
        }
    };

    const suggest = (box, wait) => {
        current = box;
        clearTimeout(timer);
        timer = setTimeout(() => search(box), wait);
    };

    root.dataset.ready = 'true';

    // What a failed save sent back, else one empty box.
    const initial = JSON.parse(root.dataset.initial || '[]');

    (initial.length ? initial : ['']).slice(0, max).forEach((code) => addRow(code));
    resolve(initial);

    add.addEventListener('click', () => addRow().focus());

    rows.addEventListener('input', (event) => {
        sync();
        event.target.matches('[data-field="store"]') && suggest(event.target, 200);
    });

    rows.addEventListener('focusin', (event) => {
        event.target.matches('[data-field="store"]') && suggest(event.target, 0);
    });

    rows.addEventListener('focusout', (event) => {
        if (event.target.matches('[data-field="store"]')) {
            close();
            // A code typed by hand: find out whose it is (or that nobody has it).
            resolve(codesOf(event.target.value));
        }
    });

    // A click anywhere else puts the list away (the document listener goes when the page is left).
    document.addEventListener('pointerdown', (event) => {
        !root.contains(event.target) && close();
    });

    rows.addEventListener('click', (event) => {
        const button = event.target.closest('[data-remove-row]');

        if (!button || button.disabled) {
            return;
        }

        const row = button.closest('[data-stores-rows] > *');
        const next = row.nextElementSibling ?? row.previousElementSibling;

        row.remove();
        sync();
        next?.querySelector('[data-field="store"]').focus();
    });

    // Enter starts the next store instead of sending the form (an empty last box does not stack up empties).
    rows.addEventListener('keydown', (event) => {
        if (!event.target.matches('[data-field="store"]')) {
            return;
        }

        const open = !list.hidden && found.length > 0;

        if (event.key === 'Escape' && !list.hidden) {
            event.preventDefault();
            close();

            return;
        }

        if ((event.key === 'ArrowDown' || event.key === 'ArrowUp') && (open || list.hidden)) {
            event.preventDefault();

            if (list.hidden) {
                suggest(event.target, 0);

                return;
            }

            active = (active + (event.key === 'ArrowDown' ? 1 : -1) + found.length) % found.length;
            mark();

            return;
        }

        if (event.key !== 'Enter') {
            return;
        }

        event.preventDefault();

        // A highlighted suggestion is picked; with none highlighted Enter adds the next box as before.
        if (open && active >= 0) {
            pick(found[active]);

            return;
        }

        close();

        const row = event.target.closest('[data-stores-rows] > *');

        if (event.target.value.trim() === '' && !row.nextElementSibling) {
            return;
        }

        if (rows.children.length < max) {
            addRow('', row).focus();
        }
    });

    // A pasted list becomes one box per code, from the box it was pasted into.
    rows.addEventListener('paste', (event) => {
        const box = event.target.closest('[data-field="store"]');
        const codes = split(event.clipboardData?.getData('text') ?? '');

        if (!box || codes.length < 2) {
            return;
        }

        event.preventDefault();

        const room = max - rows.children.length + 1;
        const row = box.closest('[data-stores-rows] > *');

        box.value = codes[0];

        let last = row;

        codes.slice(1, room).forEach((code) => {
            last = addRow(code, last).closest('[data-stores-rows] > *');
        });

        sync();
        resolve(codes.slice(0, room));
        last.querySelector('[data-field="store"]').focus();
    });
};

export default start;
