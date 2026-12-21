/**
 * Upload schedule -> Check the rows: fix the preview in the table instead of editing the CSV and sending it again.
 *
 * Type into a cell, or tick rows and set the same value on all of them (*Apply to ticked*), or take the ticked
 * rows out (*Remove ticked*, undone with *Undo* until saved). Nothing is sent until *Save changes*: then only the
 * changed rows are posted (a schedule has far more fields than PHP reads in one request), the server rewrites the
 * preview, runs the check again and the page is drawn with the new result. Nothing becomes a trip here: that is
 * still *Submit and tell truckers*.
 */
import { showToast } from '../ui/toast';
import { forgetChanges } from '../ui/unsaved-guard';

const start = () => {
    const root = document.querySelector('#schedule-edit');
    const form = root?.querySelector('#schedule-edit-form');

    if (!form) {
        return;
    }

    const rows = [...form.querySelectorAll('[data-row]')];
    const tickAll = root.querySelector('#edit-tick-all');
    const save = root.querySelector('#edit-save');
    const discard = root.querySelector('#edit-discard');

    const fields = (row) => [...row.querySelectorAll('[data-field]')];
    const tick = (row) => row.querySelector('[data-tick]');
    const mark = (row) => row.querySelector('[data-remove]');
    const removed = (row) => mark(row).checked;
    // A row a filter button hides is not part of "ticked" or "all".
    const shown = (row) => !row.hidden;
    const edited = (row) => fields(row).some((input) => input.value.trim() !== input.defaultValue.trim());
    const changed = (row) => removed(row) || edited(row);

    const count = () => {
        rows.forEach((row) => {
            row.dataset.removed = String(removed(row));
            row.dataset.dirty = String(edited(row) && !removed(row));
            row.querySelector('[data-when-kept]').hidden = removed(row);
            row.querySelector('[data-when-removed]').hidden = !removed(row);
        });

        const some = rows.filter(changed).length;

        root.querySelector('#edit-changed').textContent = some;
        root.querySelector('#edit-ticked').textContent = rows.filter((row) => shown(row) && tick(row).checked).length;
        save.disabled = some === 0;
        discard.disabled = some === 0;
    };

    // The form notes its values on the first touch (ui/unsaved-guard.js); a button outside it has to touch it.
    const touch = () => form.dispatchEvent(new Event('focusin', { bubbles: true }));

    const ticked = () => rows.filter((row) => shown(row) && tick(row).checked && !removed(row));

    form.addEventListener('input', count);

    tickAll.addEventListener('change', () => {
        rows.filter(shown).forEach((row) => { tick(row).checked = tickAll.checked; });
        count();
    });

    // `tick` boxes have no name, so the unsaved-changes note never sees them: count by hand.
    form.addEventListener('change', (event) => {
        if (event.target.matches('[data-tick]')) {
            count();
        }
    });

    // The filter buttons (ui/work.js) hide rows after this runs: look again once they have.
    root.querySelectorAll('[data-row-filter]').forEach((button) => button.addEventListener('click', () => {
        setTimeout(() => {
            rows.forEach((row) => { tick(row).checked = false; });
            tickAll.checked = false;
            count();
        }, 0);
    }));

    root.querySelector('#edit-apply').addEventListener('click', () => {
        const chosen = ticked();
        const values = [...root.querySelectorAll('[data-bulk]')]
            .map((input) => [input.dataset.bulk, input.value.trim()])
            .filter(([, value]) => value !== '');

        if (!chosen.length || !values.length) {
            showToast('Tick some rows, then fill in what to set on them.', 'warning');

            return;
        }

        touch();

        chosen.forEach((row) => {
            values.forEach(([name, value]) => { row.querySelector(`[data-field="${name}"]`).value = value; });
        });

        count();
        showToast(`${chosen.length} ${chosen.length === 1 ? 'row is' : 'rows are'} set. Press Save changes to check them.`);
    });

    root.querySelector('#edit-remove').addEventListener('click', () => {
        const chosen = ticked();

        if (!chosen.length) {
            showToast('Tick the rows to remove first.', 'warning');

            return;
        }

        touch();

        chosen.forEach((row) => {
            mark(row).checked = true;
            tick(row).checked = false;
        });

        tickAll.checked = false;
        count();
    });

    form.addEventListener('click', (event) => {
        const undo = event.target.closest?.('[data-undo]');

        if (undo) {
            mark(undo.closest('[data-row]')).checked = false;
            count();
        }
    });

    discard.addEventListener('click', () => {
        form.reset();
        tickAll.checked = false;
        count();
        forgetChanges(form);
    });

    form.addEventListener('submit', (event) => {
        const sending = rows.filter((row) => edited(row) && !removed(row));

        if (!rows.some(changed)) {
            event.preventDefault();
            showToast('Nothing has changed.', 'warning');

            return;
        }

        // Only the changed rows travel: an untouched row (or one that is going away) keeps its boxes out of the
        // request. Back on at once: the form data is read while this very event is still being handled.
        const idle = rows.filter((row) => !sending.includes(row)).flatMap(fields).filter((input) => !input.disabled);

        idle.forEach((input) => { input.disabled = true; });
        setTimeout(() => idle.forEach((input) => { input.disabled = false; }), 0);
    });

    // Saving as a draft or submitting would use the file as it was stored, and drop what is typed here.
    // Capture phase: before ui/work.js asks "Submit the schedule?".
    document.querySelectorAll('#page-root form[data-after-edits]').forEach((other) => other.addEventListener('submit', (event) => {
        if (rows.some(changed)) {
            event.preventDefault();
            event.stopPropagation();
            showToast('Save or discard your changes to the rows first.', 'warning');
        }
    }, true));

    count();
};

// Started by resources/js/ui/soft-nav.js on every visit (see <x-page-module>); what start() adds to
// document / window is removed when the page is left.
export default start;
