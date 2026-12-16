/**
 * The three step "Import from Excel" modal (Rates, Salary matrix): 1 the template, 2 the file ("Check file" reads it and
 * saves nothing: preview=1), 3 review what it would do and confirm (the same file is sent again with
 * preview=0).
 *
 * `name` is the id prefix of the page's button, form and boxes (`#<name>`, `#<name>-form`, ...); the steps
 * are the `data-import-*` markup. The request helpers are the page's own. A page without the button does
 * nothing.
 */
import { showToast } from './toast';
import { forgetChanges } from './unsaved-guard';

const emit = (event, detail) => window.dispatchEvent(new CustomEvent(event, { detail }));

// Built with textContent, so nothing from the file is read as HTML.
const element = (tag, classes, text = '') => {
    const node = document.createElement(tag);

    node.className = classes;
    node.textContent = text;

    return node;
};

export const initImportWizard = ({ name, send, showErrors, reload }) => {
    const form = document.querySelector('#' + name + '-form');

    if (!form) {
        return;
    }

    const find = (part) => document.querySelector('#' + name + '-' + part);
    const errors = find('errors');
    const file = find('file');
    const submit = find('submit');
    const next = find('next');
    const back = find('back');
    const summary = find('summary');
    const details = find('details');
    const preview = form.elements.preview;

    const dotNow = ['bg-accent', 'text-accent-on'];
    const dotDone = ['bg-indigo-600', 'text-white'];
    const dotTodo = ['bg-gray-200', 'text-gray-600', 'dark:bg-gray-700', 'dark:text-gray-300'];

    let step = 1;
    let sending = false;

    // The button to press next hops (app.css, [data-nudge]): "Check file" once a file is in, "Confirm import" after the review.
    const hintNext = () => submit.toggleAttribute('data-nudge', step === 3 || (step === 2 && file.files.length > 0));

    const goTo = (wanted) => {
        step = Math.min(Math.max(wanted, 1), 3);

        form.querySelectorAll('[data-import-step]').forEach((section) => {
            section.classList.toggle('hidden', Number(section.dataset.importStep) !== step);
        });

        document.querySelectorAll('[data-overlay="' + form.dataset.modal + '"] [data-import-stepper]').forEach((item) => {
            const number = Number(item.dataset.importStepper);
            const dot = item.querySelector('[data-import-dot]');
            const label = item.querySelector('[data-import-name]');

            dot.classList.remove(...dotNow, ...dotDone, ...dotTodo);
            dot.classList.add(...(number === step ? dotNow : number < step ? dotDone : dotTodo));
            dot.textContent = number < step ? '✓' : String(number);

            // Only the current step keeps its name on a phone; every name shows from `sm` up.
            label.classList.toggle('font-semibold', number === step);
            label.classList.toggle('text-gray-900', number === step);
            label.classList.toggle('dark:text-white', number === step);
        });

        back.classList.toggle('hidden', step === 1);
        next.classList.toggle('hidden', step !== 1);
        submit.classList.toggle('hidden', step === 1);
        submit.textContent = step === 3 ? submit.dataset.confirmLabel : submit.dataset.checkLabel;
        hintNext();
    };

    document.querySelector('#' + name)?.addEventListener('click', () => {
        form.reset();
        forgetChanges(form);
        showErrors(errors, {});
        goTo(1);
        emit('open-modal', form.dataset.modal);
    });

    next.addEventListener('click', () => goTo(step + 1));
    file.addEventListener('change', hintNext);
    back.addEventListener('click', () => {
        showErrors(errors, {});
        goTo(step - 1);
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();

        // Enter on the first step only moves on.
        if (step === 1) {
            goTo(2);

            return;
        }

        // A second click while the file is being read would import it twice.
        if (sending) {
            return;
        }

        if (!file.files.length) {
            goTo(2);
            showErrors(errors, { message: form.dataset.chooseFile });

            return;
        }

        const checking = step === 2;

        sending = true;
        submit.disabled = true;
        back.disabled = true;
        submit.textContent = checking ? submit.dataset.checkingLabel : submit.dataset.savingLabel;
        preview.value = checking ? '1' : '0';
        showErrors(errors, {});

        const { ok, payload } = await send(form.action, { method: 'POST', body: new FormData(form) });

        sending = false;
        submit.disabled = false;
        back.disabled = false;

        if (!ok) {
            // Nothing was imported: back to the file, with one line per row to fix.
            goTo(2);
            showErrors(errors, payload.errors || payload.message ? payload : { message: form.dataset.failed });

            return;
        }

        if (checking) {
            summary.textContent = payload.message;
            details.replaceChildren(...(payload.details ?? []).map(([rate, change]) => {
                const row = element('li', 'flex flex-wrap justify-between gap-x-3 py-1.5');

                row.append(
                    element('span', 'text-gray-700 dark:text-gray-200', rate),
                    element('span', 'ml-auto tabular-nums text-gray-900 dark:text-white', change),
                );

                return row;
            }));
            goTo(3);

            return;
        }

        forgetChanges(form);
        emit('close-modal', form.dataset.modal);
        showToast(payload.message);
        reload();
    });
};
