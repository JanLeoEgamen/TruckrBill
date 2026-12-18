/**
 * The master data pages (truckers, trucks, drivers, stores, rates, depots, truck types, GL accounts): one table with an
 * add / edit drawer and a delete confirmation. The columns come from the view (data-fields, NOT data-columns:
 * DataTables reads a table's data-* attributes as its own options);
 * a long list (data-paged) is paged by the server.
 */
import DataTable from 'datatables.net-dt';
import { initTableToolbar } from '../ui/table-toolbar';
import { clearFields, flagFields } from '../ui/field-errors';
import { initImportWizard } from '../ui/import-wizard';
import { showToast } from '../ui/toast';

const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (character) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;',
}[character]));

const emit = (event, detail) => window.dispatchEvent(new CustomEvent(event, { detail }));

const money = (value) => '₱' + Number(value).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

// The stored time is in the app's timezone: printed as it is, to the minute.
const minute = (value) => String(value ?? '').slice(0, 16);

const element = (tag, classes, ...children) => {
    const node = document.createElement(tag);
    node.className = classes;
    node.append(...children);

    return node;
};

// The History drawer: the row as the table has it, then every start date of its price, newest first,
// each with who added it and the corrections made to it.
const initHistory = (list, tableElement, table, send) => {
    const muted = 'text-xs text-gray-500 dark:text-gray-400';

    const version = (entry) => {
        const badge = list.dataset[entry.state];
        // Who added a rate, and when, is not known for every old one.
        const added = entry.added_at
            ? [[list.dataset.added, minute(entry.added_at)].join(' '), entry.added_by?.trim()]
            : [];

        return element('li', 'px-3 py-2.5',
            element('div', 'flex items-center justify-between gap-x-3',
                element('span', 'font-semibold text-gray-900 dark:text-white', money(entry.amount)),
                ...(badge ? [element('span', entry.state === 'current'
                    ? 'rounded-full bg-accent px-2 py-0.5 text-xs font-medium text-accent-on'
                    : 'rounded-full border border-gray-200 px-2 py-0.5 text-xs font-medium text-gray-600 dark:border-gray-600 dark:text-gray-300', badge)] : [])),
            element('div', `mt-0.5 ${muted}`, [`${list.dataset.from} ${entry.effective_date}`, ...added].filter(Boolean).join(' · ')),
            ...entry.changes.map((change) => element('div', 'mt-1.5 flex flex-wrap items-baseline justify-between gap-x-3 border-l-2 border-gray-200 pl-2 dark:border-gray-600',
                element('span', 'text-gray-500 dark:text-gray-400', `${money(change.old_amount)} → `,
                    element('span', 'font-medium text-gray-900 dark:text-white', money(change.new_amount))),
                element('span', muted, [minute(change.changed_at), change.changed_by?.trim()].filter(Boolean).join(' · ')))),
            // Sent only to someone who may edit. Handled like a row's buttons (data-row-action).
            ...(entry.edit_url ? [element('div', 'mt-2 flex justify-end gap-2',
                action('edit', list.dataset.edit, 'text-indigo-600 border-gray-200 hover:bg-indigo-50 focus:ring-indigo-300 dark:border-gray-600 dark:text-indigo-400 dark:hover:bg-indigo-900/30',
                    { editUrl: entry.edit_url, updateUrl: entry.update_url }),
                action('delete', list.dataset.delete, 'text-red-600 border-red-200 hover:bg-red-50 focus:ring-red-300 dark:border-red-900 dark:text-red-400 dark:hover:bg-red-900/30',
                    { deleteUrl: entry.delete_url }))] : []));
    };

    const action = (name, label, colours, data) => {
        const button = element('button', `rounded-full border px-3 py-1 text-xs font-medium transition focus:outline-none focus:ring-2 ${colours}`, label);
        button.type = 'button';
        Object.assign(button.dataset, { rowAction: name, ...data });

        return button;
    };

    const note = (text) => list.replaceChildren(element('li', 'px-3 py-2.5 text-gray-500 dark:text-gray-400', text));

    // Only the answer of the row opened last is drawn.
    let opened = 0;

    tableElement.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-history-url]');

        if (!button) {
            return;
        }

        const record = table.row(button.closest('tr')).data();
        const request = ++opened;

        document.querySelectorAll('[data-history-field]').forEach((field) => {
            const value = record[field.dataset.historyField] ?? '';
            let text = String(value);

            if (text !== '' && field.dataset.historyField === 'amount') {
                text = money(value);
            } else if (field.dataset.type === 'date') {
                text = text.slice(0, 10);
            }

            field.textContent = text || '—';
        });

        note(list.dataset.loading);
        emit('open-drawer', 'rate-history-drawer');

        const { ok, payload } = await send(button.dataset.historyUrl, {});

        if (request !== opened) {
            return;
        }

        if (!ok) {
            note(payload.message ?? 'Unable to load the history.');

            return;
        }

        list.replaceChildren(...payload.versions.map(version));
    });
};

const start = ({ signal } = {}) => {
    const tableElement = document.querySelector('#masterlist-table');

    if (!tableElement) {
        return;
    }

    const paged = tableElement.dataset.paged === '1';
    const columns = JSON.parse(tableElement.dataset.fields);

    const cell = (column) => (value, type) => {
        let text = value ?? '';

        if (text !== '' && column.type === 'date') {
            text = String(text).slice(0, 10);
        }

        if (type !== 'display') {
            return text;
        }

        return text === '' ? '<span class="text-gray-400">—</span>' : escapeHtml(text);
    };

    // The # cell: the position in the current sort and search, continuous across pages.
    let rowNumbers = new Map();

    const numberCell = (data, type, row, meta) => String(paged
        ? meta.settings.displayStart + meta.row + 1
        : rowNumbers.get(meta.row) ?? meta.row + 1);

    // The dropdowns of the toolbar's Filter: sent with every request, so the server does the narrowing.
    const filters = [...document.querySelectorAll('#page-root [data-filter]')];

    const table = new DataTable(tableElement, {
        processing: true,
        serverSide: paged,
        autoWidth: false,
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        order: [[1, 'asc']],
        layout: { topStart: null, topEnd: null, bottomStart: ['info', 'pageLength'], bottomEnd: 'paging' },
        language: {
            lengthMenu: '_MENU_ per page',
            infoEmpty: 'No rows to show',
            infoFiltered: '(filtered from _MAX_ rows)',
            emptyTable: 'No data available yet',
        },
        ajax: {
            url: tableElement.dataset.endpoint,
            data: (data) => {
                const chosen = filters.filter((select) => select.value !== '');

                if (chosen.length) {
                    data.filter = Object.fromEntries(chosen.map((select) => [select.dataset.filter, select.value]));
                } else {
                    delete data.filter;
                }
            },
        },
        columns: [
            { data: null, orderable: false, searchable: false, className: 'w-12', render: numberCell },
            ...columns.map((column) => ({ data: column.data, defaultContent: '', render: cell(column) })),
            { data: 'action', orderable: false, searchable: false, className: 'whitespace-nowrap text-right' },
        ],
    });

    initTableToolbar(table);
    filters.forEach((select) => select.addEventListener('change', () => table.ajax.reload()));

    if (!paged) {
        table.on('preDraw', () => {
            rowNumbers = new Map(
                table.rows({ search: 'applied', order: 'applied' }).indexes().toArray()
                    .map((index, position) => [index, position + 1]),
            );
        });
    }

    const send = async (url, options) => {
        try {
            const response = await fetch(url, { ...options, headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } });

            return { ok: response.ok, payload: await response.json().catch(() => ({})) };
        } catch (error) {
            return { ok: false, payload: { message: 'The request could not be sent. Check your connection.' } };
        }
    };

    // Rates only: the History button of a row. Before the check below: someone who may only look has it too.
    const historyList = document.querySelector('#rate-history-list');

    if (historyList) {
        initHistory(historyList, tableElement, table, send);
    }

    const createForm = document.querySelector('#create-record-form');

    // Someone who may only look has no forms on the page.
    if (!createForm) {
        return;
    }

    const editForm = document.querySelector('#edit-record-form');

    // Stores and depots: a map under the coordinates to drop the pin on. Downloaded only when a form has one
    // (MapLibre is big), and only if maps are switched on (the view leaves the picker out otherwise).
    if (document.querySelector('[data-pin-picker]')) {
        import('../ui/pin-picker').then((picker) => {
            if (!signal?.aborted) {
                picker.default({ signal });
            }
        });
    }

    const deleteForm = document.querySelector('#delete-modal-form');
    const deleteErrors = document.querySelector('#delete-modal-errors');
    const confirmButton = document.querySelector('#save-modal-button');
    const errorsOf = (form) => document.querySelector(form === createForm ? '#create-record-errors' : '#edit-record-errors');

    const showErrors = (element, payload) => {
        const list = payload?.errors ? Object.values(payload.errors).flat() : (payload?.message ? [payload.message] : []);

        element.innerHTML = list.map((message) => '<div>' + escapeHtml(message) + '</div>').join('');
        element.classList.toggle('hidden', list.length === 0);
    };

    document.querySelector('#create-record')?.addEventListener('click', () => {
        createForm.reset();
        showErrors(errorsOf(createForm), {});
        clearFields(createForm);
        emit('open-drawer', createForm.dataset.drawer);
    });

    // Row buttons are drawn by DataTables, so they are handled on the table itself; the dates in the
    // History drawer have the same two.
    const rowAction = async (event) => {
        const button = event.target.closest('[data-row-action]');

        if (!button || button.disabled) {
            return;
        }

        if (button.dataset.rowAction === 'delete') {
            deleteForm.action = button.dataset.deleteUrl;
            showErrors(deleteErrors, {});
            emit('close-drawer', 'rate-history-drawer');
            emit('open-modal', 'delete-confirmation-modal');

            return;
        }

        button.disabled = true;

        const { ok, payload } = await send(button.dataset.editUrl, {});

        button.disabled = false;

        if (!ok) {
            showToast(payload.message ?? 'Unable to load this record.', 'error');

            return;
        }

        editForm.action = button.dataset.updateUrl;

        for (const field of editForm.elements) {
            if (field.name && !field.name.startsWith('_')) {
                field.value = payload[field.name] ?? '';
                field.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }

        showErrors(errorsOf(editForm), {});
        clearFields(editForm);
        emit('close-drawer', 'rate-history-drawer');
        emit('open-drawer', editForm.dataset.drawer);
    };

    tableElement.addEventListener('click', rowAction);
    historyList?.addEventListener('click', rowAction);

    // Saving asks first; the form waits here.
    let waiting = null;

    [createForm, editForm].forEach((form) => {
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            showErrors(errorsOf(form), {});
            clearFields(form);
            waiting = form;

            document.querySelector('#save-modal-title').textContent = form.dataset.confirmTitle;
            document.querySelector('#save-modal-message').textContent = form.dataset.confirmMessage;
            confirmButton.textContent = form.dataset.confirmLabel;
            document.querySelector('#save-modal-subject')?.classList.add('hidden');

            emit('open-modal', 'edit-confirmation-modal');
        });
    });

    confirmButton.addEventListener('click', async () => {
        const form = waiting;

        if (!form) {
            return;
        }

        waiting = null;
        confirmButton.disabled = true;

        const { ok, payload } = await send(form.action, { method: 'POST', body: new FormData(form) });

        confirmButton.disabled = false;
        emit('close-modal', 'edit-confirmation-modal');

        if (!ok) {
            showErrors(errorsOf(form), payload);
            flagFields(form, payload.errors);

            return;
        }

        emit('close-drawer', form.dataset.drawer);
        showToast(payload.message);
        table.ajax.reload(null, false);
    });

    // Stores only: get them from the company customer list. A preview first, then the person confirms.
    const syncForm = document.querySelector('#sync-stores-form');

    if (syncForm) {
        const summary = document.querySelector('#sync-stores-summary');
        const errors = document.querySelector('#sync-stores-errors');
        const submit = document.querySelector('#sync-stores-submit');
        let syncing = false;

        const runSync = async (preview) => {
            if (syncing) {
                return;
            }

            syncing = true;
            submit.disabled = true;
            showErrors(errors, {});
            summary.textContent = preview ? syncForm.dataset.checking : syncForm.dataset.syncing;

            const body = new FormData(syncForm);

            body.set('preview', preview ? '1' : '0');

            const { ok, payload } = await send(syncForm.action, { method: 'POST', body });

            syncing = false;

            if (!ok) {
                summary.textContent = '';
                showErrors(errors, payload.message ? payload : { message: syncForm.dataset.failed });

                return;
            }

            if (preview) {
                summary.textContent = payload.message;
                submit.disabled = false;

                return;
            }

            emit('close-modal', 'sync-stores-modal');
            showToast(payload.message);
            table.ajax.reload();
        };

        document.querySelector('#sync-stores').addEventListener('click', () => {
            emit('open-modal', 'sync-stores-modal');
            runSync(true);
        });

        syncForm.addEventListener('submit', (event) => {
            event.preventDefault();
            runSync(false);
        });
    }

    // Rates and the salary matrix: from an Excel file (the Import button and its modal).
    initImportWizard({ name: 'import-records', send, showErrors, reload: () => table.ajax.reload() });

    deleteForm.addEventListener('submit', async (event) => {
        event.preventDefault();

        const button = document.querySelector('#delete-modal-button');

        button.disabled = true;

        const { ok, payload } = await send(deleteForm.action, { method: 'POST', body: new FormData(deleteForm) });

        button.disabled = false;

        if (!ok) {
            showErrors(deleteErrors, payload);

            return;
        }

        emit('close-modal', 'delete-confirmation-modal');
        showToast(payload.message);
        table.ajax.reload(null, false);
    });
};

export default start;
