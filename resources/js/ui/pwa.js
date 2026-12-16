/**
 * Installing the app on a phone or a desktop (docs/frontend.md, "Installable app").
 *
 *   - Registers the service worker (public/sw.js), which gives the app its offline page and keeps the built
 *     CSS / JS on the device. A browser only installs a site that has one.
 *   - Shows the "Install app" row of the account menu (`[data-pwa-install]`, hidden until now) when the
 *     browser says the app can be installed, and runs the install when it is clicked. Android and desktop
 *     Chrome / Edge send `beforeinstallprompt`; iOS Safari never does and has no install button to call, so
 *     there the row only explains the Share menu.
 *   - Does the same for the floating banner of the landing and sign in pages (`<x-install-banner>`,
 *     `[data-pwa-banner]`), which "Not now" (`[data-pwa-dismiss]`) keeps away for a week in this browser.
 *   - Stays hidden inside the installed app itself, and once the install is done.
 *
 * Loaded on every page through app.js, like the theme switch. The account menu is part of the shell, which a
 * soft navigation never replaces, so the row is bound once, with one delegated listener.
 */
import { showToast } from './toast';

const isInstalledApp = () => window.matchMedia?.('(display-mode: standalone)').matches || window.navigator.standalone === true;

// iPadOS says it is a Mac, but a Mac has no touch screen.
const isIos = () => /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);

let offer = null;

const rows = () => document.querySelectorAll('[data-pwa-install]');

const KEY = 'truckrbill.pwa.dismissed';
const QUIET_DAYS = 7;

// "Not now" was pressed within the last week (storage can throw: then the banner just shows).
const dismissed = () => {
    try {
        return Date.now() - Number(localStorage.getItem(KEY) || 0) < QUIET_DAYS * 86400000;
    } catch (error) {
        return false;
    }
};

const show = (visible) => {
    rows().forEach((row) => row.classList.toggle('hidden', !visible));
    // The banner's own Install button is one of the rows above; the banner around it also respects "Not now".
    document.querySelectorAll('[data-pwa-banner]').forEach((banner) => banner.classList.toggle('hidden', !visible || dismissed()));
};

if ('serviceWorker' in navigator) {
    // After the page has loaded, so that the first paint never waits for it. Fails quietly where it cannot
    // work (plain http on a real address, a private window): the site is a normal one then.
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch(() => {});
    });
}

if (!isInstalledApp()) {
    window.addEventListener('beforeinstallprompt', (event) => {
        // Keep the browser's own mini bar away: the person decides from the menu.
        event.preventDefault();
        offer = event;
        show(true);
    });

    window.addEventListener('appinstalled', () => {
        offer = null;
        show(false);
    });

    if (isIos()) {
        show(true);
    }
}

document.addEventListener('click', async (event) => {
    if (event.target.closest('[data-pwa-dismiss]')) {
        try {
            localStorage.setItem(KEY, String(Date.now()));
        } catch (error) {
            // The banner is only hidden for this visit then.
        }

        document.querySelectorAll('[data-pwa-banner]').forEach((banner) => banner.classList.add('hidden'));

        return;
    }

    if (!event.target.closest('[data-pwa-install]')) {
        return;
    }

    if (offer) {
        const prompt = offer;

        // A prompt can be used once, whatever the answer: if the person says no, the browser sends a new
        // `beforeinstallprompt` later and the row comes back.
        offer = null;
        show(false);
        prompt.prompt();
        await prompt.userChoice.catch(() => null);

        return;
    }

    if (isIos()) {
        showToast('To install: tap the Share button, then Add to Home Screen.');
    }
});
