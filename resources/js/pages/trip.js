/**
 * One trip.
 *
 * The signature pad of the Dispatch card: the drawing is sent as a PNG data URL in the form's hidden
 * `signature` field, and the server checks that it really is a PNG.
 *
 * The delivery results while the truck is out: "Mark the rest served", the count of each answer, and Close trip,
 * which stays off until every store has an answer (it saves the answers itself).
 */
import { showToast } from '../ui/toast';

const signaturePad = (form) => {
    const canvas = form.querySelector('canvas');
    const field = form.querySelector('input[name="signature"]');
    const clear = form.querySelector('[data-signature-clear]');
    const pen = canvas.getContext('2d');
    let drawing = false;
    let signed = false;

    pen.lineWidth = 2.5;
    pen.lineCap = 'round';
    pen.strokeStyle = '#111827';

    // The canvas is drawn at 600x180 but shown at the width of the screen.
    const point = (event) => {
        const box = canvas.getBoundingClientRect();

        return [(event.clientX - box.left) * (canvas.width / box.width), (event.clientY - box.top) * (canvas.height / box.height)];
    };

    canvas.addEventListener('pointerdown', (event) => {
        drawing = true;
        canvas.setPointerCapture(event.pointerId);
        pen.beginPath();
        pen.moveTo(...point(event));
    });

    canvas.addEventListener('pointermove', (event) => {
        if (!drawing) {
            return;
        }

        pen.lineTo(...point(event));
        pen.stroke();
        signed = true;
    });

    ['pointerup', 'pointercancel'].forEach((name) => canvas.addEventListener(name, () => { drawing = false; }));

    clear.addEventListener('click', () => {
        pen.clearRect(0, 0, canvas.width, canvas.height);
        signed = false;
    });

    form.addEventListener('submit', (event) => {
        if (!signed) {
            event.preventDefault();
            showToast(form.dataset.unsigned, 'warning');

            return;
        }

        field.value = canvas.toDataURL('image/png');
    });
};

const deliveryResults = (bar) => {
    const page = bar.closest('#page-root');
    const radios = [...page.querySelectorAll('input[type="radio"][form="results-form"]')];
    const counts = bar.querySelector('[data-counts]');
    const all = bar.querySelector('[data-all-served]');
    const allBox = bar.querySelector('[data-all-box]');
    const close = page.querySelector('[data-close-trip]');
    const note = page.querySelector('[data-close-note]');
    const total = new Set(radios.map((radio) => radio.name)).size;

    const changed = () => {
        const chosen = radios.filter((radio) => radio.checked);
        const served = chosen.filter((radio) => radio.value === 'served').length;
        const backload = chosen.length - served;
        const waiting = total - chosen.length;
        const say = (text) => text.replace(':served', served).replace(':backload', backload).replace(':waiting', waiting);

        counts.textContent = say(counts.dataset.text);
        allBox.hidden = waiting === 0;
        close.disabled = waiting > 0;
        close.dataset.confirm = say(close.dataset.template);
        note.textContent = say(waiting ? note.dataset.waiting : note.dataset.ready + (backload ? ' ' + note.dataset.back : ''));
    };

    radios.forEach((radio) => radio.addEventListener('change', changed));

    // Enter in a note would press the first button of the form, which closes the trip.
    page.querySelectorAll('input[type="text"][form="results-form"]').forEach((input) => input.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
        }
    }));

    all.addEventListener('click', () => {
        // Only stores with no answer yet: a Backload already marked stays.
        const marked = new Set(radios.filter((radio) => radio.checked).map((radio) => radio.name));

        radios.filter((radio) => radio.value === 'served' && !marked.has(radio.name))
            .forEach((radio) => { radio.checked = true; });
        changed();
    });
};

const start = () => {
    const form = document.querySelector('#page-root [data-signature-form]');
    const bar = document.querySelector('#page-root [data-results]');

    if (form) {
        signaturePad(form);
    }

    if (bar) {
        deliveryResults(bar);
    }
};

export default start;
