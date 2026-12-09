/**
 * Audit Trail: the search and filters reload the list with AJAX, no page load.
 *
 * The page is still a plain GET form (works without this script, and a filtered URL can be
 * bookmarked). Here the form's `submit`, the search box (after a short pause), the filter fields
 * and the pager links fetch the same URL with `X-Requested-With`, and the controller answers with
 * only the list and pager (`audit-logs/results.blade.php`), which replaces #audit-results. The
 * address bar follows (`replaceState`), so a reload keeps the filters. A newer request aborts the
 * older one; a failed one keeps the old list and says so.
 */
import { showToast } from '../ui/toast';

const start = () => {
    const root = document.querySelector('#audit-root');
    const form = root?.querySelector('[data-filter-form]');
    const results = root?.querySelector('#audit-results');

    if (!form || !results) {
        return;
    }

    const exportLink = document.querySelector('#audit-export');
    const filterFields = [...form.querySelectorAll('select[name], input[type="date"][name]')];
    let controller = null;
    let timer = null;

    // The form's values without the empty ones (the same as the server's array_filter), plus the
    // page size, which is not a form field but must survive a new search. Always page 1.
    const urlFor = () => {
        const params = new URLSearchParams();

        new FormData(form).forEach((value, key) => {
            if (value !== '') {
                params.set(key, value);
            }
        });

        const perPage = new URLSearchParams(window.location.search).get('per_page');

        if (perPage) {
            params.set('per_page', perPage);
        }

        const query = params.toString();

        return form.action + (query ? '?' + query : '');
    };

    // The badges and the Clear filters link say what is applied; keep them true after a request.
    const syncBar = () => {
        const filters = filterFields.filter((field) => field.value !== '').length;
        const applied = filters + (form.elements.q.value !== '' ? 1 : 0);
        const any = applied > 0 || form.querySelector('[data-filter-hidden]') !== null;

        const badge = (name, count) => {
            const element = root.querySelector('[data-badge="' + name + '"]');

            if (element) {
                element.textContent = count;
                element.classList.toggle('hidden', count === 0);
            }
        };

        badge('filters', filters);
        badge('applied', applied);
        form.querySelector('[data-clear]')?.classList.toggle('hidden', !any);
    };

    const load = async (url, { scroll = false } = {}) => {
        controller?.abort();

        const mine = new AbortController();

        controller = mine;
        results.classList.add('opacity-50');
        results.setAttribute('aria-busy', 'true');

        try {
            const response = await fetch(url, {
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' },
                credentials: 'same-origin',
                signal: mine.signal,
            });

            if (!response.ok) {
                throw new Error('status ' + response.status);
            }

            results.innerHTML = await response.text();

            // The server may have moved to the last page; its URL is the one to show.
            history.replaceState(history.state, '', response.url || url);

            const fresh = results.querySelector('[data-export-url]');

            if (exportLink && fresh) {
                exportLink.href = fresh.dataset.exportUrl;
            }

            if (scroll) {
                results.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        } catch (error) {
            // A newer request replaced this one: it will finish the job.
            if (error?.name === 'AbortError') {
                return;
            }

            showToast(root.dataset.failed, 'error');
        }

        if (controller === mine) {
            results.classList.remove('opacity-50');
            results.removeAttribute('aria-busy');
        }
    };

    const reload = () => {
        clearTimeout(timer);
        syncBar();
        load(urlFor());
    };

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        reload();
    });

    // Typing waits for a pause; a select or a date applies at once.
    form.elements.q.addEventListener('input', () => {
        clearTimeout(timer);
        timer = setTimeout(reload, 350);
    });

    filterFields.forEach((field) => field.addEventListener('change', reload));

    // Clear filters: empty everything (and forget the "one person" filter), then reload.
    form.querySelector('[data-clear] a')?.addEventListener('click', (event) => {
        event.preventDefault();
        form.elements.q.value = '';
        filterFields.forEach((field) => { field.value = ''; });
        form.querySelectorAll('[data-filter-hidden]').forEach((input) => input.remove());
        reload();
    });

    // The pager and the rows-per-page links: the same list, another page, no reload.
    results.addEventListener('click', (event) => {
        const link = event.target.closest('nav a[href]');

        if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }

        event.preventDefault();
        load(link.href, { scroll: true });
    });
};

export default start;
