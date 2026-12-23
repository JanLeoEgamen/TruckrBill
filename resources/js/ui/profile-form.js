/**
 * Alpine data of the Profile page's two forms (resources/views/profile/partials/*): the checks that tell
 * the person what is wrong BEFORE the round trip, and whether anything has changed.
 *
 *   profileForm(saved, typed, text)  - name and email: Save is on only when something changed, messages
 *                                      appear once a field has been left (or on Save), "Discard" goes back.
 *   passwordForm(text)               - current / new / confirm: the same, plus "not the password in use".
 *
 * The rules mirror the server's (App\Support\ProfileRules, PasswordController, AppServiceProvider), with
 * the same Unicode classes, so a field is never marked fine for something the server then refuses. The
 * server stays the judge: its own message (printed with the page) shows until the field is changed.
 * A form is `novalidate`: these messages replace the browser's bubbles, which cannot be styled or worded.
 *
 * Loaded on every page (app.js) so a soft visit to Profile finds it registered; it binds nothing itself.
 */
import Alpine from 'alpinejs';
import { flagField } from './field-errors';
import { passwordLevel } from './password-field';

const NAME = /^[\p{L}\p{M}][\p{L}\p{M} .'’-]*$/u;
const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;

// What the server stores: spaces trimmed and collapsed.
const tidy = (value) => String(value ?? '').replace(/\s+/g, ' ').trim();

// Takes the person to the first field that is wrong, with the same shake as every other form.
const point = (form, name) => {
    const control = form.elements[name];

    if (control) {
        control.focus({ preventScroll: false });
        flagField(control);
    }
};

Alpine.data('profileForm', (saved, typed, text) => ({
    saved,
    values: { ...typed },
    touched: {},
    edited: {},

    value(name) {
        const value = tidy(this.values[name]);

        return name === 'email' ? value.toLowerCase() : value;
    },

    get dirty() {
        return Object.keys(this.saved).some((name) => this.value(name) !== this.saved[name]);
    },

    // '' while the field is fine or has not been left yet.
    error(name) {
        if (!this.touched[name]) {
            return '';
        }

        const value = this.value(name);

        if (name === 'email') {
            if (!value) {
                return text.email_required;
            }

            return value.length > 255 || !EMAIL.test(value) ? text.email_invalid : '';
        }

        if (!value) {
            return text[`${name}_required`];
        }

        return value.length > 100 || !NAME.test(value) ? text.name_invalid : '';
    },

    // The server's own message (printed with the page) goes as soon as the field is touched again.
    changed(name) {
        this.edited[name] = true;
    },

    submit(event) {
        Object.keys(this.saved).forEach((name) => {
            this.touched[name] = true;
        });

        const wrong = Object.keys(this.saved).find((name) => this.error(name));

        if (wrong || !this.dirty) {
            event.preventDefault();

            if (wrong) {
                point(event.target, wrong);
            }
        }
    },

    discard() {
        this.values = { ...this.saved };
        this.touched = {};
        // The page may have printed a server message for what was typed: it no longer applies.
        Object.keys(this.saved).forEach((name) => {
            this.edited[name] = true;
        });
    },
}));

Alpine.data('passwordForm', (text) => ({
    // What is typed, read from the form on every keystroke (the fields are <x-password-input>s with an
    // Alpine scope of their own, so this scope cannot x-model them).
    typed: { current_password: '', password: '', password_confirmation: '' },
    touched: {},
    edited: {},

    sync(event) {
        const name = event?.target?.name;

        if (name in this.typed) {
            this.typed[name] = event.target.value;
            this.edited[name] = true;
        }
    },

    leave(event) {
        const name = event.target?.name;

        if (name in this.typed) {
            this.touched[name] = true;
        }
    },

    error(name) {
        if (!this.touched[name]) {
            return '';
        }

        const { current_password: current, password: next, password_confirmation: again } = this.typed;

        if (name === 'current_password') {
            return current ? '' : text.current_required;
        }

        if (name === 'password') {
            if (!next) {
                return text.next_required;
            }

            if (passwordLevel(next) < 2) {
                return text.next_weak;
            }

            return next === current ? text.next_same : '';
        }

        if (!again) {
            return text.confirm_required;
        }

        return again === next ? '' : text.mismatch;
    },

    submit(event) {
        // A password manager may fill a field without any key being pressed: read what is really there.
        Object.keys(this.typed).forEach((name) => {
            this.typed[name] = event.target.elements[name]?.value ?? this.typed[name];
            this.touched[name] = true;
        });

        const wrong = Object.keys(this.typed).find((name) => this.error(name));

        if (wrong) {
            event.preventDefault();
            point(event.target, wrong);
        }
    },
}));
