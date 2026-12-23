/*
 * The dashboard's delivery calendar: the month arrows and "Today" load the new month in the background and
 * swap only the calendar, so the rest of the page (and the scroll) stays where it is. The links keep their
 * real addresses, so without this script (or when the request fails) they open the dashboard on that month.
 * The click is caught on the box, which stays, so it keeps working after every swap.
 */
const start = ({ signal } = {}) => {
    const box = document.querySelector('#page-root [data-dash-calendar]');

    if (!box) {
        return;
    }

    let request = null;

    box.addEventListener('click', async (event) => {
        const link = event.target.closest?.('a[data-cal-nav]');

        if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }

        event.preventDefault();

        // A second press while one is loading replaces it: only the last month asked for is drawn.
        request?.abort();

        const mine = new AbortController();
        request = mine;

        const month = new URL(link.href, location.origin).searchParams.get('month');
        const url = box.dataset.url + (month ? '?month=' + encodeURIComponent(month) : '');
        const which = link.dataset.calNav;

        box.setAttribute('aria-busy', 'true');
        box.querySelector('[data-cal-grid]')?.classList.add('opacity-50');

        try {
            const response = await fetch(url, {
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' },
                credentials: 'same-origin',
                signal: mine.signal,
            });

            if (!response.ok) {
                throw new Error('calendar ' + response.status);
            }

            const fresh = new DOMParser().parseFromString(await response.text(), 'text/html').querySelector('[data-dash-calendar]');

            // A sign-in page (session ended) has no calendar: let the link do it the long way.
            if (!fresh) {
                throw new Error('no calendar in the reply');
            }

            box.innerHTML = fresh.innerHTML;

            // The pressed button was replaced: give its twin the focus, or a keyboard user loses their place.
            box.querySelector('[data-cal-nav="' + which + '"]')?.focus({ preventScroll: true });
        } catch (error) {
            if (error.name === 'AbortError' || signal?.aborted) {
                return;
            }

            window.location.assign(link.href);
        } finally {
            if (request === mine) {
                request = null;
                box.removeAttribute('aria-busy');
            }
        }
    }, { signal });

    signal?.addEventListener('abort', () => request?.abort());
};

export default start;
