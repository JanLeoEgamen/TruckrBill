/**
 * "You have unsaved changes": ask before typed input is thrown away. Loaded on every page; a new
 * drawer, modal or POST form is covered without any wiring.
 *
 * An "area" is a drawer / modal ([data-overlay]) or, outside one, a POST form. Its values are
 * noted the first time the person touches it and compared when they try to leave, so typing and
 * then undoing it does not ask.
 *
 * A drawer / modal's own X and Cancel (anything with x-on:click="show = false", or
 * [data-unsaved-close]) confirm inline: the first click turns the button into "Click again to
 * discard", the second closes. The backdrop and Escape on a modal arm the X the same way. Leaving
 * the page (a link, or Back, which soft-nav.js asks hasUnsavedChanges about) has no button to turn
 * into a question, so it opens a dialog; reload / closing the tab gets the browser's own.
 *
 * A script that saves by AJAX and leaves the form on screen must call forgetChanges().
 * data-unsaved="off" on a form opts it out.
 */
import { confirmDialog } from './confirm-dialog';

const CLOSERS = '[x-on\\:click="show = false"], [data-unsaved-close]';
const FIELDS = 'input, textarea, select';

// area -> what it held when first touched
const baselines = new Map();

const areaOf = (element) => {
    const area = element.closest?.('[data-overlay]') ?? element.closest?.('form');

    if (!area || area.dataset.unsaved === 'off') {
        return null;
    }

    // A GET form is a search or a filter: nothing to lose.
    return area.matches('form') && (area.getAttribute('method') ?? 'get').toLowerCase() === 'get' ? null : area;
};

// Search boxes and fields with no identity (a picker's own filter box) are not data.
const snapshot = (area) => JSON.stringify([...area.querySelectorAll(FIELDS)]
    .filter((field) => field.type !== 'search' && (field.name || field.id || field.dataset.field))
    .map((field) => {
        if (field.type === 'checkbox' || field.type === 'radio') {
            return field.checked;
        }

        // `value` is only the first ticked option of a multi select.
        if (field.type === 'select-multiple') {
            return [...field.selectedOptions].map((option) => option.value);
        }

        return field.type === 'file' ? [...field.files].map((file) => file.name + file.size) : field.value;
    }));

// An overlay's backdrop (its first child) carries aria-hidden while it is closed.
const onScreen = (area) => area.isConnected && (area.hasAttribute('data-overlay')
    ? area.firstElementChild?.getAttribute('aria-hidden') !== 'true'
    : area.getClientRects().length > 0);

const changed = (area) => baselines.has(area) && onScreen(area) && baselines.get(area) !== snapshot(area);

export const hasUnsavedChanges = () => [...baselines.keys()].some(changed);

/** What is typed is saved (or meant to be dropped). No argument: everywhere. */
export const forgetChanges = (element) => {
    if (!element) {
        baselines.clear();

        return;
    }

    const area = areaOf(element);

    if (area) {
        baselines.delete(area);
    }
};

// The button waiting for its second click.
let armed = null;

const ARMED = ['!border-red-300', '!bg-red-50', '!text-red-700', '!px-4', 'whitespace-nowrap', 'text-sm', 'font-medium',
    'dark:!border-red-800', 'dark:!bg-red-950', 'dark:!text-red-300'];
const ARMED_LABEL = 'Click again to discard';
const ARMED_MS = 4000;
// A double click is one decision, not two.
const SECOND_CLICK_AFTER_MS = 400;

const disarm = () => {
    if (!armed) {
        return;
    }

    const { button, nodes, added, timer } = armed;

    armed = null;
    clearTimeout(timer);
    button.classList.remove(...added);

    // A page script may have relabelled the button meanwhile: leave its words alone.
    if (button.textContent === ARMED_LABEL) {
        button.replaceChildren(...nodes);
    }
};

const arm = (button) => {
    if (armed?.button === button) {
        return;
    }

    disarm();

    const nodes = [...button.childNodes];
    const added = ARMED.filter((name) => !button.classList.contains(name));

    button.classList.add(...added);
    button.setAttribute('aria-live', 'polite');
    button.textContent = ARMED_LABEL;
    armed = { button, nodes, added, at: Date.now(), timer: setTimeout(disarm, ARMED_MS) };
};

/** True on the second click of the same button; the first only arms it. */
const confirmedByButton = (button) => {
    if (armed?.button !== button) {
        arm(button);

        return false;
    }

    if (Date.now() - armed.at < SECOND_CLICK_AFTER_MS) {
        return false;
    }

    disarm();

    return true;
};

// The X in the header: the first closer that is a button (the other one is the backdrop).
const closeButtonOf = (area) => [...area.querySelectorAll(CLOSERS)].find((element) => element.tagName === 'BUTTON');

const ask = () => confirmDialog({
    title: 'Discard changes?',
    text: 'You have unsaved changes. If you leave now, they will be lost.',
    yes: 'Discard',
    no: 'Keep editing',
});

/**
 * True when it is fine to leave. With a button: inline, so false on its first click and true on the
 * second. With no argument: the whole page, asked in a dialog.
 */
export const confirmDiscard = async (element) => {
    const area = element ? areaOf(element) : null;

    if (element ? !(area && changed(area)) : !hasUnsavedChanges()) {
        return true;
    }

    const yes = element ? confirmedByButton(element) : await ask();

    if (yes) {
        forgetChanges(element);
    }

    return yes;
};

const note = (event) => {
    const area = event.target instanceof Element ? areaOf(event.target) : null;

    if (area && !baselines.has(area)) {
        baselines.set(area, snapshot(area));
    }
};

// Capture, so the note is taken before the click / key changes anything.
['pointerdown', 'keydown', 'focusin', 'dragenter'].forEach((type) => document.addEventListener(type, note, true));

// Typing again means they are staying.
document.addEventListener('input', disarm, true);

// A drawer / modal that is opened (again) has just been filled by its page: start over.
['open-drawer', 'open-modal'].forEach((type) => window.addEventListener(type, (event) => {
    disarm();

    for (const area of baselines.keys()) {
        if (!area.isConnected || area.dataset.overlay === event.detail) {
            baselines.delete(area);
        }
    }
}));

// A form the browser is really posting is not being abandoned (AJAX forms prevent the event).
window.addEventListener('submit', (event) => {
    if (!event.defaultPrevented) {
        forgetChanges(event.target);
    }
});

// Capture on document: runs before Alpine's own handler on the button and before soft-nav.js.
document.addEventListener('click', (event) => {
    const target = event.target instanceof Element ? event.target : null;
    const closer = target?.closest(CLOSERS);
    const link = target?.closest('a[href]');

    if (closer) {
        const area = areaOf(closer);

        if (!area || !changed(area)) {
            return;
        }

        const isButton = closer.tagName === 'BUTTON';
        const button = isButton ? closer : closeButtonOf(area);

        // Second click: let it through to the button's own handler.
        if (isButton && confirmedByButton(button)) {
            forgetChanges(closer);

            return;
        }

        // The backdrop only points at the X; it never discards by itself.
        if (!isButton && button) {
            arm(button);
        }

        event.preventDefault();
        event.stopImmediatePropagation();

        return;
    }

    // Only a click that takes this tab to another page.
    const leaves = link && !event.defaultPrevented && event.button === 0
        && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey
        && (!link.target || link.target === '_self')
        && !link.hasAttribute('download') && !link.hasAttribute('data-zoom')
        && !link.getAttribute('href').startsWith('#');

    if (!leaves || !hasUnsavedChanges()) {
        return;
    }

    event.preventDefault();
    event.stopImmediatePropagation();

    // Confirmed: nothing is unsaved any more, so the same click now goes through.
    confirmDiscard().then((yes) => yes && link.click());
}, true);

// Registered before Alpine.start(), so it runs before a modal's own Escape listener.
window.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape' || event.defaultPrevented) {
        return;
    }

    const area = [...baselines.keys()].find((one) => one.dataset.overlayKind === 'modal' && changed(one));

    if (!area) {
        return;
    }

    event.preventDefault();
    event.stopImmediatePropagation();

    const button = closeButtonOf(area);

    if (button && confirmedByButton(button)) {
        baselines.delete(area);
        window.dispatchEvent(new CustomEvent('close-modal', { detail: area.dataset.overlay }));
    }
});

window.addEventListener('beforeunload', (event) => {
    if (hasUnsavedChanges()) {
        event.preventDefault();
        event.returnValue = '';
    }
});
