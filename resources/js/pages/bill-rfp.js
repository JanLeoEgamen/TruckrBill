/**
 * Bills -> RFP numbers: the numbers of many bills typed into one table, then saved together.
 *
 * "Fill in sequence" numbers the shown rows from one first number (…-001, -002, …). A column copied from a
 * spreadsheet fills down from the box it is pasted in, Enter goes to the next box,
 * and the confirm dialog (data-confirm, ui/work.js) says how many bills will move on.
 */
import { showToast } from '../ui/toast';

const start = () => {
    const root = document.querySelector('#page-root #bill-rfp');

    if (!root) {
        return;
    }

    const form = root.querySelector('[data-rfp-form]');
    const rows = [...form.querySelectorAll('[data-row]')];
    const search = root.querySelector('[data-rfp-search]');
    const box = (row) => row.querySelector('input');
    // Only what is on screen: a row hidden by a search is not filled behind your back.
    const shown = () => rows.filter((row) => !row.classList.contains('hidden')).map(box);

    const count = () => {
        const typed = rows.filter((row) => box(row).value.trim() !== '');
        const moving = typed.filter((row) => row.dataset.statusKey === 'for_process').length;

        rows.forEach((row) => { row.dataset.dirty = String(typed.includes(row)); });
        root.querySelector('[data-rfp-count]').textContent = typed.length;
        form.dataset.confirm = `${typed.length} ${typed.length === 1 ? 'bill gets its' : 'bills get their'} RFP number.`
            + (moving ? ` ${moving} of them ${moving === 1 ? 'moves' : 'move'} to For release.` : '');

        return typed.length;
    };

    search.addEventListener('input', () => {
        const needle = search.value.trim().toLowerCase();

        rows.forEach((row) => row.classList.toggle('hidden', !row.dataset.find.includes(needle)));
        root.querySelector('[data-rfp-empty]').classList.toggle('hidden', shown().length > 0);
    });

    form.addEventListener('input', count);

    const firstNumber = root.querySelector('[data-rfp-start]');

    // The digits at the end count up and keep their zeros; whatever is before them stays.
    const fill = () => {
        const [, prefix, digits] = firstNumber.value.trim().match(/^(.*?)(\d+)$/) ?? [];

        if (digits === undefined) {
            showToast('Type the first number. It must end in digits, like RFP-001.', 'warning');
            firstNumber.focus();

            return;
        }

        shown().forEach((input, i) => {
            input.value = prefix + String(BigInt(digits) + BigInt(i)).padStart(digits.length, '0');
            input.dispatchEvent(new Event('input', { bubbles: true }));
        });
    };

    root.querySelector('[data-rfp-fill]').addEventListener('click', fill);
    firstNumber.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            fill();
        }
    });

    form.addEventListener('paste', (event) => {
        const lines = event.clipboardData.getData('text').replace(/[\r\n]+$/, '').split(/\r\n|\r|\n/);

        if (event.target.tagName !== 'INPUT' || lines.length < 2) {
            return;
        }

        event.preventDefault();

        const boxes = shown();
        const first = boxes.indexOf(event.target);

        // An empty cell leaves its box alone, so the rows below stay beside their own bill.
        boxes.slice(first, first + lines.length).forEach((input, i) => {
            const value = lines[i].split('\t')[0].trim().slice(0, input.maxLength);

            if (value) {
                input.value = value;
                input.dispatchEvent(new Event('input', { bubbles: true }));
            }
        });
    });

    form.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter' || event.target.tagName !== 'INPUT') {
            return;
        }

        const boxes = shown();
        const next = boxes[boxes.indexOf(event.target) + 1];

        // On the last box Enter saves, as usual.
        if (next) {
            event.preventDefault();
            next.focus();
        }
    });

    // The form hears it before `document`, so with nothing typed no question is asked.
    form.addEventListener('submit', (event) => {
        if (!count()) {
            event.preventDefault();
            showToast('Type at least one RFP number.', 'warning');
        }
    });

    count();
};

// Started by resources/js/ui/soft-nav.js on every visit (see <x-page-module>).
export default start;
