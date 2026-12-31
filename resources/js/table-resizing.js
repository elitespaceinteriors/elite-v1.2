const MIN_COLUMN_WIDTH = 72;
const MAX_COLUMN_WIDTH = 1200;
const RESIZE_STEP = 16;

function storageKey(table, index, userId) {
    const headings = [...table.querySelectorAll('thead tr:first-child th')]
        .map((cell) => cell.textContent.replace(/\s+/g, ' ').trim().toLowerCase())
        .join('|');
    const signature = headings || `table-${index}`;

    const version = table.dataset.columnStorageVersion || 'v1';

    return `elite.table-columns.${version}.${userId}.${location.pathname}.${index}.${signature}`;
}

function readWidths(key, count, minimumWidths) {
    try {
        const parsed = JSON.parse(localStorage.getItem(key) || 'null');
        return Array.isArray(parsed) && parsed.length === count
            ? parsed.map((width, index) => Math.max(minimumWidths[index], Math.min(MAX_COLUMN_WIDTH, Number(width) || minimumWidths[index])))
            : null;
    } catch {
        return null;
    }
}

function readDefaultShares(table, count) {
    const values = (table.dataset.defaultColumnWidths || '').split(',').map((value) => Number(value.trim()));
    if (values.length !== count || values.some((value) => !Number.isFinite(value) || value <= 0)) return null;

    return values;
}

// Share the available width by percentage. Columns that would fall below their minimum keep it; the rest give way.
function fitWidths(shares, minimumWidths, availableWidth) {
    const widths = [...minimumWidths];
    let open = shares.map((_, index) => index);
    let remaining = availableWidth;
    while (open.length) {
        const totalShare = open.reduce((sum, index) => sum + shares[index], 0);
        const tooNarrow = open.filter((index) => remaining * shares[index] / totalShare < minimumWidths[index]);
        if (!tooNarrow.length) {
            open.forEach((index) => { widths[index] = Math.floor(remaining * shares[index] / totalShare); });
            widths[open[open.length - 1]] += availableWidth - widths.reduce((sum, width) => sum + width, 0);
            break;
        }
        tooNarrow.forEach((index) => { remaining -= minimumWidths[index]; });
        open = open.filter((index) => !tooNarrow.includes(index));
    }
    return widths;
}

const containerObservers = new WeakMap();

function teardownTable(table) {
    containerObservers.get(table)?.disconnect();
    containerObservers.delete(table);
    table.querySelectorAll('thead tr:first-child > th').forEach((header) => {
        header.querySelectorAll(':scope > .table-column-resize-handle').forEach((handle) => handle.remove());
        header.classList.remove('is-resizable-column');
        header.style.width = '';
        header.style.minWidth = '';
    });
    if (table.previousElementSibling?.classList.contains('table-column-controls')) table.previousElementSibling.remove();
    table.querySelector(':scope > colgroup[data-resize-columns]')?.remove();
    table.style.width = '';
    table.style.tableLayout = '';
    delete table.dataset.columnsReady;
}

function initializeTable(table, index, userId) {
    const headerRow = table.querySelector('thead tr:first-child');
    if (!headerRow) return;

    const headers = [...headerRow.children].filter((cell) => cell.matches('th'));
    if (!headers.length || headers.some((header) => Number(header.colSpan) > 1)) return;

    if (table.dataset.columnsReady === 'true') {
        if (Number(table.dataset.resizeColumnCount) === headers.length) return;
        teardownTable(table);
    }

    const key = storageKey(table, index, userId);
    const minimumWidths = headers.map((header) => Number(header.dataset.minWidth) || MIN_COLUMN_WIDTH);
    let savedWidths = readWidths(key, headers.length, minimumWidths);
    const defaultShares = readDefaultShares(table, headers.length);
    const containerWidth = () => table.parentElement?.clientWidth || 0;
    const defaultWidths = defaultShares && containerWidth() ? fitWidths(defaultShares, minimumWidths, containerWidth()) : null;
    const initialWidths = headers.map((header, columnIndex) => Math.max(minimumWidths[columnIndex], Math.round(header.getBoundingClientRect().width)));
    const widths = savedWidths || defaultWidths || initialWidths;
    let colgroup = table.querySelector(':scope > colgroup[data-resize-columns]');

    if (!colgroup) {
        colgroup = document.createElement('colgroup');
        colgroup.dataset.resizeColumns = 'true';
        table.prepend(colgroup);
    }
    colgroup.replaceChildren(...headers.map(() => document.createElement('col')));
    const columns = [...colgroup.children];

    const applyWidths = () => {
        widths.forEach((width, columnIndex) => {
            columns[columnIndex].style.width = `${width}px`;
            headers[columnIndex].style.width = `${width}px`;
            headers[columnIndex].style.minWidth = `${width}px`;
        });
        const total = widths.reduce((sum, width) => sum + width, 0);
        table.style.width = `${Math.max(total, table.parentElement?.clientWidth || 0)}px`;
        table.style.tableLayout = 'fixed';
    };

    const controls = document.createElement('div');
    controls.className = 'table-column-controls';
    controls.hidden = !savedWidths;
    const refit = () => {
        if (!savedWidths && defaultShares && containerWidth()) widths.splice(0, widths.length, ...fitWidths(defaultShares, minimumWidths, containerWidth()));
        applyWidths();
    };
    const reset = document.createElement('button');
    reset.type = 'button';
    reset.className = 'table-column-reset';
    reset.textContent = 'Reset column widths';
    reset.setAttribute('aria-label', 'Reset this table column widths to their defaults');
    reset.addEventListener('click', () => {
        localStorage.removeItem(key);
        savedWidths = null;
        controls.hidden = true;
        if (defaultShares) return refit();
        headers.forEach((header) => {
            header.style.width = '';
            header.style.minWidth = '';
        });
        table.querySelectorAll(':scope > colgroup[data-resize-columns] > col').forEach((column) => { column.style.width = ''; });
        table.style.width = '';
        table.style.tableLayout = '';
        requestAnimationFrame(() => {
            widths.splice(0, widths.length, ...headers.map((header, columnIndex) => Math.max(minimumWidths[columnIndex], Math.round(header.getBoundingClientRect().width))));
        });
    });
    controls.append(reset);
    table.before(controls);

    headers.forEach((header, columnIndex) => {
        header.classList.add('is-resizable-column');
        if (columnIndex === headers.length - 1) return; // Nothing to the right to trade width with.
        const headingText = header.textContent.replace(/\s+/g, ' ').trim() || `Column ${columnIndex + 1}`;
        const handle = document.createElement('span');
        handle.className = 'table-column-resize-handle';
        handle.setAttribute('role', 'separator');
        handle.setAttribute('aria-orientation', 'vertical');
        handle.setAttribute('aria-label', `Resize ${headingText} column`);
        handle.setAttribute('aria-valuemin', String(minimumWidths[columnIndex]));
        handle.setAttribute('aria-valuemax', String(MAX_COLUMN_WIDTH));
        handle.setAttribute('aria-valuenow', String(widths[columnIndex]));
        handle.setAttribute('tabindex', '0');

        const save = () => {
            savedWidths = widths;
            try {
                localStorage.setItem(key, JSON.stringify(widths));
                controls.hidden = false;
            } catch {
                controls.hidden = false;
            }
        };

        const setWidth = (nextWidth) => {
            widths[columnIndex] = Math.max(minimumWidths[columnIndex], Math.min(MAX_COLUMN_WIDTH, Math.round(nextWidth)));
            handle.setAttribute('aria-valuenow', String(widths[columnIndex]));
            applyWidths();
            save();
        };

        handle.addEventListener('pointerdown', (event) => {
            if (event.button !== 0) return;
            event.preventDefault();
            event.stopPropagation();
            const startX = event.clientX;
            const startWidth = widths[columnIndex];
            handle.classList.add('is-dragging');
            handle.setPointerCapture?.(event.pointerId);

            const move = (moveEvent) => setWidth(startWidth + moveEvent.clientX - startX);
            const finish = () => {
                handle.classList.remove('is-dragging');
                handle.removeEventListener('pointermove', move);
                handle.removeEventListener('pointerup', finish);
                handle.removeEventListener('pointercancel', finish);
            };
            handle.addEventListener('pointermove', move);
            handle.addEventListener('pointerup', finish, { once: true });
            handle.addEventListener('pointercancel', finish, { once: true });
        });

        handle.addEventListener('keydown', (event) => {
            if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
            event.preventDefault();
            event.stopPropagation();
            if (event.key === 'Home') setWidth(MIN_COLUMN_WIDTH);
            else if (event.key === 'End') setWidth(MAX_COLUMN_WIDTH);
            else setWidth(widths[columnIndex] + (event.key === 'ArrowRight' ? RESIZE_STEP : -RESIZE_STEP));
        });
        header.append(handle);
    });

    if (savedWidths || defaultWidths || minimumWidths.some((width) => width > MIN_COLUMN_WIDTH)) applyWidths();
    if (table.parentElement) {
        let lastWidth = containerWidth();
        const containerObserver = new ResizeObserver(() => {
            if (containerWidth() === lastWidth) return;
            lastWidth = containerWidth();
            if (table.style.tableLayout === 'fixed') refit();
        });
        containerObserver.observe(table.parentElement);
        containerObservers.set(table, containerObserver);
    }
    table.dataset.columnsReady = 'true';
    table.dataset.resizeColumnCount = String(headers.length);
}

function initializeResizableTables() {
    const main = document.querySelector('#main-content');
    const userId = main?.dataset.tableUserId;
    if (!userId) return;

    main.querySelectorAll('table:not([data-no-column-resize])').forEach((table, index) => {
        initializeTable(table, index, userId);
    });
}

function observeLivewireUpdates() {
    const main = document.querySelector('#main-content');
    if (!main || main.dataset.resizeObserverReady === 'true') return;
    main.dataset.resizeObserverReady = 'true';

    const observer = new MutationObserver(() => requestAnimationFrame(initializeResizableTables));
    observer.observe(main, { childList: true, subtree: true });
}

document.addEventListener('DOMContentLoaded', () => {
    initializeResizableTables();
    observeLivewireUpdates();
});

document.addEventListener('livewire:navigated', () => {
    initializeResizableTables();
    observeLivewireUpdates();
});

// The controls and colgroup are not in the server's markup. If they are present while Livewire patches the page,
// it rebuilds the whole table and the field being edited loses focus. The observer above restores them.
document.addEventListener('livewire:init', () => {
    window.Livewire.hook('morph', ({ el }) => {
        el.querySelectorAll('table[data-columns-ready]').forEach(teardownTable);
    });
});
