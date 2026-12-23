/**
 * What a DataTable does when its data could not be loaded.
 *
 * DataTables' own answer is `alert('DataTables warning: ... Ajax error')`, a browser dialog that
 * blocks the page and tells the person nothing they can use. It is replaced for every table
 * (the setting is global, so a page only has to import this file):
 *
 *   - a 401 means the session is gone: the tab goes to the login page (ui/session-guard.js);
 *   - anything else is tried once more by itself after a moment (a hosting hiccup, a slow
 *     worker, a dropped connection usually passes at the second try);
 *   - if that fails too, a quiet notice with a *Try again* button sits above the table and goes
 *     away when the data arrives. The technical message goes to the console, for whoever looks.
 *
 * Page modules import it for the side effect; nothing here holds page state except two weak
 * sets keyed by the table's settings object, which die with the table.
 */
import DataTable from 'datatables.net-dt';
import { leaveToLogin } from './session-guard';

const RETRY_AFTER_MS = 1500;

// Tables that already had their one silent retry, and tables whose "data arrived" hook is set.
const retried = new WeakSet();
const watched = new WeakSet();

const NOTICE_CLASS = 'mb-3 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950/40 dark:text-red-200';
const BUTTON_CLASS = 'rounded-full bg-indigo-600 px-3.5 py-1.5 text-xs font-semibold text-white transition hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-gray-300 dark:focus:ring-gray-600';

const noticeOf = (settings) => settings.table?.closest?.('.dt-container')?.parentElement?.querySelector('[data-table-error]') ?? null;

const clearNotice = (settings) => noticeOf(settings)?.remove();

const showNotice = (settings) => {
    const container = settings.table?.closest?.('.dt-container');

    if (!container?.parentElement) {
        return;
    }

    clearNotice(settings);

    const notice = document.createElement('div');
    const text = document.createElement('p');
    const button = document.createElement('button');

    notice.dataset.tableError = '';
    notice.setAttribute('role', 'alert');
    notice.className = NOTICE_CLASS;
    text.textContent = 'The list could not be loaded. Check your connection and try again.';
    button.type = 'button';
    button.className = BUTTON_CLASS;
    button.textContent = 'Try again';
    button.addEventListener('click', () => {
        notice.remove();
        // A manual try earns the silent retry back.
        retried.delete(settings);
        settings.api.ajax.reload();
    });

    notice.append(text, button);
    container.parentElement.insertBefore(notice, container);
};

DataTable.ext.errMode = (settings, techNote, message) => {
    // Always keep the technical text where a developer can find it.
    console.warn(message);

    // Only a failed load needs the person's attention; other warnings are for the console.
    if (!settings?.api || !settings.jqXHR || !settings.ajax) {
        return;
    }

    if (settings.jqXHR.status === 401) {
        leaveToLogin();

        return;
    }

    // Once per table: the data arriving (any `xhr` carrying json) takes the notice away.
    if (!watched.has(settings)) {
        watched.add(settings);
        settings.api.on('xhr', (event, ctx, json) => {
            if (json) {
                clearNotice(settings);
                retried.delete(settings);
            }
        });
    }

    if (!retried.has(settings)) {
        retried.add(settings);
        setTimeout(() => {
            // The page may have been left meanwhile (soft navigation removes the table).
            if (settings.table?.isConnected) {
                settings.api.ajax.reload();
            }
        }, RETRY_AFTER_MS);

        return;
    }

    showNotice(settings);
};
