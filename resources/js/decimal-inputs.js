const decimalInputSelector = 'input[type="number"][step="0.01"], input[inputmode="decimal"]';

function toTwoDecimals(value, round) {
    const match = String(value).trim().replaceAll(',', '').match(/^(-?)(\d*)(?:\.(\d*))?$/);
    if (!match || (!match[2] && !match[3])) return null;

    const negative = match[1] === '-';
    const whole = match[2] || '0';
    const fraction = match[3] || '';
    let cents = BigInt(whole) * 100n + BigInt(fraction.padEnd(2, '0').slice(0, 2) || '0');
    if (round && fraction.length > 2 && fraction[2] >= '5') cents += 1n;

    const formatted = `${cents / 100n}.${String(cents % 100n).padStart(2, '0')}`;
    return negative && cents !== 0n ? `-${formatted}` : formatted;
}

function normalizeDecimalInput(input, { round = false, sync = false } = {}) {
    if (!(input instanceof HTMLInputElement) || !input.matches(decimalInputSelector) || input.value === '') return;
    const formatted = toTwoDecimals(input.value, round);
    if (formatted !== null && input.value !== formatted) {
        input.value = formatted;
        if (sync) input.dispatchEvent(new Event('input', { bubbles: true }));
    }
}

// Page and Livewire updates must not reformat the field being typed in; its blur handler formats it.
function normalizeUnlessFocused(input, options) {
    if (input !== document.activeElement) normalizeDecimalInput(input, options);
}

function normalizeWithin(root, options) {
    if (root instanceof HTMLInputElement) normalizeUnlessFocused(root, options);
    root.querySelectorAll?.(decimalInputSelector).forEach((input) => normalizeUnlessFocused(input, options));
}

document.addEventListener('DOMContentLoaded', () => normalizeWithin(document, { round: true }), { once: true });
normalizeWithin(document, { round: true });

document.addEventListener('input', (event) => {
    const input = event.target;
    if (!(input instanceof HTMLInputElement) || !input.matches(decimalInputSelector)) return;
    // Keep intermediate input untouched, but trim fractional digits immediately once a third is entered.
    const value = input.value;
    const dot = value.indexOf('.');
    if (dot >= 0 && value.length - dot - 1 > 2) {
        input.value = value.slice(0, dot + 3);
    }
}, true);

document.addEventListener('blur', (event) => {
    const input = event.target;
    if (!(input instanceof HTMLInputElement) || !input.matches(decimalInputSelector)) return;
    const previous = input.value;
    normalizeDecimalInput(input, { round: true });
    if (input.value !== previous) input.dispatchEvent(new Event('input', { bubbles: true }));
}, true);

const observer = new MutationObserver((records) => {
    for (const record of records) {
        for (const node of record.addedNodes) {
            if (node instanceof Element) normalizeWithin(node, { round: true });
        }
        if (record.type === 'attributes' && record.target instanceof HTMLInputElement) {
            normalizeUnlessFocused(record.target, { round: true });
        }
    }
});

function registerLivewireHooks() {
    if (!window.Livewire?.hook || window.__eliteDecimalHooksRegistered) return;
    window.__eliteDecimalHooksRegistered = true;
    window.Livewire.hook('morph.updated', ({ el }) => normalizeWithin(el, { round: true, sync: true }));
    window.Livewire.hook('morph.added', ({ el }) => normalizeWithin(el, { round: true, sync: true }));
    window.Livewire.hook('morphed', ({ el }) => normalizeWithin(el, { round: true, sync: true }));
}

document.addEventListener('livewire:init', registerLivewireHooks);
document.addEventListener('livewire:initialized', registerLivewireHooks);
registerLivewireHooks();

if (document.documentElement) {
    observer.observe(document.documentElement, {
        attributes: true,
        attributeFilter: ['value', 'step', 'inputmode', 'type'],
        childList: true,
        subtree: true,
    });
}
