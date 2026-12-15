/**
 * A styled time list for a native <input type="time">, the companion of date-picker.js.
 *
 * As there, the real input is hidden and stays the source of truth: its value is still "HH:MM"
 * (24 hour), the form still posts it, `required` / `disabled` still count, every pick fires
 * bubbling `input` and `change`, and a script that writes `input.value` redraws the button.
 *
 * Three columns (hour, minute, AM / PM). Arrow Up / Down moves within a column, Left / Right
 * between columns, Enter or Escape closes.
 *
 * Every time input in the app gets it (autoEnhanceTimePickers, called once from app.js).
 * shortcut: `min` / `max` / `step` are ignored (no time field uses them); add them when one does.
 */

import { popAway } from './panel';
const CLOCK = '<svg class="h-4 w-4 shrink-0 text-gray-500 dark:text-gray-400" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 17a7 7 0 1 0 0-14 7 7 0 0 0 0 14Zm0-10.5V10l2.5 1.5"/></svg>';

const FOCUS = 'focus:outline-none focus-visible:ring-2 focus-visible:ring-gray-400 dark:focus-visible:ring-gray-500';
const FOOT_BUTTON = 'rounded-full border border-gray-200 px-3.5 py-1.5 text-xs font-semibold text-gray-700 transition-colors hover:bg-gray-100 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700 ' + FOCUS;
const OPTION = 'block w-full shrink-0 rounded-full py-1.5 text-center text-sm tabular-nums transition-colors ' + FOCUS;

const pad = (number) => String(number).padStart(2, '0');

const parse = (value) => {
    const match = /^(\d{2}):(\d{2})/.exec(value ?? '');

    return match ? { hour: Number(match[1]), minute: Number(match[2]) } : null;
};

const text = ({ hour, minute }) => (hour % 12 || 12) + ':' + pad(minute) + ' ' + (hour < 12 ? 'AM' : 'PM');

// [name, [value, text] pairs, value of a time, the time with another value]
const COLUMNS = [
    ['Hour', Array.from({ length: 12 }, (_, i) => [i + 1, pad(i + 1)]), (t) => t.hour % 12 || 12, (t, v) => ({ ...t, hour: (v % 12) + (t.hour < 12 ? 0 : 12) })],
    ['Minute', Array.from({ length: 60 }, (_, i) => [i, pad(i)]), (t) => t.minute, (t, v) => ({ ...t, minute: v })],
    ['AM or PM', [[0, 'AM'], [12, 'PM']], (t) => (t.hour < 12 ? 0 : 12), (t, v) => ({ ...t, hour: (t.hour % 12) + v })],
];

export function enhanceTimePicker(input) {
    if (!input || input.dataset.pickerReady) {
        return;
    }

    input.dataset.pickerReady = '1';

    const labels = [...(input.labels ?? [])];
    const name = input.getAttribute('aria-label') || labels[0]?.textContent.trim() || 'Time';
    const margins = [...input.classList].filter((item) => /^mt-/.test(item));

    const wrap = document.createElement('div');
    wrap.className = ['relative min-w-0', ...margins].join(' ');
    input.after(wrap);

    // The same field look as the date button.
    const button = document.createElement('button');
    button.type = 'button';
    button.setAttribute('aria-haspopup', 'dialog');
    button.setAttribute('aria-expanded', 'false');
    button.className = 'flex w-full items-center justify-between gap-1.5 rounded-xl border border-gray-300 bg-white px-3 py-2.5 text-left text-sm font-normal text-gray-800 shadow-sm transition hover:border-gray-400 focus:outline-none focus:ring-4 focus:ring-gray-200 disabled:cursor-not-allowed disabled:opacity-60 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 dark:hover:border-gray-500 dark:focus:ring-gray-600';
    button.innerHTML = '<span data-picker-label class="truncate tabular-nums"></span>' + CLOCK;

    // The input keeps a place for the browser's "Please fill out this field" bubble.
    wrap.append(button, input);
    input.className = 'sr-only bottom-0 left-0';
    input.tabIndex = -1;
    input.setAttribute('aria-hidden', 'true');

    let panel = null;
    let draft = null; // what the columns show; the input only changes once something is picked

    const paint = () => {
        const time = parse(input.value);
        const label = button.querySelector('[data-picker-label]');

        label.textContent = time ? text(time) : 'Select time';
        label.classList.toggle('text-gray-500', !time);
        label.classList.toggle('dark:text-gray-400', !time);
        button.setAttribute('aria-label', name + ': ' + (time ? text(time) : 'no time'));
        button.disabled = input.disabled || input.readOnly;
    };

    const columns = () => [...panel.querySelectorAll('[role="listbox"]')];

    // Mark the chosen option of each column without rebuilding, so the scroll stays put.
    const mark = () => {
        columns().forEach((column, index) => {
            const chosen = COLUMNS[index][2](draft);

            for (const option of column.children) {
                const selected = Number(option.dataset.value) === chosen;

                // The literal `bg-accent` class, so a gradient theme paints it too.
                option.className = OPTION + ' ' + (selected ? 'bg-accent font-semibold text-accent-on' : 'hover:bg-gray-100 dark:hover:bg-gray-700');
                option.setAttribute('aria-selected', selected ? 'true' : 'false');
                option.tabIndex = selected ? 0 : -1;
            }
        });
    };

    const reveal = () => {
        for (const column of columns()) {
            const option = column.querySelector('[aria-selected="true"]');

            column.scrollTop = option.offsetTop - (column.clientHeight - option.offsetHeight) / 2;
        }
    };

    const commit = (value) => {
        if (value === input.value) {
            return;
        }

        input.value = value;
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new Event('change', { bubbles: true }));
    };

    const pick = (option) => {
        draft = COLUMNS[columns().indexOf(option.parentElement)][3](draft, Number(option.dataset.value));
        mark();
        commit(pad(draft.hour) + ':' + pad(draft.minute));
    };

    // Below the button, or above it when only there is room; on a short screen, wherever it fits.
    const place = () => {
        const rect = button.getBoundingClientRect();

        // The page was swapped (soft navigation), or the panel holding the field was closed.
        if (!wrap.isConnected || rect.width === 0) {
            close();

            return;
        }

        const gap = 6;
        const edge = 8;

        panel.style.maxHeight = (window.innerHeight - edge * 2) + 'px';

        const height = panel.offsetHeight;
        let top = rect.bottom + gap;

        if (top + height > window.innerHeight - edge) {
            top = rect.top - gap - height >= edge ? rect.top - gap - height : Math.max(edge, window.innerHeight - edge - height);
        }

        panel.style.top = top + 'px';
        panel.style.left = Math.max(edge, Math.min(rect.left, window.innerWidth - panel.offsetWidth - edge)) + 'px';
    };

    // Scrolling a column must not move the panel.
    const onScroll = (event) => {
        if (!panel.contains(event.target)) {
            place();
        }
    };

    function close() {
        if (!panel) {
            return;
        }

        popAway(panel);
        panel.remove();
        panel = null;
        button.setAttribute('aria-expanded', 'false');
        window.removeEventListener('resize', place);
        window.removeEventListener('scroll', onScroll, true);
        document.removeEventListener('click', closeOnOutsideClick, true);
    }

    function closeOnOutsideClick(event) {
        if (!wrap.contains(event.target) && !panel?.contains(event.target)) {
            close();
        }
    }

    const done = () => {
        close();
        button.focus({ preventScroll: true });
    };

    const onClick = (event) => {
        // The panel sits on <body>: a "click outside closes this" handler must not see it.
        event.stopPropagation();

        const target = event.target.closest('button');

        if (!target) {
            return;
        }

        if (target.dataset.value !== undefined) {
            pick(target);
        } else if (target.hasAttribute('data-clear')) {
            commit('');
            done();
        } else {
            // Done accepts what is highlighted, also when nothing was clicked.
            commit(pad(draft.hour) + ':' + pad(draft.minute));
            done();
        }
    };

    const onKeydown = (event) => {
        if (event.key === 'Escape') {
            // Only the list closes, not the modal behind it.
            event.preventDefault();
            event.stopPropagation();
            done();

            return;
        }

        if (event.key === 'Tab') {
            const stops = [...panel.querySelectorAll('button')].filter((item) => !item.hidden && item.tabIndex !== -1);

            if (event.target === stops[event.shiftKey ? 0 : stops.length - 1]) {
                button.focus({ preventScroll: true });
                close();
            }

            return;
        }

        const option = event.target.closest('[role="option"]');

        if (!option) {
            return;
        }

        if (event.key === 'Enter') {
            event.preventDefault();
            pick(option);
            done();

            return;
        }

        const index = columns().indexOf(option.parentElement);
        const next = {
            ArrowUp: () => option.previousElementSibling,
            ArrowDown: () => option.nextElementSibling,
            ArrowLeft: () => columns()[index - 1]?.querySelector('[aria-selected="true"]'),
            ArrowRight: () => columns()[index + 1]?.querySelector('[aria-selected="true"]'),
        }[event.key];

        if (!next) {
            return;
        }

        event.preventDefault();

        const target = next();

        if (target) {
            if (event.key === 'ArrowUp' || event.key === 'ArrowDown') {
                pick(target);
            }

            target.focus();
        }
    };

    const open = () => {
        const now = new Date();

        draft = parse(input.value) ?? { hour: now.getHours(), minute: now.getMinutes() };

        panel = document.createElement('div');
        panel.setAttribute('role', 'dialog');
        panel.setAttribute('aria-label', name);
        // Treated like a dropdown's list by the table toolbar (a click or focus in it is "inside").
        panel.dataset.selectList = '';
        panel.dataset.timePanel = '';
        panel.className = 'animate-pop fixed z-[95] w-56 overflow-auto rounded-2xl border border-gray-200 bg-white p-3 text-gray-700 shadow-card-lift dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200';
        panel.innerHTML = '<div class="grid grid-cols-3 gap-2">'
            + COLUMNS.map(([label, options]) => '<div role="listbox" aria-label="' + label + '" class="relative flex max-h-56 flex-col gap-0.5 overflow-y-auto p-0.5">'
                + options.map(([value, shown]) => '<button type="button" role="option" data-value="' + value + '">' + shown + '</button>').join('')
                + '</div>').join('')
            + '</div>'
            + '<div class="mt-2 flex items-center justify-between gap-2 border-t border-gray-100 pt-2.5 dark:border-gray-700">'
            + '<button type="button" data-clear class="' + FOOT_BUTTON + '">Clear</button>'
            + '<button type="button" data-done class="ml-auto ' + FOOT_BUTTON + '">Done</button>'
            + '</div>';
        panel.querySelector('[data-clear]').hidden = input.required;
        panel.addEventListener('click', onClick);
        panel.addEventListener('keydown', onKeydown);

        document.body.append(panel);
        mark();
        place();
        reveal();
        window.addEventListener('resize', place);
        window.addEventListener('scroll', onScroll, true);
        document.addEventListener('click', closeOnOutsideClick, true);
        button.setAttribute('aria-expanded', 'true');
        panel.querySelector('[aria-selected="true"]').focus({ preventScroll: true });
    };

    button.addEventListener('click', () => (panel ? close() : open()));

    button.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowDown' && !panel) {
            event.preventDefault();
            open();
        } else if (event.key === 'Escape' && panel) {
            event.stopPropagation();
            close();
        }
    });

    // A click on the field's label goes to the button, without opening the list.
    for (const label of labels) {
        label.addEventListener('click', (event) => {
            if (!wrap.contains(event.target)) {
                event.preventDefault();
                button.focus();
            }
        });
    }

    // Writing `input.value` fires no event, so the property itself is watched.
    const native = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');

    Object.defineProperty(input, 'value', {
        configurable: true,
        get() {
            return native.get.call(this);
        },
        set(value) {
            native.set.call(this, value);
            paint();
        },
    });

    input.addEventListener('input', paint);
    input.addEventListener('change', paint);
    // The values are back only after the reset event has run.
    input.form?.addEventListener('reset', () => setTimeout(paint));
    new MutationObserver(paint).observe(input, { attributes: true, attributeFilter: ['disabled', 'readonly', 'value'] });

    paint();
}

export function enhanceTimePickers(root = document) {
    root.querySelectorAll('input[type="time"]').forEach(enhanceTimePicker);
}

/** Give every time input on the page the app's list, now and for any added later. */
export function autoEnhanceTimePickers() {
    enhanceTimePickers(document);

    new MutationObserver((records) => {
        for (const record of records) {
            for (const node of record.addedNodes) {
                if (node.nodeType !== 1) {
                    continue;
                }

                if (node.matches('input[type="time"]')) {
                    enhanceTimePicker(node);
                } else {
                    enhanceTimePickers(node);
                }
            }
        }
    }).observe(document.body, { childList: true, subtree: true });
}
