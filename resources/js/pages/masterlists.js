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

const start = () => {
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

    const createForm = document.querySelector('#create-record-form');

    // Someone who may only look has no forms on the page.
    if (!createForm) {
        return;
    }

    const editForm = document.querySelector('#edit-record-form');
    const deleteForm = document.querySelector('#delete-modal-form');
    const deleteErrors = document.querySelector('#delete-modal-errors');
    const confirmButton = document.querySelector('#save-modal-button');
    const errorsOf = (form) => document.querySelector(form === createForm ? '#create-record-errors' : '#edit-record-errors');

    const showErrors = (element, payload) => {
        const list = payload?.errors ? Object.values(payload.errors).flat() : (payload?.message ? [payload.message] : []);

        element.innerHTML = list.map((message) => '<div>' + escapeHtml(message) + '</div>').join('');
        element.classList.toggle('hidden', list.length === 0);
    };

    const send = async (url, options) => {
        try {
            const response = await fetch(url, { ...options, headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } });

            return { ok: response.ok, payload: await response.json().catch(() => ({})) };
        } catch (error) {
            return { ok: false, payload: { message: 'The request could not be sent. Check your connection.' } };
        }
    };

    document.querySelector('#create-record')?.addEventListener('click', () => {
        createForm.reset();
        showErrors(errorsOf(createForm), {});
        clearFields(createForm);
        emit('open-drawer', createForm.dataset.drawer);
    });

    // Row buttons are drawn by DataTables, so they are handled on the table itself.
    tableElement.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-row-action]');

        if (!button || button.disabled) {
            return;
        }

        if (button.dataset.rowAction === 'delete') {
            deleteForm.action = button.dataset.deleteUrl;
            showErrors(deleteErrors, {});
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
        emit('open-drawer', editForm.dataset.drawer);
    });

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
