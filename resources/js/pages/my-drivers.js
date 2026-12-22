/**
 * My Drivers.
 *
 * The driver login link: "Copy link" puts it on the clipboard. Without https there is no clipboard, so the
 * link is left selected, to be copied by hand.
 *
 * "Generate" in the Give a PIN dialog fills its field with a random 6 digit PIN (DriverPass::PIN_LENGTH). It uses
 * the browser's secure random numbers and skips the easy ones the server refuses anyway (111111, 123456, 654321,
 * 123123, 121212: the same rule as DriverPass::weak), so a generated PIN is never turned down. Everything else on
 * the page is a plain form or a dialog.
 *
 * "Show PIN" / "Hide PIN" on a driver's card: the PIN is not in the page, the button asks the server for it (a POST) and
 * Hide puts the dots back.
 */
import { showToast } from '../ui/toast';

const PIN_LENGTH = 6;

// The same easy PINs as DriverPass::weak (PHP): repeated digit, a straight run up or down, a repeated block.
const weak = (pin) => /^(\d)\1+$/.test(pin)
    || '0123456789'.includes(pin)
    || '9876543210'.includes(pin)
    || /^(\d{2,3})\1$/.test(pin)
    || /^(\d{2})\1\1$/.test(pin);

// Digits from random bytes; bytes 250 and up are thrown away so no digit is likelier than another.
const digits = (count) => {
    let result = '';

    while (result.length < count) {
        crypto.getRandomValues(new Uint8Array(count * 2)).forEach((byte) => {
            if (byte < 250 && result.length < count) {
                result += String(byte % 10);
            }
        });
    }

    return result;
};

const randomPin = () => {
    let pin = digits(PIN_LENGTH);

    while (weak(pin)) {
        pin = digits(PIN_LENGTH);
    }

    return pin;
};

// Show PIN / Hide PIN on a driver's card. The PIN is not in the page: it is asked for when the button is pressed and
// dropped from the screen again on Hide (or when the page is left, since the card goes with it).
const MASK = '••••••';

const togglePin = async (button) => {
    const text = button.closest('div')?.querySelector('[data-pin-text]');

    if (!text || button.disabled) {
        return;
    }

    if (button.getAttribute('aria-pressed') === 'true') {
        text.textContent = MASK;
        button.textContent = button.dataset.show;
        button.setAttribute('aria-pressed', 'false');

        return;
    }

    button.disabled = true;

    try {
        const response = await fetch(button.dataset.pinReveal, {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                Accept: 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
            },
        });
        const payload = await response.json().catch(() => ({}));

        if (!response.ok || !payload.pin) {
            showToast(payload.message || 'The PIN could not be shown.', 'warning');

            return;
        }

        text.textContent = payload.pin;
        button.textContent = button.dataset.hide;
        button.setAttribute('aria-pressed', 'true');
    } catch {
        showToast('The PIN could not be shown.', 'warning');
    } finally {
        button.disabled = false;
    }
};

const start = () => {
    const button = document.querySelector('#page-root [data-driver-copy]');
    const field = document.querySelector('#page-root [data-driver-url]');

    if (button && field) {
        button.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(field.value);
                showToast('Link copied.', 'success');
            } catch {
                field.select();
                showToast('Copy the selected link by hand.', 'warning');
            }
        });
    }

    // One listener for every Give a PIN dialog of the page; it is removed when the page is left.
    const onClick = (event) => {
        const reveal = event.target.closest('#page-root [data-pin-reveal]');

        if (reveal) {
            togglePin(reveal);

            return;
        }

        const generate = event.target.closest('[data-pin-generate]');
        const input = generate?.closest('form')?.querySelector('[data-pin-input]');

        if (!input) {
            return;
        }

        input.value = randomPin();
        // The unsaved-changes prompt and any other listener hear it as typed.
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.focus();
        input.select();
    };

    document.addEventListener('click', onClick);
};

export default start;
