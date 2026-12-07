const TOAST_DURATION_MS = 10_000;
const MESSAGE_SELECTOR = '.field-error, [role="alert"], [role="status"], .notice, .alert';
const recentMessages = new Map();

function normalizeText(value) {
    return value.replace(/\s+/g, ' ').trim();
}

function messageTone(element) {
    if (element.classList.contains('notice-success')) return 'success';
    if (element.classList.contains('notice-warning')) return 'warning';
    if (element.classList.contains('alert-info') || element.classList.contains('notice')) return 'info';
    if (element.matches('.field-error, .alert-danger, [role="alert"]')) return 'error';
    return 'success';
}

function toastContainer() {
    let container = document.querySelector('#application-toasts');

    if (container) return container;

    container = document.createElement('div');
    container.id = 'application-toasts';
    container.className = 'application-toasts';
    container.setAttribute('aria-label', 'Application messages');
    document.body.append(container);

    return container;
}

function showToast(message, tone) {
    if (!message) return;

    const now = Date.now();
    const fingerprint = `${tone}:${message}`;
    if (now - (recentMessages.get(fingerprint) ?? 0) < 1000) return;
    recentMessages.set(fingerprint, now);

    const toast = document.createElement('section');
    toast.className = `application-toast application-toast-${tone}`;
    toast.setAttribute('role', tone === 'error' || tone === 'warning' ? 'alert' : 'status');
    toast.setAttribute('aria-live', tone === 'error' || tone === 'warning' ? 'assertive' : 'polite');

    const text = document.createElement('p');
    text.className = 'application-toast-message';
    text.textContent = message;

    const close = document.createElement('button');
    close.className = 'application-toast-close';
    close.type = 'button';
    close.setAttribute('aria-label', 'Close notification');
    close.innerHTML = '<span aria-hidden="true">×</span>';

    let timer;
    const dismiss = () => {
        window.clearTimeout(timer);
        toast.remove();
    };
    close.addEventListener('click', dismiss);
    toast.append(text, close);
    toastContainer().append(toast);
    timer = window.setTimeout(dismiss, TOAST_DURATION_MS);
}

function collectMessages(root = document) {
    // Toasts are rendered into their own live region. Do not observe them as
    // application feedback or each toast would recursively create another.
    if (root instanceof Element && root.closest('#application-toasts')) return;

    const matches = [];
    if (root instanceof Element && root.matches(MESSAGE_SELECTOR)) matches.push(root);
    if (root.querySelectorAll) matches.push(...root.querySelectorAll(MESSAGE_SELECTOR));

    matches.forEach((element) => {
        if (element.closest('#application-toasts')) return;
        if (element.closest('[hidden], [aria-hidden="true"]') || element.getClientRects().length === 0) return;
        if (element.parentElement?.closest(MESSAGE_SELECTOR)) return;

        const message = normalizeText(element.innerText || element.textContent || '');
        if (message) showToast(message, messageTone(element));
    });
}

function observeMessages() {
    collectMessages();

    const observer = new MutationObserver((records) => {
        records.forEach((record) => {
            record.addedNodes.forEach((node) => {
                if (node instanceof Element) collectMessages(node);
                else if (node.parentElement) collectMessages(node.parentElement);
            });
            if (record.type === 'characterData' && record.target.parentElement) collectMessages(record.target.parentElement);
        });
    });
    observer.observe(document.body, { childList: true, characterData: true, subtree: true });
}

document.addEventListener('DOMContentLoaded', observeMessages, { once: true });

window.addEventListener('application-toast', (event) => {
    const detail = event.detail ?? {};
    const message = normalizeText(String(detail.message ?? ''));
    const tone = ['error', 'warning', 'success', 'info'].includes(detail.tone) ? detail.tone : 'info';
    showToast(message, tone);
});

window.addEventListener('error', (event) => {
    const message = normalizeText(event.message || 'An unexpected browser error occurred.');
    showToast(message, 'error');
});

window.addEventListener('unhandledrejection', (event) => {
    const reason = event.reason;
    const message = normalizeText(reason instanceof Error ? reason.message : String(reason ?? 'An asynchronous operation failed.'));
    showToast(message, 'error');
});
