/**
 * Trips -> Add trip: the stores of the trip, one box per store code (the same rows as the invites on the
 * Users page). The boxes have no name; the hidden `store_codes` is kept one code per line, which is what
 * the server reads. Enter adds the next box, a list pasted into a box (one per line, or split by commas,
 * spaces or semicolons) fills that box and new ones after it, and an empty box is ignored.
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
    const split = (text) => text.split(/[\s,;]+/).filter(Boolean);
    const boxes = () => [...rows.querySelectorAll('[data-field="store"]')];

    // The hidden value, the count, the last row that cannot go and the limit on adding.
    const sync = () => {
        const codes = [...new Set(boxes().flatMap((box) => split(box.value)))];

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

    root.dataset.ready = 'true';

    // What a failed save sent back, else one empty box.
    const initial = JSON.parse(root.dataset.initial || '[]');

    (initial.length ? initial : ['']).slice(0, max).forEach((code) => addRow(code));

    add.addEventListener('click', () => addRow().focus());

    rows.addEventListener('input', sync);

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
        if (event.key !== 'Enter' || !event.target.matches('[data-field="store"]')) {
            return;
        }

        event.preventDefault();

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
        last.querySelector('[data-field="store"]').focus();
    });
};

export default start;
