/**
 * Waiting stops: press Select, tick stores and put them on one trip together, as on the Trips list.
 * The boxes sit on the rows and belong to the bar's form (`form="bulk-assign"`); the confirm dialog
 * (data-confirm, ui/work.js) says how many and onto which trip. A trip takes its own depot's stores
 * only, so the first tick chooses the depot: the other depots' rows fade until nothing is ticked.
 *
 * Send elsewhere (Transpotify, back to the farm): a row's own button or the bar's button fills ONE dialog
 * (`send-elsewhere`) with the stop ids, and the depot field shows only for "Return to farm".
 */
const start = () => {
    const root = document.querySelector('#page-root');

    if (!root) {
        return;
    }

    const send = root.querySelector('form[data-work-dialog] [data-send-stops]')?.closest('form');

    if (send) {
        const ids = send.querySelector('[data-send-stops]');
        const summary = send.querySelector('[data-send-summary]');
        const depotField = send.querySelector('[data-send-depot]');
        const depotSelect = depotField.querySelector('select');
        const hows = [...send.querySelectorAll('[data-send-how]')];

        const syncHow = () => depotField.classList.toggle('hidden', hows.find((radio) => radio.checked)?.value !== 'returned');

        // Fill the dialog with these stops, then open it. Names are written with textContent, never innerHTML.
        const open = (stops, depotId, label) => {
            ids.replaceChildren(...stops.map((id) => {
                const input = document.createElement('input');

                input.type = 'hidden';
                input.name = 'stops[]';
                input.value = id;

                return input;
            }));
            summary.textContent = label;

            if (depotId && [...depotSelect.options].some((option) => option.value === String(depotId))) {
                depotSelect.value = String(depotId);
            }

            syncHow();
            window.dispatchEvent(new CustomEvent('open-modal', { detail: 'send-elsewhere' }));
        };

        hows.forEach((radio) => radio.addEventListener('change', syncHow));
        syncHow();

        root.addEventListener('click', (event) => {
            const one = event.target.closest('[data-send-stop]');
            const many = event.target.closest('[data-send-picked]');
            const group = event.target.closest('[data-send-group]');

            if (one) {
                open([one.dataset.sendStop], one.dataset.depot, one.dataset.name);
            } else if (group) {
                // A trip that was backloaded whole: its header sends every store of it at once.
                open(group.dataset.sendGroup.split(','), group.dataset.depot, group.dataset.name);
            } else if (many && !many.disabled) {
                const boxes = [...root.querySelectorAll('[data-pick]:checked')];

                open(boxes.map((box) => box.value), boxes[0]?.dataset.depot, `${boxes.length} ${boxes.length === 1 ? 'stop' : 'stops'}`);
            }
        });
    }

    const form = root.querySelector('#bulk-assign');
    const toggle = root.querySelector('[data-pick-toggle]');

    if (!form || !toggle) {
        return;
    }

    const picks = [...root.querySelectorAll('[data-pick]')];
    const all = form.querySelector('[data-pick-all]');
    const depotName = form.querySelector('[data-pick-depot]');
    const lists = [...form.querySelectorAll('[data-assign-trips]')];
    const rows = [...form.parentElement.querySelectorAll('li')];
    const onlyDepot = lists.length === 1 ? lists[0].dataset.assignTrips : null;
    let picking = false;

    // The depot being picked from: that of the ticked stores, or the only one there is.
    const depot = () => picks.find((box) => box.checked)?.dataset.depot ?? onlyDepot;
    const ofDepot = (id) => picks.filter((box) => box.dataset.depot === id);

    const count = () => {
        const chosen = picks.filter((box) => box.checked).length;
        const current = depot();
        const mine = ofDepot(current);

        all.disabled = current === null;
        all.checked = chosen > 0 && chosen === mine.length;
        all.indeterminate = chosen > 0 && chosen < mine.length;
        form.querySelector('[data-pick-all-count]').textContent = current === null ? '' : `(${mine.length})`;
        depotName.textContent = mine[0]?.dataset.depotName ?? depotName.dataset.empty;

        lists.forEach((list) => {
            const on = list.dataset.assignTrips === current;

            list.classList.toggle('hidden', !on);
            list.querySelector('select').disabled = !on;
        });

        // While selecting, rows that cannot be ticked now fade.
        rows.forEach((row) => {
            const box = row.querySelector('[data-pick]');
            const out = picking && (!box || (chosen > 0 && box.dataset.depot !== current));

            row.classList.toggle('opacity-50', out);
            row.classList.toggle('pointer-events-none', out);

            if (box) {
                box.disabled = out;
            }
        });

        form.querySelector('[data-pick-count]').textContent = chosen;

        form.querySelector('[data-pick-send]').disabled = chosen === 0;
        form.querySelector('[data-send-picked]').disabled = chosen === 0;

        const trip = form.querySelector('select[name="trip_id"]:not(:disabled)');

        if (trip) {
            form.dataset.confirm = `${chosen} ${chosen === 1 ? 'stop goes' : 'stops go'} on ${trip.selectedOptions[0].text.trim()}.`;
        }
    };

    // Selecting: boxes and the bar show, each row's own Assign goes.
    const show = (on) => {
        picking = on;
        toggle.setAttribute('aria-pressed', String(on));
        root.querySelectorAll('[data-pick-only]').forEach((element) => element.classList.toggle('hidden', !on));
        root.querySelectorAll('[data-browse-only]').forEach((element) => element.classList.toggle('hidden', on));

        if (!on) {
            picks.forEach((box) => { box.checked = false; });
        }

        count();
    };

    toggle.addEventListener('click', () => show(!picking));
    form.querySelector('[data-pick-cancel]').addEventListener('click', () => show(false));
    lists.forEach((list) => list.querySelector('select').addEventListener('change', count));

    picks.forEach((box) => {
        box.addEventListener('change', count);
        // While selecting, a press anywhere on the row ticks it.
        box.closest('li').addEventListener('click', (event) => {
            if (!picking || box.disabled || event.target.closest('label')) {
                return;
            }

            box.checked = !box.checked;
            count();
        });
    });

    all.addEventListener('change', () => {
        ofDepot(depot()).forEach((box) => { box.checked = all.checked; });
        count();
    });

    show(false);
};

// Started by resources/js/ui/soft-nav.js on every visit (see <x-page-module>).
export default start;
