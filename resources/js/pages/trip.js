/**
 * One trip.
 *
 * The signature pad of the Dispatch card: the drawing is sent as a PNG data URL in the form's hidden
 * `signature` field, and the server checks that it really is a PNG. "Full screen" opens a pad that fills the
 * screen; what is drawn there is fitted back into the card's box.
 *
 * The delivery results while the truck is out: "Mark the rest served", the count of each answer, and Close trip,
 * which stays off until every store has an answer (it saves the answers itself).
 *
 * "Go to Dispatch" (the floating bar of a confirmed trip) scrolls to the Dispatch card and hides while it is on screen.
 *
 * The tracking link: "Copy link" puts it on the clipboard.
 *
 * The files of each stop: sent and removed in the background, one request a file, and only that stop's list is
 * drawn again, so answers not saved yet stay on the page. A large picture is made smaller before it is sent, a
 * few files go at once, and each has its own spinner and progress while it does.
 */
import { confirmDialog } from '../ui/confirm-dialog';
import { showToast } from '../ui/toast';

// The server's own words; a file too big for the web server comes back without any.
const reason = (error) => error.response?.data?.errors?.document?.[0]
    ?? (error.response?.status === 413 ? 'The file is larger than this server accepts.' : error.response?.data?.message)
    ?? 'Something went wrong. Try again.';

const redraw = async (box) => {
    const { data } = await window.axios.get(box.dataset.documents);

    box.innerHTML = data;
};

// A phone photo is several MB and takes long to send; at this size a receipt still reads well.
const PICTURE_SIDE = 2000;
const SMALL_ENOUGH = 500 * 1024;
const AT_ONCE = 3;

// The picture at a smaller size, as a JPEG; the file itself when that is no gain or it cannot be read.
const shrink = async (file) => {
    if (!file.type.startsWith('image/') || file.size <= SMALL_ENOUGH) {
        return file;
    }

    try {
        // Turned the way the camera held it, or a portrait photo would arrive on its side.
        const image = await createImageBitmap(file, { imageOrientation: 'from-image' });
        const scale = Math.min(1, PICTURE_SIDE / Math.max(image.width, image.height));
        const canvas = document.createElement('canvas');

        canvas.width = Math.round(image.width * scale);
        canvas.height = Math.round(image.height * scale);

        const pen = canvas.getContext('2d');

        // A JPEG has no see-through: without this a transparent PNG turns black.
        pen.fillStyle = '#fff';
        pen.fillRect(0, 0, canvas.width, canvas.height);
        pen.drawImage(image, 0, 0, canvas.width, canvas.height);
        image.close();

        const small = await new Promise((done) => canvas.toBlob(done, 'image/jpeg', 0.82));

        return small && small.size < file.size
            ? new File([small], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' })
            : file;
    } catch {
        return file;
    }
};

// Stands in the list for a file that is on its way.
const pendingChip = (name) => {
    const chip = document.createElement('span');

    chip.className = 'relative inline-flex min-h-10 max-w-full items-center gap-2 overflow-hidden rounded-xl border border-indigo-200 bg-indigo-50 px-3 text-sm font-medium text-gray-700 motion-safe:animate-pop dark:border-indigo-400/30 dark:bg-indigo-400/10 dark:text-gray-200';
    chip.innerHTML = '<span data-spin aria-hidden="true" class="h-4 w-4 shrink-0 animate-spin rounded-full border-2 border-indigo-600 border-r-transparent dark:border-indigo-300 dark:border-r-transparent"></span>'
        + '<span data-name class="max-w-[12rem] truncate"></span>'
        + '<span data-state class="text-xs tabular-nums text-gray-500 dark:text-gray-400">Waiting</span>'
        + '<span data-bar aria-hidden="true" class="absolute bottom-0 left-0 h-0.5 bg-indigo-600 transition-all duration-200 dark:bg-indigo-300" style="width: 0"></span>';
    chip.querySelector('[data-name]').textContent = name;

    return chip;
};

const send = async (url, file, chip) => {
    const state = chip.querySelector('[data-state]');
    const bar = chip.querySelector('[data-bar]');

    state.textContent = 'Preparing';

    const body = new FormData();

    body.append('document', await shrink(file));
    state.textContent = '0%';

    await window.axios.post(url, body, {
        onUploadProgress: ({ loaded, total }) => {
            const percent = total ? Math.round((loaded / total) * 100) : 0;

            bar.style.width = `${percent}%`;
            state.textContent = percent < 100 ? `${percent}%` : 'Saving';
        },
    });

    chip.querySelector('[data-spin]').remove();
    state.textContent = '✓';
};

const stopDocuments = (list) => {
    list.addEventListener('change', async (event) => {
        const input = event.target.closest('[data-document-input]');

        if (!input?.files.length) {
            return;
        }

        const box = input.closest('[data-documents]');
        const label = input.closest('label');
        const text = label.querySelector('[data-document-label]');
        const max = Number(input.dataset.max);
        const files = [...input.files].slice(0, max);
        const problems = input.files.length > max ? [`Only ${max} more fit on this stop.`] : [];
        const before = new Set([...box.querySelectorAll('[data-file-chip]')].map((chip) => chip.dataset.fileChip));
        const waiting = files.map((file) => ({ file, chip: pendingChip(file.name) }));
        let added = 0;
        let done = 0;

        const count = () => {
            text.textContent = files.length === 1 ? 'Uploading…' : `Uploading ${done} of ${files.length}…`;
        };

        input.disabled = true;
        label.setAttribute('aria-busy', 'true');
        label.querySelector('[data-document-spinner]').hidden = false;
        label.querySelector('[data-document-icon]').setAttribute('hidden', '');
        // Removing draws the list again, which would take the files still on their way off the screen.
        box.querySelectorAll('[data-document-remove]').forEach((button) => { button.disabled = true; });
        label.before(...waiting.map(({ chip }) => chip));
        count();

        const worker = async () => {
            for (let next = waiting.shift(); next; next = waiting.shift()) {
                const { file, chip } = next;

                try {
                    await send(input.dataset.url, file, chip);
                    added += 1;
                } catch (error) {
                    chip.remove();
                    problems.push(`${file.name}: ${reason(error)}`);
                }

                done += 1;
                count();
            }
        };

        await Promise.all(Array.from({ length: Math.min(AT_ONCE, files.length) }, worker));
        await redraw(box).catch(() => problems.push('Reload the page to see the files.'));

        box.querySelectorAll('[data-file-chip]').forEach((chip) => {
            if (!before.has(chip.dataset.fileChip)) {
                chip.classList.add('motion-safe:animate-pop');
            }
        });

        if (added) {
            showToast(added === 1 ? 'File added.' : `${added} files added.`, 'success');
        }

        problems.forEach((problem) => showToast(problem, 'warning'));
    });

    list.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-document-remove]');

        if (!button) {
            return;
        }

        const box = button.closest('[data-documents]');
        const yes = await confirmDialog({
            title: 'Remove this file?',
            text: `${button.dataset.documentName} is deleted for good.`,
            yes: 'Remove',
            no: 'Cancel',
            danger: true,
        });

        if (!yes) {
            return;
        }

        // The button spins (app.css, button[aria-busy]) and its file fades until the list is drawn again.
        button.setAttribute('aria-busy', 'true');
        button.closest('[data-file-chip]').classList.add('opacity-50');

        try {
            const { data } = await window.axios.delete(button.dataset.documentRemove);

            showToast(data.message, 'success');
        } catch (error) {
            showToast(reason(error), 'warning');
        }

        await redraw(box).catch(() => showToast('Reload the page to see the files.', 'warning'));
    });
};

// Room kept around a signature that is fitted into another box.
const EDGE = 12;

// The lines moved to the middle of another canvas at the same shape, at most `most` times their size.
const fit = (lines, canvas, most) => {
    const points = lines.flat();

    if (!points.length) {
        return lines;
    }

    const [left, top, right, bottom] = points.reduce(
        ([l, t, r, b], [x, y]) => [Math.min(l, x), Math.min(t, y), Math.max(r, x), Math.max(b, y)],
        [Infinity, Infinity, -Infinity, -Infinity],
    );
    const scale = Math.min(most, (canvas.width - 2 * EDGE) / Math.max(1, right - left), (canvas.height - 2 * EDGE) / Math.max(1, bottom - top));
    const x = (canvas.width - (right - left) * scale) / 2;
    const y = (canvas.height - (bottom - top) * scale) / 2;

    return lines.map((line) => line.map(([px, py]) => [x + (px - left) * scale, y + (py - top) * scale]));
};

/**
 * The signature is kept as lines, not only as pixels: the small box of the card and the full screen one have
 * other shapes, and the drawing is fitted into whichever is showing. The small one is what is sent.
 */
const signaturePad = (form) => {
    const small = form.querySelector('[data-signature-pad]');
    const large = form.querySelector('[data-signature-large]');
    const full = form.querySelector('[data-signature-full]');
    const field = form.querySelector('input[name="signature"]');
    let lines = [];
    let line = null;
    let shown = small;

    // Setting a canvas's size wipes its pen too, so the pen is set up each time.
    const penOf = (canvas) => {
        const pen = canvas.getContext('2d');

        pen.lineWidth = canvas === small ? 2.5 : 3 * window.devicePixelRatio;
        pen.lineCap = 'round';
        pen.lineJoin = 'round';
        pen.strokeStyle = '#111827';

        return pen;
    };

    const paint = () => {
        const pen = penOf(shown);

        pen.clearRect(0, 0, shown.width, shown.height);
        lines.forEach((points) => {
            pen.beginPath();
            points.forEach((point, index) => (index ? pen.lineTo(...point) : pen.moveTo(...point)));
            pen.stroke();
        });
    };

    // A canvas is shown at another size than it is drawn at.
    const point = (event) => {
        const box = shown.getBoundingClientRect();

        return [(event.clientX - box.left) * (shown.width / box.width), (event.clientY - box.top) * (shown.height / box.height)];
    };

    [small, large].forEach((canvas) => {
        canvas.addEventListener('pointerdown', (event) => {
            // A second finger or a resting palm does not join the line.
            if (!event.isPrimary) {
                return;
            }

            canvas.setPointerCapture(event.pointerId);
            line = [point(event)];
            lines.push(line);
        });

        canvas.addEventListener('pointermove', (event) => {
            if (!line || !event.isPrimary) {
                return;
            }

            const pen = penOf(canvas);
            const next = point(event);

            pen.beginPath();
            pen.moveTo(...line[line.length - 1]);
            pen.lineTo(...next);
            pen.stroke();
            line.push(next);
        });

        ['pointerup', 'pointercancel'].forEach((name) => canvas.addEventListener(name, () => { line = null; }));
    });

    // The full screen canvas has one drawn pixel for one screen pixel, whatever way the phone is held.
    new ResizeObserver(() => {
        const width = Math.round(large.clientWidth * window.devicePixelRatio);
        const height = Math.round(large.clientHeight * window.devicePixelRatio);

        // No size while the dialog is closed.
        if (!full.open || !width || !height || (large.width === width && large.height === height && shown === large)) {
            return;
        }

        const most = shown === small ? Math.min(width / small.width, height / small.height) : 1;

        large.width = width;
        large.height = height;
        shown = large;
        line = null;
        lines = fit(lines, large, most);
        paint();
    }).observe(large);

    form.querySelector('[data-signature-expand]').addEventListener('click', () => full.showModal());
    form.querySelector('[data-signature-done]').addEventListener('click', () => full.close());

    // Done, Esc and the phone's Back all end here.
    full.addEventListener('close', () => {
        shown = small;
        line = null;
        lines = fit(lines, small, 1);
        paint();
    });

    form.querySelectorAll('[data-signature-clear]').forEach((button) => button.addEventListener('click', () => {
        lines = [];
        line = null;
        paint();
    }));

    form.addEventListener('submit', (event) => {
        // A tap alone is not a signature.
        if (!lines.some((points) => points.length > 1)) {
            event.preventDefault();
            showToast(form.dataset.unsigned, 'warning');

            return;
        }

        field.value = small.toDataURL('image/png');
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
        // A trip the driver has not started cannot be closed, whatever the answers say (the server refuses it too).
        const locked = close.hasAttribute('data-needs-start');

        close.disabled = waiting > 0 || locked;
        close.dataset.confirm = say(close.dataset.template);
        note.textContent = locked
            ? note.dataset.needsStart
            : say(waiting ? note.dataset.waiting : note.dataset.ready + (backload ? ' ' + note.dataset.back : ''));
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

// Without https there is no clipboard: the link is then left selected, to be copied by hand.
const shareLink = (button) => {
    const field = button.closest('section').querySelector('[data-share-url]');

    button.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(field.value);
            showToast('Link copied.', 'success');
        } catch {
            field.select();
            showToast('Copy the selected link by hand.', 'warning');
        }
    });
};

// "Go to Dispatch" on the floating bar of a confirmed trip: scrolls to the Dispatch card, and the bar steps aside
// while that card is on screen. The observer ends by itself once the page is left (the card is no longer connected).
const dispatchJump = (button) => {
    const card = document.querySelector('#page-root [data-dispatch-card]');
    const bar = button.closest('[data-action-bar]');

    if (!card) {
        return;
    }

    button.addEventListener('click', () => {
        const calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        card.scrollIntoView({ behavior: calm ? 'auto' : 'smooth', block: 'start' });
    });

    if (bar && 'IntersectionObserver' in window) {
        const observer = new IntersectionObserver(([entry]) => {
            if (!card.isConnected) {
                observer.disconnect();

                return;
            }

            bar.hidden = entry.isIntersecting;
        }, { threshold: 0.25 });

        observer.observe(card);
    }
};

const start = () => {
    const copy = document.querySelector('#page-root [data-share-copy]');
    const form = document.querySelector('#page-root [data-signature-form]');
    const bar = document.querySelector('#page-root [data-results]');
    const stops = document.querySelector('#page-root [data-stops]');
    const jump = document.querySelector('#page-root [data-dispatch-jump]');

    if (copy) {
        shareLink(copy);
    }

    if (stops) {
        stopDocuments(stops);
    }

    if (form) {
        signaturePad(form);
    }

    if (bar) {
        deliveryResults(bar);
    }

    if (jump) {
        dispatchJump(jump);
    }
};

export default start;
