/**
 * The small behaviour of the work screens (trips, bills, schedule upload). Everything is delegated
 * from `document` / `window`, so it keeps working after a soft navigation with no page module.
 *
 * 1. A form the browser is really posting shows a spinner on the button pressed, and cannot be sent
 *    twice. The button is not `disabled`: that would drop its name / value from the post.
 * 2. <x-work.dropzone>: shows the name of the file picked or dropped. A `multiple` one keeps
 *    thumbnails: each pick adds to them, and a file can be taken off.
 * 3. The chosen filter chip is scrolled into view on a phone.
 * 4. A form (or one of its buttons) with `data-confirm="question"` asks first. `data-confirm-title` and
 *    `data-confirm-yes` word the dialog, `data-confirm-danger` makes its button red.
 * 5. <x-work.dialog> opens with the cursor in its first field.
 * 6. Buttons with `data-row-filter` show only the rows of their kind (`data-row-kind`).
 *
 * The sending itself (in the background, without a reload) is ui/soft-nav.js.
 */
import { confirmDialog } from './confirm-dialog';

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

    confirmDialog({
        title: asks.dataset.confirmTitle ?? 'Are you sure?',
        text: asks.dataset.confirm,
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

    text.dataset.empty ??= text.textContent;
    text.textContent = input.files[0]?.name ?? text.dataset.empty;
});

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
