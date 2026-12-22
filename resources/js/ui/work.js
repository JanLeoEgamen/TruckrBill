/**
 * The small behaviour of the work screens (trips, bills, schedule upload). Everything is delegated
 * from `document` / `window`, so it keeps working after a soft navigation with no page module.
 *
 * 1. A form the browser is really posting shows a spinner on the button pressed, and cannot be sent
 *    twice. The button is not `disabled`: that would drop its name / value from the post.
 * 2. <x-work.dropzone>: shows the name of the file picked or dropped, with its size and a tick that
 *    draws itself. A form with `data-needs-file` shows its `data-when-file` buttons only once a file is in. A `multiple` one keeps
 *    thumbnails: each pick adds to them, and a file can be taken off.
 * 3. The chosen filter chip is scrolled into view on a phone.
 * 4. A form (or one of its buttons) with `data-confirm="question"` asks first. `data-confirm-title` and
 *    `data-confirm-yes` word the dialog, `data-confirm-danger` makes its button red. `data-confirm-amount`
 *    names a field of the form: its amount, as typed, is written where the question says `:new`. A link
 *    (`<a data-confirm>`) asks too, and is followed once the person says yes.
 * 5. <x-work.dialog> opens with the cursor in its first field.
 * 6. Buttons with `data-row-filter` show only the rows of their kind (`data-row-kind`).
 *
 * The sending itself (in the background, without a reload) is ui/soft-nav.js.
 */
import { confirmDialog } from './confirm-dialog';
import { shrink, worthShrinking } from './shrink-image';

const peso = (value) => `₱${Number(value).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

// `document` hears it before `window`, so a form waiting for its answer is already prevented when the
// spinner below, the unsaved-changes note and soft-nav.js hear of it.
document.addEventListener('submit', (event) => {
    const form = event.target;

    if (event.defaultPrevented || !(form instanceof HTMLFormElement) || form.hasAttribute('data-confirmed')) {
        return;
    }

    const button = event.submitter;
    const asks = button?.hasAttribute('data-confirm') ? button : form;

    if (!asks.hasAttribute('data-confirm') || form.hasAttribute('data-sending')) {
        return;
    }

    event.preventDefault();

    const amount = asks.dataset.confirmAmount && form.elements[asks.dataset.confirmAmount];

    confirmDialog({
        title: asks.dataset.confirmTitle ?? 'Are you sure?',
        text: amount ? asks.dataset.confirm.replace(':new', peso(amount.value)) : asks.dataset.confirm,
        yes: asks.dataset.confirmYes ?? 'Yes',
        no: 'Cancel',
        danger: asks.hasAttribute('data-confirm-danger'),
    }).then((yes) => {
        if (!yes) {
            return;
        }

        form.setAttribute('data-confirmed', '');
        form.requestSubmit(button ?? undefined);
        form.removeAttribute('data-confirmed');
    });
});

// A form that posts photos: each big picture is made smaller BEFORE it is sent (a phone photo is several MB, and ten of them
// in one post were what made "Attach" so slow), then the form goes as usual. The button spins from the first moment, and an
// upload dialog's button says "Uploading…" while it does (components/work/dialog). Nothing happens, and nothing waits, for
// a form with no picture over the limit (PDFs, small files). Runs after the confirm question above: a form that asked
// first reaches here on its second submit.
const preparing = new WeakSet();
const AT_ONCE = 3;

document.addEventListener('submit', (event) => {
    const form = event.target;

    // Only the work dialogs (<x-work.dialog>): a form such as the logo upload needs its file exactly as it is (a PNG's see-through).
    if (event.defaultPrevented || !(form instanceof HTMLFormElement) || !form.hasAttribute('data-work-dialog') || form.method !== 'post'
        || preparing.has(form) || !form.closest('#page-root') || form.dataset.softNav === 'off') {
        return;
    }

    const fields = [...form.querySelectorAll('input[type=file]')].filter((field) => [...field.files].some(worthShrinking));

    if (fields.length === 0) {
        return;
    }

    event.preventDefault();
    event.stopPropagation();

    const button = event.submitter;

    button?.setAttribute('aria-busy', 'true');
    form.setAttribute('data-preparing', '');
    preparing.add(form);

    (async () => {
        for (const field of fields) {
            const files = [...field.files];
            const small = new Array(files.length);
            let next = 0;

            // A few at a time: decoding ten big photos at once would fill a phone's memory.
            await Promise.all(Array.from({ length: Math.min(AT_ONCE, files.length) }, async () => {
                for (let at = next++; at < files.length; at = next++) {
                    small[at] = await shrink(files[at]);
                }
            }));

            const data = new DataTransfer();

            small.forEach((file) => data.items.add(file));
            field.files = data.files;
        }
    })().catch(() => {
        // The pictures go as they are: the server takes them, only slower.
    }).finally(() => {
        form.removeAttribute('data-preparing');

        // Sent the same way as any form: the spinner, soft-nav.js and the unsaved-changes note hear it as usual.
        try {
            form.requestSubmit(button ?? undefined);
        } catch {
            button?.removeAttribute('aria-busy');
        }

        preparing.delete(form);
    });
});

// A link with `data-confirm` asks the same way (a print tab, a file download): on Yes the very same link is
// followed again, so `target`, `download` and `data-soft-nav="off"` keep doing what they say. Capture phase, so
// the router and anything else listening for clicks never sees the first one.
document.addEventListener('click', (event) => {
    const link = event.target instanceof Element ? event.target.closest('a[data-confirm]') : null;

    if (!link || event.defaultPrevented || link.hasAttribute('data-confirmed')
        || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
        return;
    }

    event.preventDefault();
    event.stopPropagation();

    confirmDialog({
        title: link.dataset.confirmTitle ?? 'Are you sure?',
        text: link.dataset.confirm,
        yes: link.dataset.confirmYes ?? 'Yes',
        no: 'Cancel',
        danger: link.hasAttribute('data-confirm-danger'),
    }).then((yes) => {
        if (!yes) {
            return;
        }

        link.setAttribute('data-confirmed', '');
        link.click();
        link.removeAttribute('data-confirmed');
    });
}, true);

// `window` is last in line, so a script that sends the form itself has already prevented the event.
window.addEventListener('submit', (event) => {
    const form = event.target;

    if (event.defaultPrevented || !(form instanceof HTMLFormElement) || form.method !== 'post'
        || form.target === '_blank' || !form.closest('#page-root')) {
        return;
    }

    if (form.hasAttribute('data-sending')) {
        event.preventDefault();

        return;
    }

    form.setAttribute('data-sending', '');
    event.submitter?.setAttribute('aria-busy', 'true');
});

// Back from the next page, the browser may restore this one as it was left: spinning.
window.addEventListener('pageshow', (event) => {
    if (!event.persisted) {
        return;
    }

    document.querySelectorAll('[data-sending]').forEach((form) => form.removeAttribute('data-sending'));
    document.querySelectorAll('[aria-busy="true"]').forEach((button) => button.removeAttribute('aria-busy'));
});

const dropzoneOf = (target) => (target instanceof Element ? target.closest('.dropzone') : null);

// What a `multiple` box holds. The browser alone would replace it on every pick, and a phone camera
// gives one photo at a time.
const held = new WeakMap();
const tiles = new WeakMap(); // file -> its thumbnail, so a picture is read once

const sameFile = (a, b) => a.name === b.name && a.size === b.size && a.lastModified === b.lastModified;

// Dropping ignores `accept`, and one wrong file would make the server refuse them all.
const accepted = (input, file) => input.accept.split(',').map((type) => type.trim()).some((type) => !type
    || (type.endsWith('/*') ? file.type.startsWith(type.slice(0, -1)) : file.type === type));

const element = (tag, className, text = '') => {
    const node = document.createElement(tag);

    node.className = className;
    node.textContent = text;

    return node;
};

// The picture itself, or the kind of file ("PDF") when there is nothing to draw.
const thumbnail = (file) => {
    const box = element('span', 'flex aspect-square items-center justify-center overflow-hidden rounded-xl border border-gray-200 bg-gray-50 text-sm font-bold text-gray-500 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-300');
    const nameKind = () => {
        box.textContent = file.name.split('.').pop().slice(0, 4).toUpperCase();
    };

    if (!file.type.startsWith('image/')) {
        nameKind();

        return box;
    }

    const image = element('img', 'h-full w-full object-cover object-top');
    const url = URL.createObjectURL(file);

    image.alt = '';
    image.onload = () => URL.revokeObjectURL(url);
    image.onerror = () => {
        URL.revokeObjectURL(url);
        nameKind();
    };
    image.src = url;
    box.append(image);

    return box;
};

const tile = (input, file) => {
    const item = element('li', 'relative min-w-0');
    const name = element('span', 'mt-1 block truncate text-xs text-gray-500 dark:text-gray-400', file.name);
    const remove = element('button', 'absolute right-1 top-1 flex h-8 w-8 items-center justify-center rounded-full bg-white/95 text-gray-600 shadow transition hover:bg-red-50 hover:text-red-700 focus:outline-none focus:ring-4 focus:ring-indigo-200 dark:bg-gray-800/95 dark:text-gray-200 dark:hover:bg-red-950 dark:hover:text-red-300');

    name.title = file.name;
    remove.type = 'button';
    remove.setAttribute('aria-label', `Remove ${file.name}`);
    remove.innerHTML = '<svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>';
    remove.addEventListener('click', () => hold(input, held.get(input).filter((other) => other !== file)));
    item.append(thumbnail(file), name, remove);

    return item;
};

// A button marked `data-nudge-on-file` hops and rings (app.css, [data-nudge]) once any file field of its form has a
// file: the file is in, this is what to press next. Takes the hint off again when the file is removed.
const nudgeAfterFile = (form) => {
    const filled = !!form && [...form.querySelectorAll('input[type=file]')].some((field) => field.files.length > 0);

    form?.querySelectorAll('[data-nudge-on-file]').forEach((button) => button.toggleAttribute('data-nudge', filled));
};

const hold = (input, wanted, note = '') => {
    const zone = dropzoneOf(input);
    const group = zone.closest('[data-drop-group]');
    const text = zone.querySelector('[data-drop-text]');
    const max = Number(group.dataset.dropMax) || Infinity;
    const files = wanted.slice(0, max);
    const data = new DataTransfer();

    files.forEach((file) => data.items.add(file));
    input.files = data.files;
    held.set(input, files);

    text.dataset.empty ??= text.textContent;
    text.textContent = files.length
        ? `Add more (${files.length}${max === Infinity ? '' : ` of ${max}`})`
        : text.dataset.empty;
    zone.toggleAttribute('data-filled', files.length > 0);
    zone.classList.toggle('!hidden', files.length >= max);
    group.querySelector('[data-drop-note]').textContent = wanted.length > max ? `Only ${max} files fit. The rest were left out.` : note;
    group.querySelector('[data-drop-list]').replaceChildren(...files.map((file) => {
        tiles.set(file, tiles.get(file) ?? tile(input, file));

        return tiles.get(file);
    }));
    nudgeAfterFile(input.form);
    // A page that sends the files itself listens for this: a pick, a removed thumbnail or setDropFiles.
    input.dispatchEvent(new CustomEvent('dropchange', { bubbles: true }));
};

// For a page that sends the files itself (the delivery result window): puts exactly these files in a `multiple` box
// (none = empty it, which also forgets what it held), up to `max` when that is given.
export const setDropFiles = (input, files, max = null) => {
    const group = dropzoneOf(input)?.closest('[data-drop-group]');

    if (!group) {
        return;
    }

    if (max !== null) {
        group.dataset.dropMax = String(max);
    }

    hold(input, files);
};

document.addEventListener('change', (event) => {
    const input = event.target;
    const text = dropzoneOf(input)?.querySelector('[data-drop-text]');

    if (!text) {
        return;
    }

    if (input.multiple) {
        const before = held.get(input) ?? [];
        const picked = [...input.files];
        const fitting = picked.filter((file) => accepted(input, file));

        hold(
            input,
            [...before, ...fitting.filter((file) => !before.some((other) => sameFile(other, file)))],
            fitting.length < picked.length ? 'Only pictures and PDFs can be added.' : '',
        );

        return;
    }

    const file = input.files[0];
    const zone = dropzoneOf(input);
    const meta = zone.querySelector('[data-drop-meta]');

    text.dataset.empty ??= text.textContent;
    text.textContent = file?.name ?? text.dataset.empty;

    if (meta) {
        meta.textContent = file ? fileSize(file.size) : '';
        meta.classList.toggle('hidden', !file);
    }

    // Draw attention: the box turns solid and the arrow becomes a tick that draws itself. Taking the
    // attribute off and putting it back (after a frame) restarts the animation on a second pick.
    zone.removeAttribute('data-picked');

    if (file) {
        requestAnimationFrame(() => zone.setAttribute('data-picked', ''));
    }

    // A form with `data-needs-file` keeps its buttons (`data-when-file`) away until a file is in.
    const form = input.form;

    if (form?.hasAttribute('data-needs-file')) {
        const filled = [...form.querySelectorAll('input[type=file]')].some((field) => field.files.length > 0);

        form.querySelectorAll('[data-when-file]').forEach((button) => {
            const wasHidden = button.hidden;

            button.hidden = !filled;

            if (filled && wasHidden) {
                button.classList.remove('file-reveal');
                void button.offsetWidth; // restart the animation
                button.classList.add('file-reveal');
            }
        });
    }

    nudgeAfterFile(form);
});

const fileSize = (bytes) => (bytes < 1024 ? `${bytes} B` : bytes < 1048576 ? `${(bytes / 1024).toFixed(1)} KB` : `${(bytes / 1048576).toFixed(1)} MB`);

document.addEventListener('dragenter', (event) => dropzoneOf(event.target)?.setAttribute('data-over', ''));
['dragleave', 'drop'].forEach((type) => document.addEventListener(type, (event) => dropzoneOf(event.target)?.removeAttribute('data-over')));

const showChosenChip = () => document.querySelectorAll('[data-chip-row] [aria-current]').forEach((chip) => {
    const row = chip.closest('[data-chip-row]');

    row.scrollLeft = chip.offsetLeft - row.offsetLeft - 16;
});

showChosenChip();
document.addEventListener('soft-nav:load', showChosenChip);

/* ---- search as you type --------------------------------------------------------- */

// Only with a mouse or trackpad: the box is replaced by each answer, and a phone closes its keyboard
// when that happens. There the keyboard's Search key (or the arrow button) sends it.
const TYPING_PAUSE_MS = 350;
let typingPause = null;

document.addEventListener('input', (event) => {
    const input = event.target;

    if (!(input instanceof HTMLInputElement) || input.type !== 'search' || !input.closest('#page-root [data-in-place]')
        || !window.matchMedia('(pointer: fine)').matches) {
        return;
    }

    const list = input.form.getAttribute('action');

    clearTimeout(typingPause);
    typingPause = setTimeout(() => {
        // An earlier answer may have replaced the form meanwhile; another page may be on screen by now.
        const form = document.querySelector('#page-root [data-in-place] form[role="search"]');

        if (form?.getAttribute('action') !== list) {
            return;
        }

        form.setAttribute('data-replace', '');
        form.requestSubmit();
        form.removeAttribute('data-replace');
    }, TYPING_PAUSE_MS);
});

// Sent by hand before the pause was over.
document.addEventListener('submit', () => clearTimeout(typingPause));

/* ---- dialogs ------------------------------------------------------------------- */

window.addEventListener('open-modal', (event) => {
    const dialog = document.querySelector(`[data-overlay="${event.detail}"] [data-work-dialog]`);

    // After the opening move: a field that is still invisible cannot take the cursor.
    setTimeout(() => dialog?.querySelector('input:not([type="hidden"]):not([type="file"]), textarea')?.focus(), 120);
});

/* ---- show only the rows of one kind ---------------------------------------------- */

document.addEventListener('click', (event) => {
    const button = event.target instanceof Element ? event.target.closest('[data-row-filter]') : null;

    if (!button) {
        return;
    }

    const scope = button.closest('[data-row-scope]');
    const wanted = button.dataset.rowFilter;

    scope.querySelectorAll('[data-row-filter]').forEach((other) => other.setAttribute('aria-pressed', String(other === button)));
    scope.querySelectorAll('[data-row-kind]').forEach((row) => {
        row.hidden = wanted !== '' && row.dataset.rowKind !== wanted;
    });
});
