/**
 * A field that failed validation shakes and is outlined in red until it is changed.
 *
 * Covered without any wiring, on every page:
 *   - the browser's own validation (required, email, ...): its `invalid` event;
 *   - errors the server printed on a reloaded page (<x-input-error>, sign in and Profile).
 * A form saved by AJAX calls flagFields(form, payload.errors) after a refusal, and
 * clearFields(form) before it sends again or fills the form with another record.
 *
 * The look is `[data-invalid]` / `.field-shake` in app.css; with reduced motion only the red stays.
 */
const CONTROLS = 'input:not([type="hidden"]), select, textarea';

// Long enough for the animation and its delay, so a form that is reopened does not shake again.
const SHAKE_MS = 700;

// What the person sees of a control: the pickers and the app's dropdown hide the real one.
const faceOf = (control) => {
    const picker = control.closest('[data-checkbox-picker]');

    if (picker) {
        return picker.querySelector(':scope > [role="button"]') ?? picker;
    }

    if (control.tagName === 'SELECT' && control.dataset.menuReady) {
        return control.parentElement.querySelector(':scope > button') ?? control;
    }

    return control.classList.contains('sr-only') ? control.parentElement : control;
};

const unflag = (face) => {
    face.removeAttribute('data-invalid');
    face.removeAttribute('aria-invalid');
    face.classList.remove('field-shake');
};

export const flagField = (control) => {
    const face = faceOf(control);

    face.setAttribute('data-invalid', '');
    face.setAttribute('aria-invalid', 'true');

    // Off, a reflow, on again: a second refusal shakes a second time.
    face.classList.remove('field-shake');
    void face.offsetWidth;
    face.classList.add('field-shake');
    window.setTimeout(() => face.classList.remove('field-shake'), SHAKE_MS);

    return face;
};

export const clearFields = (root) => root.querySelectorAll('[data-invalid]').forEach(unflag);

/**
 * Shake the fields named in Laravel's `errors` object. "roles" and "roles.0" are both the control
 * named roles[]. Returns the controls found, in page order.
 */
export const flagFields = (form, errors) => {
    const wanted = new Set(Object.keys(errors ?? {}).map((key) => key.split('.')[0]));
    const found = [...form.querySelectorAll(CONTROLS)].filter((control) => wanted.delete(control.name.replace(/\[\]$/, '')));
    const faces = found.map(flagField);

    faces[0]?.scrollIntoView({ block: 'nearest' });

    return found;
};

// `invalid` does not bubble, hence capture.
document.addEventListener('invalid', (event) => flagField(event.target), true);

// Being corrected: the red goes.
['input', 'change'].forEach((type) => document.addEventListener(type, (event) => {
    if (event.target instanceof Element && event.target.matches(CONTROLS)) {
        unflag(faceOf(event.target));
    }
}, true));

// Errors the server printed with the page: the control is beside its message.
const flagPrinted = () => document.querySelectorAll('[data-field-error]').forEach((message) => {
    const control = message.parentElement.querySelector(CONTROLS);

    if (control) {
        flagField(control);
    }
});

flagPrinted();
// A form sent in the background swaps the page in (ui/soft-nav.js).
document.addEventListener('soft-nav:load', flagPrinted);
