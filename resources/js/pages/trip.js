/**
 * One trip.
 *
 * The signature pad of the Dispatch card: the drawing is sent as a PNG data URL in the form's hidden
 * `signature` field, and the server checks that it really is a PNG. "Full screen" opens a pad that fills the
 * screen; what is drawn there is fitted back into the card's box.
 *
 * The delivery results while the truck is out: "Mark the rest served", the count of each answer, and Close trip,
 * which stays off until every store has an answer and every Served store has a file (it saves the answers itself).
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
import { setDropFiles } from '../ui/work';
import { shrink } from '../ui/shrink-image';
import { suggestStores } from '../ui/store-suggest';

// The server's own words; a file too big for the web server comes back without any.
const reason = (error) => error.response?.data?.errors?.document?.[0]
    ?? (error.response?.status === 413 ? 'The file is larger than this server accepts.' : error.response?.data?.message)
    ?? 'Something went wrong. Try again.';

const redraw = async (box) => {
    const { data } = await window.axios.get(box.dataset.documents);

    box.innerHTML = data;
    // Close trip waits for a file on every Served store; the results bar listens for this.
    box.dispatchEvent(new CustomEvent('stop-files', { bubbles: true }));
};

const AT_ONCE = 3;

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

// `typeId` = what the file is (a file type of the store's sale type, System Configuration → Stop files); none = any file.
const send = async (url, file, chip, typeId = null) => {
    const state = chip.querySelector('[data-state]');
    const bar = chip.querySelector('[data-bar]');

    state.textContent = 'Preparing';

    const body = new FormData();

    body.append('document', await shrink(file));

    if (typeId) {
        body.append('file_type_id', typeId);
    }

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
                    await send(input.dataset.url, file, chip, input.dataset.type);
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

// The window of a store's answer: Served (the proof file is required), Backload, or editing a store already answered.
// The files are sent from here (the store is only marked once they are saved); the note is typed here. Resolves
// { note } when the person confirms, null on Cancel. `box` is the store's [data-documents] (its file list).
const askResult = (dialog, { mode, edit, store, box, note }) => new Promise((resolve) => {
    // The shared file box (<x-work.dropzone>, ui/work.js) holds the chosen files and draws their thumbnails.
    const drop = dialog.querySelector('[data-serve-drop]');
    const input = drop.querySelector('input[type="file"]');
    const progress = dialog.querySelector('[data-serve-progress]');
    const error = dialog.querySelector('[data-serve-error]');
    const existing = dialog.querySelector('[data-serve-existing]');
    const existingBox = dialog.querySelector('[data-serve-existing-box]');
    const existingList = dialog.querySelector('[data-serve-existing-list]');
    const upload = dialog.querySelector('[data-serve-upload]');
    const noteInput = dialog.querySelector('[data-serve-note]');
    const noteLabel = dialog.querySelector('[data-serve-note-label]');
    const yes = dialog.querySelector('[data-serve-yes]');
    const cancels = [...dialog.querySelectorAll('[data-serve-cancel]')];
    const key = (edit ? 'edit' : mode).replace(/^./, (letter) => letter.toUpperCase());
    const uploader = () => box?.querySelector('[data-document-input]') ?? null;
    // A store whose sale type asks for named files gets one card per kind in this window (Delivery receipt 1 of 2): the
    // files already saved, an example, and its own add button. Files picked here wait in `picked` (kind id => files) until
    // the store is confirmed, and a served store needs every kind in full.
    const typesBox = dialog.querySelector('[data-serve-types]');
    const slotList = dialog.querySelector('[data-serve-slots]');
    const fileOf = (chip) => ({
        url: chip.dataset.fileChip,
        name: chip.querySelector('a')?.title ?? '',
        remove: chip.querySelector('[data-document-remove]')?.dataset.documentRemove ?? null,
    });
    const slots = () => [...(box?.querySelectorAll('[data-doc-type]') ?? [])].map((slot) => ({
        id: slot.dataset.docType,
        name: slot.dataset.typeName,
        need: Number(slot.dataset.need),
        have: Number(slot.dataset.have),
        example: slot.dataset.example,
        files: [...slot.querySelectorAll('[data-file-chip]')].map(fileOf),
    }));
    // Files saved before the kinds were set, or as a kind that was removed.
    const others = () => [...(box?.querySelectorAll('[data-file-chip]') ?? [])].filter((chip) => !chip.closest('[data-doc-type]')).map(fileOf);
    // A cancelled store takes any file (a photo of the closed shop, a letter), not the named ones: those are the proof of a delivery.
    const typed = mode !== 'cancelled' && slots().length > 0;
    const slotsBox = () => box?.querySelector('[data-doc-slots]') ?? null;
    // Room for files of no kind: the store's own count when it has named files, else the one input's limit.
    const plainRoom = () => (slotsBox() ? Number(slotsBox().dataset.otherRoom) : Number(uploader()?.dataset.max ?? 0));
    const picked = new Map();
    const pickedOf = (id) => picked.get(id) ?? [];    const stored = () => box?.querySelectorAll('[data-file-chip]').length ?? 0;
    // What is chosen now: the box's own files, so a thumbnail's remove button needs nothing from here.
    const chosen = () => (typed ? [...picked.values()].flat() : [...input.files]);
    let busy = false;
    let answer = null;
    let confirming = null; // the stored file whose Remove is being confirmed, inside the window

    dialog.querySelector('[data-serve-title]').textContent = dialog.dataset['title' + (edit ? 'Edit' : key)];
    dialog.querySelector('[data-serve-text]').textContent = (typed && key === 'Served' ? dialog.dataset.textTyped : dialog.dataset['text' + key]).replace(':store', store);
    dialog.querySelector('[data-serve-store]').textContent = store;
    noteInput.value = note;
    // A cancelled store must say why: the note is all the record has of it. Files are welcome there, never required.
    const needsNote = mode === 'cancelled' && !edit;

    noteLabel.textContent = needsNote ? noteLabel.dataset.required : noteLabel.dataset.optional;

    // The files already on the store, read from its (hidden) list on the page, which is drawn again after every change.
    const storedFiles = () => [...(box?.querySelectorAll('[data-file-chip]') ?? [])].map(fileOf);

    const small = (label, className, onClick) => {
        const button = document.createElement('button');

        button.type = 'button';
        button.textContent = label;
        button.disabled = busy;
        button.className = 'shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold transition disabled:opacity-40 ' + className;
        button.addEventListener('click', onClick);

        return button;
    };

    // A file already saved: opens in a new tab; Remove asks again right here (a page dialog would sit under this window).
    const storedRow = (file) => {
        const row = document.createElement('li');
        const link = document.createElement('a');
        const kind = document.createElement('span');
        const name = document.createElement('span');

        row.className = 'flex items-center justify-between gap-2 rounded-lg border border-gray-200 bg-gray-50 px-3 py-1.5 text-sm dark:border-gray-600 dark:bg-gray-700';
        link.href = file.url;
        link.target = '_blank';
        link.rel = 'noopener';
        link.dataset.softNav = 'off';
        link.className = 'flex min-w-0 items-center gap-2 font-medium text-gray-700 hover:underline dark:text-gray-200';
        kind.className = 'text-xs font-bold uppercase text-gray-400';
        kind.textContent = file.name.split('.').pop().slice(0, 4);
        name.className = 'truncate';
        name.textContent = file.name;
        link.append(kind, name);
        row.append(link);

        if (file.remove && confirming === file.url) {
            const ask = document.createElement('span');

            ask.className = 'shrink-0 text-xs font-medium text-red-700 dark:text-red-300';
            ask.textContent = 'Delete for good?';
            row.append(ask, small('Delete', 'bg-red-600 text-white hover:bg-red-700', () => removeStored(file)),
                small('Keep', 'border border-gray-200 text-gray-700 hover:bg-gray-100 dark:border-gray-500 dark:text-gray-200 dark:hover:bg-gray-600', () => {
                    confirming = null;
                    paint();
                }));
        } else {
            const actions = document.createElement('span');

            actions.className = 'flex shrink-0 items-center gap-0.5';
            // View opens it in a new tab (a picture over this window would sit under it); Download saves it.
            actions.append(
                iconLink(file.url, 'View ' + file.name, false, '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>'),
                iconLink(file.url + (file.url.includes('?') ? '&' : '?') + 'download=1', 'Download ' + file.name, true, '<path d="M12 4v12m0 0 5-5m-5 5-5-5M4 20h16"/>'),
            );

            if (file.remove) {
                const cross = small('✕', 'text-gray-500 hover:bg-red-50 hover:text-red-700 dark:text-gray-300', () => {
                    confirming = file.url;
                    paint();
                });

                cross.setAttribute('aria-label', 'Remove ' + file.name);
                actions.append(cross);
            }

            row.append(actions);
        }

        return row;
    };

    // A round icon that opens or saves a stored file. The label is its name for a screen reader and its tooltip.
    const iconLink = (href, label, download, paths) => {
        const anchor = document.createElement('a');

        anchor.href = href;
        anchor.title = label;
        anchor.setAttribute('aria-label', label);
        anchor.dataset.softNav = 'off';

        if (download) {
            anchor.setAttribute('download', '');
        } else {
            anchor.target = '_blank';
            anchor.rel = 'noopener';
        }

        anchor.className = 'flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-gray-500 transition hover:bg-gray-200 hover:text-gray-900 focus:outline-none focus:ring-4 focus:ring-indigo-200 dark:text-gray-300 dark:hover:bg-gray-600 dark:hover:text-white';
        anchor.innerHTML = '<svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + paths + '</svg>';

        return anchor;
    };

    const removeStored = async (file) => {
        busy = true;
        error.hidden = true;
        paint();

        try {
            await window.axios.delete(file.remove);
            await redraw(box);
        } catch (failure) {
            error.textContent = reason(failure);
            error.hidden = false;
        }

        confirming = null;
        busy = false;
        paint();
    };

    const eye = '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>';

    // Files picked for a kind: kept up to what the kind still takes, the rest said out loud.
    const pickFor = (kind, files) => {
        const room = kind.need - kind.have - pickedOf(kind.id).length;

        picked.set(kind.id, [...pickedOf(kind.id), ...files.slice(0, Math.max(0, room))]);
        error.hidden = files.length <= room;

        if (files.length > room) {
            error.textContent = room <= 0 ? kind.name + ' is full.' : 'Only ' + room + ' more fit for ' + kind.name + ', so the rest were left out.';
        }

        paint();
    };

    // A file picked but not saved yet: it goes up when the store is confirmed. The cross takes it back out.
    const queuedRow = (kind, file) => {
        const row = document.createElement('li');
        const name = document.createElement('span');
        const state = document.createElement('span');

        row.className = 'flex items-center justify-between gap-2 rounded-lg border border-dashed border-indigo-300 bg-indigo-50 px-3 py-1.5 text-sm dark:border-indigo-400/40 dark:bg-indigo-400/10';
        name.className = 'min-w-0 flex-1 truncate font-medium text-gray-700 dark:text-gray-200';
        name.textContent = file.name;
        state.className = 'shrink-0 text-xs font-semibold text-indigo-700 dark:text-indigo-300';
        state.textContent = 'Ready to save';
        row.append(name, state, small('✕', 'text-gray-500 hover:bg-red-50 hover:text-red-700 dark:text-gray-300', () => {
            picked.set(kind.id, pickedOf(kind.id).filter((other) => other !== file));
            error.hidden = true;
            paint();
        }));
        row.lastChild.setAttribute('aria-label', 'Take out ' + file.name);

        return row;
    };

    // The big "Add" button of a kind that is not full. The input covers it, so a press (or a drop) opens the file choice.
    const addButton = (kind, room) => {
        const label = document.createElement('label');
        const text = document.createElement('span');
        const field = document.createElement('input');

        label.className = 'relative mt-2 flex min-h-11 cursor-pointer items-center justify-center gap-2 rounded-xl border-2 border-dashed border-gray-300 px-3 text-sm font-semibold text-gray-700 transition focus-within:ring-4 focus-within:ring-indigo-200 hover:border-indigo-400 hover:bg-indigo-50/50 dark:border-gray-600 dark:text-gray-200';
        label.innerHTML = '<svg class="h-5 w-5 text-indigo-600 dark:text-indigo-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 16V4m0 0L7 9m5-5 5 5M4 16v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/></svg>';
        text.textContent = room === 1 ? 'Add ' + kind.name.toLowerCase() : 'Add ' + kind.name.toLowerCase() + ' (' + room + ' more)';
        field.type = 'file';
        field.accept = 'image/jpeg,image/png,image/webp,application/pdf';
        field.multiple = room > 1;
        field.setAttribute('aria-label', text.textContent);
        field.className = 'absolute inset-0 h-full w-full cursor-pointer opacity-0';
        field.addEventListener('change', () => pickFor(kind, [...field.files]));
        label.append(text, field);

        return label;
    };

    // One kind of file: its name, how many are there (saved and waiting) of how many are needed, an example, and its files.
    const typeCard = (kind, canAdd) => {
        const card = document.createElement('section');
        const head = document.createElement('div');
        const name = document.createElement('h4');
        const count = document.createElement('span');
        const files = document.createElement('ul');
        const queued = pickedOf(kind.id);
        const have = kind.have + queued.length;
        const full = have >= kind.need;

        card.className = 'rounded-xl border p-3 ' + (full ? 'border-emerald-300 dark:border-emerald-400/40' : 'border-gray-200 dark:border-gray-600');
        head.className = 'mb-2 flex flex-wrap items-center gap-2';
        name.className = 'min-w-0 flex-1 text-sm font-semibold text-gray-900 dark:text-white';
        name.textContent = kind.name;
        count.className = 'rounded-full border px-2 py-0.5 text-xs font-semibold tabular-nums ' + (full
            ? 'border-emerald-300 bg-emerald-50 text-emerald-800 dark:border-emerald-400/40 dark:bg-emerald-400/10 dark:text-emerald-200'
            : 'border-amber-300 bg-amber-50 text-amber-800 dark:border-amber-400/40 dark:bg-amber-400/10 dark:text-amber-200');
        count.textContent = full ? have + ' of ' + kind.need + ' ✓' : have + ' of ' + kind.need;
        head.append(name, count);

        if (kind.example) {
            const link = document.createElement('a');

            link.href = kind.example;
            link.target = '_blank';
            link.rel = 'noopener';
            link.dataset.softNav = 'off';
            link.className = 'inline-flex w-full items-center gap-1.5 text-xs font-semibold text-indigo-600 hover:underline dark:text-indigo-400';
            link.innerHTML = '<svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + eye + '</svg><span>See what this looks like</span>';
            head.append(link);
        }

        files.className = 'space-y-1.5 empty:hidden';
        files.append(...kind.files.map(storedRow), ...queued.map((file) => queuedRow(kind, file)));
        card.append(head, files);

        if (canAdd && !full) {
            card.append(addButton(kind, kind.need - have));
        }

        return card;
    };

    const paint = () => {
        const count = stored();
        const list = storedFiles();
        const kinds = slots();
        const room = plainRoom();
        // A person who cannot add files has no upload here: the server still checks the file when the trip closes.
        const canAdd = slotsBox() ? slotsBox().dataset.canUpload === '1' : (uploader() !== null || count > 0);

        // A backload takes no file: its window is only the note.
        upload.hidden = mode === 'backload' || (!typed && !canAdd);
        typesBox.hidden = !typed;

        if (typed) {
            const rest = others();

            slotList.replaceChildren(...kinds.map((kind) => typeCard(kind, canAdd && !busy)));

            if (rest.length) {
                const card = document.createElement('section');
                const title = document.createElement('h4');
                const files = document.createElement('ul');

                card.className = 'rounded-xl border border-dashed border-gray-300 p-3 dark:border-gray-600';
                title.className = 'mb-2 text-sm font-semibold text-gray-700 dark:text-gray-200';
                title.textContent = 'Other files';
                files.className = 'space-y-1.5';
                files.append(...rest.map(storedRow));
                card.append(title, files);
                slotList.append(card);
            }

            slotList.inert = busy;
        }

        existingBox.hidden = typed || count === 0;
        existing.textContent = count === 1 ? existing.dataset.one : existing.dataset.many.replace(':count', count);
        existingList.replaceChildren(...list.map(storedRow));
        drop.querySelector('[data-drop-group]').dataset.dropMax = String(Math.max(1, room));
        // Nothing more fits when the store is full (the box would read a limit of 0 as "no limit", so it goes).
        drop.hidden = typed || room === 0;
        drop.inert = busy;
        // A served store needs a file: one chosen now, or one already on it; with named files, every kind in full. A backload needs none.
        const proven = typed ? edit || kinds.every((kind) => kind.have + pickedOf(kind.id).length >= kind.need) : chosen().length > 0 || count > 0;

        yes.disabled = busy || (mode === 'served' && canAdd && !proven) || (needsNote && noteInput.value.trim() === '');
        yes.textContent = busy ? yes.dataset.sending : dialog.dataset['yes' + key];
        input.disabled = busy || room === 0;
        noteInput.disabled = busy;
        cancels.forEach((button) => { button.disabled = busy; });
    };

    // The box has already taken the change (a pick cut to the room there is, or a removed thumbnail): the button and the error follow.
    const onPick = () => {
        error.hidden = true;
        paint();
    };

    const onYes = async () => {
        error.hidden = true;

        // Each file with the kind it was picked for (none for a store with no named files).
        const entries = typed
            ? [...picked].flatMap(([id, list]) => list.map((file) => ({ file, id })))
            : chosen().map((file) => ({ file, id: null }));

        if (entries.length) {
            busy = true;
            paint();

            const waiting = entries.map((entry) => ({ ...entry, chip: pendingChip(entry.file.name) }));
            const failed = [];
            const problems = [];

            progress.replaceChildren(...waiting.map(({ chip }) => chip));

            const worker = async () => {
                for (let next = waiting.shift(); next; next = waiting.shift()) {
                    try {
                        await send(box.dataset.documents, next.file, next.chip, next.id);
                    } catch (failure) {
                        next.chip.remove();
                        failed.push(next);
                        problems.push(next.file.name + ': ' + reason(failure));
                    }
                }
            };

            await Promise.all(Array.from({ length: Math.min(AT_ONCE, entries.length) }, worker));
            await redraw(box).catch(() => problems.push('Reload the page to see the files.'));
            progress.replaceChildren();
            // Only what did not get through stays, to try again.
            picked.clear();
            failed.forEach(({ file, id }) => picked.set(id, [...pickedOf(id), file]));
            setDropFiles(input, typed ? [] : failed.map(({ file }) => file));
            busy = false;

            if (problems.length) {
                error.textContent = problems.join(' ');
                error.hidden = false;
                paint();

                return;
            }
        }

        answer = { note: noteInput.value.trim() };
        dialog.close();
    };
    const onCancel = () => {
        if (!busy) {
            dialog.close();
        }
    };

    // Esc while files are on their way would leave them half sent.
    const onEsc = (event) => {
        if (busy) {
            event.preventDefault();
        }
    };

    // The button wakes up once a cancelled store has its reason.
    const onNote = () => paint();

    // Enter in the note confirms, like the button, when the button is on (it never reaches the page's form).
    const onEnter = (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();

            if (!yes.disabled) {
                onYes();
            }
        }
    };

    const onClose = () => {
        input.removeEventListener('dropchange', onPick);
        yes.removeEventListener('click', onYes);
        noteInput.removeEventListener('keydown', onEnter);
        noteInput.removeEventListener('input', onNote);
        cancels.forEach((button) => button.removeEventListener('click', onCancel));
        dialog.removeEventListener('close', onClose);
        dialog.removeEventListener('cancel', onEsc);
        setDropFiles(input, []);
        picked.clear();
        progress.replaceChildren();
        error.hidden = true;
        resolve(answer);
    };

    input.addEventListener('dropchange', onPick);
    yes.addEventListener('click', onYes);
    noteInput.addEventListener('keydown', onEnter);
    noteInput.addEventListener('input', onNote);
    cancels.forEach((button) => button.addEventListener('click', onCancel));
    dialog.addEventListener('close', onClose);
    dialog.addEventListener('cancel', onEsc);
    // Start empty, with room for what the store can still take (the box's limit).
    setDropFiles(input, [], Math.max(1, plainRoom()));
    paint();
    dialog.showModal();
});

// A store still lacks files: a store with named files (data-docs-missing) while any is short, any other while it has none.
const lacksFiles = (item) => {
    const marker = item.querySelector('[data-documents] [data-docs-missing]');

    return marker ? Number(marker.dataset.docsMissing) > 0 : item.querySelector('[data-documents] [data-file-chip]') === null;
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
    const stops = page.querySelector('[data-stops]');

    const changed = () => {
        const chosen = radios.filter((radio) => radio.checked);
        const served = chosen.filter((radio) => radio.value === 'served').length;
        const backload = chosen.filter((radio) => radio.value === 'backload').length;
        const cancelled = chosen.filter((radio) => radio.value === 'cancelled').length;
        const waiting = total - chosen.length;

        // A store marked Served needs a file; a backload does not. The hint shows on each one that still lacks it.
        let missing = 0;

        stops.querySelectorAll(':scope > li').forEach((item) => {
            const lacks = item.querySelector('input[type="radio"][value="served"]:checked') !== null && lacksFiles(item);
            const hint = item.querySelector('[data-need-file]');

            missing += lacks ? 1 : 0;

            if (hint) {
                hint.hidden = !lacks;
            }
        });

        const say = (text) => text.replace(':served', served).replace(':backload', backload).replace(':cancelled', cancelled).replace(':waiting', waiting).replace(':missing', missing);

        counts.textContent = say(counts.dataset.text);
        allBox.hidden = waiting === 0;
        // A trip the driver has not started cannot be closed, whatever the answers say (the server refuses it too).
        const locked = close.hasAttribute('data-needs-start');

        close.disabled = waiting > 0 || missing > 0 || locked;
        close.dataset.confirm = say(close.dataset.template);
        note.textContent = locked
            ? note.dataset.needsStart
            : say(waiting ? note.dataset.waiting : (missing ? note.dataset.files : note.dataset.ready + (backload ? ' ' + note.dataset.back : '')));
    };

    // A file added or removed redraws that stop's list (stopDocuments): the answer to "does it have one?" changes.
    stops.addEventListener('stop-files', changed);

    // Every store shows its result buttons from the start, in any order. What belongs to a store's answer (its files, the
    // note and the edit button) shows once that store is answered. Without this script everything shows.
    const items = [...stops.querySelectorAll(':scope > li')];

    const reveal = (scroll) => {
        let opened = null;

        items.forEach((item) => {
            const chosen = item.querySelector('input[type="radio"]:checked') !== null;

            // The edit button says how many files the store has; the files themselves are in the window.
            const badge = item.querySelector('[data-file-count]');

            if (badge) {
                const count = item.querySelectorAll('[data-documents] [data-file-chip]').length;

                badge.hidden = count === 0;
                badge.textContent = count === 1 ? badge.dataset.one : badge.dataset.many.replace(':count', count);
            }

            [item.querySelector('[data-documents]'), item.querySelector('[data-edit-box]')].forEach((part) => {
                // A list that belongs to the window (data-no-add) never shows on the page.
                if (!part || part.hasAttribute('data-no-add')) {
                    return;
                }

                if (chosen && part.hidden) {
                    opened = part;
                }

                part.hidden = !chosen;
            });
        });

        // Bring what just opened into view, so the next step is under the thumb.
        if (scroll && opened) {
            const calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

            opened.scrollIntoView({ behavior: calm ? 'auto' : 'smooth', block: 'nearest' });
        }
    };

    // The last store was just answered: send the answers. The server closes the trip when nothing else is in the way (a
    // file, a note, the driver's Start trip) and otherwise only saves them and says what is left, so this script never
    // repeats those rules. It is the plain save, not the Close trip button. When the Close trip button is on (so the trip
    // is about to close for good) the same question that button asks comes first, with the counts: closing cannot be
    // taken back, and a mis-tap on the last store must not do it. When the button is off the save goes straight away:
    // nothing closes, and the message says what is left.
    let asking = false;

    const sendWhenAnswered = async () => {
        const form = page.querySelector('#results-form');
        const answered = new Set(radios.filter((radio) => radio.checked).map((radio) => radio.name)).size;

        if (!form || asking || answered !== total || total === 0 || form.hasAttribute('data-sending')) {
            return;
        }

        if (!close.disabled) {
            asking = true;

            const yes = await confirmDialog({
                title: close.dataset.confirmTitle,
                text: close.dataset.confirm,
                yes: close.dataset.confirmYes,
                no: bar.dataset.serveNo,
            });

            asking = false;

            // Not now: the answers stay on the page, and Close trip / Save for later are still there.
            if (!yes || !form.isConnected) {
                return;
            }
        }

        form.requestSubmit();
    };

    radios.forEach((radio) => radio.addEventListener('change', () => {
        changed();
        reveal(true);
        sendWhenAnswered();
    }));

    // What each store is marked now (saved earlier, or confirmed here): pressing the same button again edits instead of asking.
    const current = new Map(radios.filter((radio) => radio.checked).map((radio) => [radio.name, radio.value]));

    radios.forEach((radio) => radio.addEventListener('change', () => {
        if (radio.checked) {
            current.set(radio.name, radio.value);
        }
    }));

    // Opens the window for one store. Writes the note into the hidden input the form posts, and shows it under the store.
    const ask = async (item, mode, edit) => {
        const hidden = item.querySelector('input[type="hidden"][name^="remarks"]');
        const line = item.querySelector('[data-note-line]');
        const result = await askResult(page.querySelector('[data-serve-dialog]'), {
            mode,
            edit,
            store: item.querySelector('p.font-medium')?.textContent.trim() ?? '',
            box: item.querySelector('[data-documents]'),
            note: hidden?.value ?? '',
        });

        if (result === null) {
            return false;
        }

        if (hidden) {
            hidden.value = result.note;
        }

        if (line) {
            line.hidden = result.note === '';
            line.querySelector('[data-note-text]').textContent = result.note;
        }

        return true;
    };

    // A tap on Served or Backload opens the window first; the store is only marked once it is confirmed (for Served, once
    // its file is saved). The click is held back, then the radio is checked by script and told to listeners as a change.
    radios.forEach((radio) => radio.addEventListener('click', async (event) => {
        event.preventDefault();

        if (await ask(radio.closest('li'), radio.value, current.get(radio.name) === radio.value)) {
            radio.checked = true;
            radio.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }));

    // "Edit files & note" of a store already answered: the same window, without changing the answer.
    stops.addEventListener('click', (event) => {
        const button = event.target.closest('[data-edit-result]');
        const item = button?.closest('li');
        const chosen = item?.querySelector('input[type="radio"]:checked');

        if (chosen) {
            ask(item, chosen.value, true);
        }
    });

    // A file added or removed redraws that stop's list (stopDocuments): the note and the next store follow it.
    stops.addEventListener('stop-files', () => reveal(true));
    reveal(false);

    all.addEventListener('click', async () => {
        // Only stores with no answer yet: a Backload already marked stays.
        const marked = new Set(radios.filter((radio) => radio.checked).map((radio) => radio.name));
        const rest = radios.filter((radio) => radio.value === 'served' && !marked.has(radio.name));

        const yes = await confirmDialog({
            title: bar.dataset.allTitle,
            text: bar.dataset.allText.replace(':count', rest.length),
            yes: bar.dataset.serveYes,
            no: bar.dataset.serveNo,
        });

        if (!yes) {
            return;
        }

        rest.forEach((radio) => { radio.checked = true; });
        changed();
        reveal(false);
        sendWhenAnswered();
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
    const storeBox = document.querySelector('#page-root [data-store-suggest]');

    if (storeBox) {
        suggestStores(storeBox);
    }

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
