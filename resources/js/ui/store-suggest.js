/**
 * A store box that suggests stores while it is typed in, the same list as the Stores boxes of Add trip
 * (pages/trip-create.js): the server searches by code, name or city, arrow keys and Enter or a click put the
 * store's code in the box, and a code typed by hand is still taken (the server checks it on save).
 * Markup: a wrapper `[data-store-suggest]` (relative) holding the input and `data-search-url`.
 * Call it from a page module's start(): the document listener goes when the page is left.
 */
export function suggestStores(wrap) {
    const box = wrap.querySelector('input');
    const url = wrap.dataset.searchUrl;

    if (!box || !url) {
        return;
    }

    const list = document.createElement('div');

    list.setAttribute('role', 'listbox');
    list.hidden = true;
    list.className = 'absolute left-0 right-0 top-full z-30 mt-1 max-h-60 overflow-y-auto rounded-lg border border-gray-200 bg-white p-1 shadow-lg dark:border-gray-600 dark:bg-gray-800';
    wrap.append(list);

    let found = [];
    let active = -1;
    let timer = null;
    let request = null;

    const close = () => {
        clearTimeout(timer);
        request?.abort();
        list.hidden = true;
        active = -1;
        box.setAttribute('aria-expanded', 'false');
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
        box.value = store.code;
        close();
    };

    // Dragging the list's scrollbar must not take focus from the box, or the list would close.
    list.addEventListener('mousedown', (event) => event.preventDefault());

    const draw = () => {
        found = found.slice(0, 12);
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
            none.textContent = wrap.dataset.empty || '';
            list.append(none);
        }
    };

    const search = async () => {
        request?.abort();
        request = new AbortController();

        try {
            const response = await fetch(url + '?q=' + encodeURIComponent(box.value.trim()), {
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
                signal: request.signal,
            });

            if (!response.ok) {
                return;
            }

            found = await response.json();
            draw();
            list.hidden = false;
            box.setAttribute('aria-expanded', 'true');
        } catch {
            // Aborted by the next keystroke, or offline: the box still takes a typed code.
        }
    };

    const suggest = (wait) => {
        clearTimeout(timer);
        timer = setTimeout(search, wait);
    };

    box.addEventListener('input', () => suggest(200));
    box.addEventListener('focus', () => suggest(0));
    box.addEventListener('blur', close);

    box.addEventListener('keydown', (event) => {
        const open = !list.hidden && found.length > 0;

        if (event.key === 'Escape' && !list.hidden) {
            event.preventDefault();
            close();

            return;
        }

        if ((event.key === 'ArrowDown' || event.key === 'ArrowUp') && (open || list.hidden)) {
            event.preventDefault();

            if (list.hidden) {
                suggest(0);

                return;
            }

            active = (active + (event.key === 'ArrowDown' ? 1 : -1) + found.length) % found.length;
            mark();

            return;
        }

        // A highlighted suggestion is picked; with none highlighted Enter sends the form with what is typed.
        if (event.key === 'Enter' && open && active >= 0) {
            event.preventDefault();
            pick(found[active]);
        }
    });

    // A click anywhere else puts the list away (the document listener goes when the page is left).
    document.addEventListener('pointerdown', (event) => {
        !wrap.contains(event.target) && close();
    });
}
