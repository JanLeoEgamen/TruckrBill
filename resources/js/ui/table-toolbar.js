import { enhanceSelects } from './select-menu.js';
import { panelIsOpen, setPanel } from './panel.js';

// The width under which every row is a card, whichever view was picked.
const onPhone = () => window.matchMedia('(max-width: 639px)').matches;

// Table or Card, remembered per list. Storage can be blocked or full: the view then lasts the visit.
const viewKey = (table) => 'truckrbill-view:' + (table.table().node().dataset.endpoint || window.location.pathname);

const readView = (key) => {
    try {
        return window.localStorage.getItem(key) === 'card' ? 'card' : 'table';
    } catch (error) {
        return 'table';
    }
};

const saveView = (key, view) => {
    try {
        window.localStorage.setItem(key, view);
    } catch (error) {
        // Nothing to do: the choice still applies to this visit.
    }
};

/**
 * A card (app.css, `.dt-cards`) has no header row, so every cell carries its column's name. A
 * `<th data-no-export>` is not data: "#" is left out of the card and the buttons get its foot.
 * The cells are labelled in both views, so switching needs no redraw.
 */
function labelCells(table) {
    const node = table.table().node();

    const label = () => {
        const heads = [...(node.tHead?.rows[0]?.cells ?? [])];

        for (const row of node.tBodies[0].rows) {
            [...row.cells].forEach((cell, index) => {
                const head = heads[index];

                if (!head || cell.classList.contains('dt-empty')) {
                    return;
                }

                const name = head.textContent.trim();

                if (head.hasAttribute('data-no-export')) {
                    cell.dataset.cell = name === '#' ? 'index' : 'actions';
                } else {
                    cell.dataset.label = name;
                }
            });
        }
    };

    table.on('draw', label);
    label();
}

/**
 * The Table / Card tabs of the toolbar. A phone always shows cards (the tabs are hidden there), so the
 * picked view comes back when the window is widened.
 */
function viewModes(table, root) {
    const node = table.table().node();
    const tabs = [...root.querySelectorAll('[data-view-mode]')];
    const key = viewKey(table);
    let chosen = tabs.length ? readView(key) : 'table';

    const apply = () => {
        node.classList.toggle('dt-cards', chosen === 'card' || onPhone());

        for (const tab of tabs) {
            tab.setAttribute('aria-pressed', tab.dataset.viewMode === chosen ? 'true' : 'false');
        }
    };

    for (const tab of tabs) {
        tab.addEventListener('click', () => {
            chosen = tab.dataset.viewMode;
            saveView(key, chosen);
            apply();
        });
    }

    // On `window`, so soft-nav.js removes it when the page is left.
    window.addEventListener('resize', apply);
    apply();
}

/**
 * Keeps a short table from collapsing: it is at least 5 or 10 rows tall (see `full` below), so the footer
 * jumps less when a page, a search or a filter shows few rows. The missing rows become space under it.
 * Not in the card view (or on a phone), where the space would be a screen of nothing.
 */
function keepPageHeight(table) {
    const node = table.table().node();
    let rowHeight = 57; // used until a real row has been measured

    const fit = () => {
        // Hidden: nothing to measure, the observer calls again when it shows.
        if (!node.offsetHeight) {
            return;
        }

        const rows = [...node.tBodies[0].rows];
        const empty = node.querySelector('td.dt-empty');

        if (node.classList.contains('dt-cards')) {
            node.style.marginBottom = '0px';

            if (empty) {
                empty.style.height = '';
            }

            return;
        }

        const gap = parseFloat(getComputedStyle(node).borderSpacing.split(' ').pop()) || 0;

        if (!empty && rows.length) {
            rowHeight = rows[0].offsetHeight;
        }

        const used = rows.reduce((sum, row) => sum + row.offsetHeight + gap, 0);
        // Room for 5 rows when 5 or fewer show, else for 10, whatever "per page" says.
        const full = (empty || rows.length <= 5 ? 5 : 10) * (rowHeight + gap);

        // The "nothing here" cell takes the space itself, so its message sits in the middle.
        if (empty) {
            empty.style.height = full - gap + 'px';
        }

        node.style.marginBottom = empty ? '0px' : Math.max(0, full - used) + 'px';
    };

    table.on('draw', fit);
    new ResizeObserver(fit).observe(node);
}

/**
 * The toolbar above a table: the Table / Card view, search, Sort and Filter.
 *
 * The markup is <x-ui.table-toolbar> (resources/views/components/ui/table-toolbar.blade.php).
 * A page script creates its DataTable with the table's own search box switched off
 * (`layout.topEnd: null`) and then calls
 *
 *     initTableToolbar(table);
 *
 *  - the search field narrows the table (`table.search(...)`), so the card grid
 *    and the calendar, which are built from the filtered rows, follow;
 *  - the Sort options call `table.order(...)`; the label follows the table when a
 *    header is clicked instead;
 *  - the Filter dropdown holds the page's own controls (selects, dates...). The page
 *    keeps its listeners on them; this only counts how many are away from their
 *    default (the badge) and offers "Clear filters", which puts them all back and
 *    tells the page with a `change` event;
 *  - the dropdowns close on an outside click or Escape.
 */
export function initTableToolbar(table, root = document.querySelector('[data-table-toolbar]')) {
    if (!root || !table) {
        return null;
    }

    labelCells(table);
    viewModes(table, root);
    keepPageHeight(table);

    const search = root.querySelector('[data-table-search]');
    const sortToggle = root.querySelector('[data-table-sort-toggle]');
    const sortLabel = root.querySelector('[data-table-sort-label]');
    const sortOptions = [...root.querySelectorAll('[data-table-sort]')];
    const filterToggle = root.querySelector('[data-table-filter-toggle]');
    const exportToggle = root.querySelector('[data-table-export-toggle]');
    const filterPanel = root.querySelector('#table-filter-panel');
    const filterCount = root.querySelector('[data-table-filter-count]');
    const clearButton = root.querySelector('[data-table-clear]');
    const popovers = [...root.querySelectorAll('[data-popover]')];

    // The filter selects get the app's own dropdown instead of the browser's.
    if (filterPanel) {
        enhanceSelects(filterPanel);
    }

    /* ---- search ----------------------------------------------------------- */

    let searchTimer = null;

    // A table in serverSide mode asks the server on every search, so it waits a little longer.
    const searchDelay = () => (table.page.info().serverSide ? 350 : 150);

    search?.addEventListener('input', () => {
        // A short pause, so typing is not one redraw (or one request) per key.
        clearTimeout(searchTimer);

        searchTimer = setTimeout(() => {
            table.search(search.value.trim()).draw();
        }, searchDelay());
    });

    /* ---- sort ------------------------------------------------------------- */

    const sameAsTable = (option) => {
        const [column, direction] = table.order()[0] ?? [];

        return Number(option.dataset.col) === column && option.dataset.dir === direction;
    };

    // Tick the option the table is sorted by, and say so on the button. A header
    // click can leave the table sorted by something the list does not offer.
    const syncSort = () => {
        let current = null;

        for (const option of sortOptions) {
            const on = sameAsTable(option);

            option.setAttribute('aria-checked', on ? 'true' : 'false');
            current = on ? option : current;
        }

        if (sortLabel) {
            sortLabel.textContent = current ? current.textContent.trim() : (sortLabel.dataset.default ?? sortLabel.textContent);
        }
    };

    if (sortLabel) {
        sortLabel.dataset.default = sortLabel.textContent;
    }

    for (const option of sortOptions) {
        option.addEventListener('click', () => {
            table.order([Number(option.dataset.col), option.dataset.dir]).draw();
            closePopovers();
        });
    }

    table.on('order', syncSort);
    syncSort();

    /* ---- the filter dropdown ---------------------------------------------- */

    const controls = () => [...(filterPanel?.querySelectorAll('select, input') ?? [])];

    // "Away from its default": a select not on its first option, a box with
    // something in it, a ticked checkbox.
    const isSet = (control) => {
        if (control.tagName === 'SELECT') {
            // A multi select (a filter with several choices) is set when anything is ticked.
            return control.multiple ? control.selectedOptions.length > 0 : control.selectedIndex > 0;
        }

        return control.type === 'checkbox' || control.type === 'radio' ? control.checked : control.value !== '';
    };

    const updateBadge = () => {
        const active = controls().filter(isSet).length;

        if (filterCount) {
            filterCount.textContent = String(active);
            filterCount.classList.toggle('hidden', active === 0);
        }
    };

    filterPanel?.addEventListener('change', updateBadge);
    filterPanel?.addEventListener('input', updateBadge);

    clearButton?.addEventListener('click', () => {
        for (const control of controls()) {
            if (!isSet(control)) {
                continue;
            }

            if (control.tagName === 'SELECT') {
                control.selectedIndex = control.multiple ? -1 : 0;
            } else if (control.type === 'checkbox' || control.type === 'radio') {
                control.checked = false;
            } else {
                control.value = '';
            }

            // The page script listens on the control itself.
            control.dispatchEvent(new Event('input', { bubbles: true }));
            control.dispatchEvent(new Event('change', { bubbles: true }));
        }

        updateBadge();
    });

    updateBadge();

    /* ---- dropdowns -------------------------------------------------------- */

    function closePopovers(except = null) {
        for (const panel of popovers) {
            if (panel === except) {
                continue;
            }

            setPanel(panel, false);
            root.querySelector('[aria-controls="' + panel.id + '"]')?.setAttribute('aria-expanded', 'false');
        }
    }

    for (const toggle of [sortToggle, filterToggle, exportToggle]) {
        toggle?.addEventListener('click', () => {
            const panel = document.getElementById(toggle.getAttribute('aria-controls'));

            if (!panel) {
                return;
            }

            closePopovers(panel);

            const open = !panelIsOpen(panel);

            setPanel(panel, open);
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    }

    document.addEventListener('click', (event) => {
        if (!event.target.closest('[data-popover], [data-select-list], [data-table-sort-toggle], [data-table-filter-toggle], [data-table-export-toggle]')) {
            closePopovers();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closePopovers();
        }
    });

    /* ---- export (Excel / PDF) ---------------------------------------------- */

    // What is exported is what the table shows now (search, filters, sort; every page; a serverSide table
    // fetches its rows from the server, see table-export.js).
    // The writers are loaded on the first export, not with the page.
    for (const button of root.querySelectorAll('[data-table-export]')) {
        button.addEventListener('click', async () => {
            closePopovers();

            // Ask first, naming the format and how many rows the file will hold. An empty table
            // skips the question: exportTable() then only says there is nothing to export.
            // A serverSide table holds one page: the matches are what the server counted.
            const count = table.page.info().serverSide
                ? table.page.info().recordsDisplay
                : table.rows({ search: 'applied' }).count();

            if (count > 0 && root.dataset.confirmText) {
                const { confirmDialog } = await import('./confirm-dialog.js');

                const format = button.querySelector('[data-export-label]')?.textContent.trim() ?? '';
                const confirmed = await confirmDialog({
                    title: root.dataset.confirmTitle,
                    text: root.dataset.confirmText.replace(':count', count.toLocaleString()).replace(':format', format),
                    yes: root.dataset.confirmYes,
                    no: root.dataset.confirmNo,
                });

                if (!confirmed) {
                    button.focus();

                    return;
                }
            }

            const label = button.querySelector('[data-export-label]');
            const text = label?.textContent;

            button.disabled = true;

            if (label && button.dataset.loadingLabel) {
                label.textContent = button.dataset.loadingLabel;
            }

            try {
                const { exportTable } = await import('./table-export.js');

                await exportTable(table, { format: button.dataset.tableExport, title: root.dataset.exportTitle || document.title });
            } finally {
                button.disabled = false;

                if (label && text) {
                    label.textContent = text;
                }
            }
        });
    }

    return { syncSort, updateBadge };
}
