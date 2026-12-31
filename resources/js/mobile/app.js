import { FIELDS, Offline, Refused, SignedOut, Sync, cleaned, fieldsFor, shownLines, typeKey } from './sync.js';

// Elite RA Bills for iPhone. Amounts and quantities arrive as finished text; nothing is calculated here.
const ROOT = '/invoices/app';
const root = document.getElementById('app');
const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
const paths = {
    back: 'M20 11H7.83l5.59-5.59L12 4l-8 8 8 8 1.41-1.41L7.83 13H20z', next: 'M10 6 8.59 7.41 13.17 12l-4.58 4.59L10 18l6-6z', previous: 'M15.41 7.41 14 6l-6 6 6 6 1.41-1.41L10.83 12z',
    add: 'M19 13h-6v6h-2v-6H5v-2h6V5h2v6h6z', bill: 'M18 17H6v-2h12zm0-4H6v-2h12zm0-4H6V7h12zM3 22l1.5-1.5L6 22l1.5-1.5L9 22l1.5-1.5L12 22l1.5-1.5L15 22l1.5-1.5L18 22l1.5-1.5L21 22V2l-1.5 1.5L18 2l-1.5 1.5L15 2l-1.5 1.5L12 2l-1.5 1.5L9 2 7.5 3.5 6 2 4.5 3.5 3 2z',
    person: 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z', trash: 'M6 19a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2V7H6zM19 4h-3.5l-1-1h-5l-1 1H5v2h14z',
    close: 'M19 6.41 17.59 5 12 10.59 6.41 5 5 6.41 10.59 12 5 17.59 6.41 19 12 13.41 17.59 19 19 17.59 13.41 12z',
    erase: 'M22 3H7c-.69 0-1.23.35-1.59.88L0 12l5.41 8.11c.36.53.9.89 1.59.89h15a2 2 0 0 0 2-2V5a2 2 0 0 0-2-2zm-3 12.59L17.59 17 14 13.41 10.41 17 9 15.59 12.59 12 9 8.41 10.41 7 14 10.59 17.59 7 19 8.41 15.41 12z',
};
const icon = (name) => `<svg viewBox="0 0 24 24" width="24" height="24" fill="currentColor" aria-hidden="true"><path d="${paths[name]}"/></svg>`;

// --- storage on this phone, separate for each account ---------------------------------------------
const disk = {
    get(key, fallback = null) { try { return JSON.parse(localStorage.getItem(`ra:${key}`)) ?? fallback; } catch { return fallback; } },
    set(key, value) { localStorage.setItem(`ra:${key}`, JSON.stringify(value)); },
    drop(prefix) { Object.keys(localStorage).filter((k) => k.startsWith(`ra:${prefix}`)).forEach((k) => localStorage.removeItem(k)); },
};
let me = disk.get('me');
const bills = {
    get: (id) => disk.get(`saved:bill:${id}`),
    /** Keeps the 15 bills opened last; when the phone's storage is full, older ones make room for unsent entries. */
    save(bill) {
        const recent = [bill.id, ...disk.get('saved:recent', []).filter((id) => id !== bill.id)];
        recent.splice(15).forEach((id) => localStorage.removeItem(`ra:saved:bill:${id}`));
        try { disk.set('saved:recent', recent); disk.set(`saved:bill:${bill.id}`, bill); }
        catch { recent.slice(1).forEach((id) => localStorage.removeItem(`ra:saved:bill:${id}`)); disk.set('saved:recent', [bill.id]); disk.set(`saved:bill:${bill.id}`, bill); }
    },
};
const store = {
    read: () => disk.get(`pending:${me?.id}`, []),
    write(all) {
        try { disk.set(`pending:${me?.id}`, all); } catch { disk.drop('saved:'); disk.set(`pending:${me?.id}`, all); }
        changed();
    },
    saveBill(bill) { bills.save(bill); changed(); },
};

// --- server ----------------------------------------------------------------------------------------
const cookie = (name) => decodeURIComponent(document.cookie.split('; ').find((c) => c.startsWith(`${name}=`))?.slice(name.length + 1) ?? '');
async function request(method, path, body, retried = false) {
    let response;
    try {
        response = await fetch(`${ROOT}/api/${path}`, {
            method, credentials: 'same-origin', redirect: 'manual', signal: AbortSignal.timeout(45000), body: body && JSON.stringify(body),
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': cookie('XSRF-TOKEN'), ...(body && { 'Content-Type': 'application/json' }) },
        });
    } catch { throw new Offline(); }
    if (response.ok) return response;
    if (response.status === 401 || response.type === 'opaqueredirect') throw new SignedOut();
    if (response.status === 419) { // The session's security token changed; a read refreshes it.
        if (retried) throw new SignedOut();
        await request('GET', 'me');
        return request(method, path, body, true);
    }
    if (response.status >= 500 || response.status === 429 || response.status === 408) throw new Offline();
    const error = await response.json().catch(() => ({}));
    throw new Refused(response.status, response.status === 403 ? 'Your account does not have permission for this.' : error.message || 'The server could not accept this.', error.current ?? null);
}
const get = async (path) => (await request('GET', path)).json();
const query = (path, search, page) => get(`${path}?${new URLSearchParams({ ...(search && { q: search }), page })}`);
const measurement = (p) => `bills/${p.billId}/measurements/${p.line.uuid}`;
const sync = new Sync(store, {
    bill: (id) => get(`bills/${id}`),
    save: async (p) => { const { location, count, length, width, height, basis } = p.line; return (await request('PUT', measurement(p), { item_id: p.itemId, base_revision: p.base, location, count, length, width, height, basis })).json(); },
    delete: async (p, revision) => (await request('DELETE', measurement(p), { base_revision: revision })).json(),
});

// --- messages and errors ----------------------------------------------------------------------------
let toastTimer;
function toast(text, action, run) {
    const box = document.getElementById('toast');
    box.innerHTML = `<span>${esc(text)}</span>${action ? `<button type="button">${esc(action)}</button>` : ''}`;
    box.hidden = false;
    if (action) box.querySelector('button').onclick = () => { box.hidden = true; run(); };
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => { box.hidden = true; }, 10000);
}
/** Runs an action and explains a failure. Returns false when it did not finish. */
async function attempt(action, offline = () => toast('No connection. Try again when you are online.')) {
    try { await action(); return true; } catch (e) {
        if (e instanceof Offline) offline();
        else if (e instanceof SignedOut) { signedOut = true; route(); }
        else if (e instanceof Refused) toast(e.message);
        else { console.error(e); toast('Something went wrong. Please try again.'); }
        return false;
    }
}
const send = () => (sync.pending().length ? attempt(() => sync.send(), () => {}) : undefined);

// --- shared pieces ------------------------------------------------------------------------------------
const badge = (text, kind) => `<span class="badge ${kind}">${esc(text)}</span>`;
const status = (value) => badge(value[0].toUpperCase() + value.slice(1), value === 'submitted' ? 'good' : value === 'draft' ? 'brand' : '');
const figure = (label, value, strong) => `<div class="figure${strong ? ' strong' : ''}"><dt>${esc(label)}</dt><dd>${esc(value)}</dd></div>`;
const empty = (title, text) => `<div class="empty">${icon('bill')}<strong>${esc(title)}</strong><span>${esc(text)}</span></div>`;
const notice = (text, action) => `<div class="notice"><span>${esc(text)}</span>${action ? `<button type="button" data-do="${action[1]}">${esc(action[0])}</button>` : ''}</div>`;
const bar = (title, subtitle, back) => `<header class="bar"><a class="round" href="${back}" aria-label="Back">${icon('back')}</a><div><h1>${esc(title)}</h1><p>${esc(subtitle)}</p></div></header>`;
const tabs = (on) => `<nav class="tabs" aria-label="Main">${[['bills', 'Bills', 'bill'], ...(me?.can.create ? [['new', 'New bill', 'add']] : []), ['account', 'Account', 'person']]
    .map(([to, label, i]) => `<a href="#/${to}" ${on === to ? 'aria-current="page"' : ''}>${icon(i)}<span>${label}</span></a>`).join('')}</nav>`;
const plural = (n, word) => `${n} ${word}${n === 1 ? '' : 's'}`;
const join = (...parts) => parts.filter(Boolean).join(' · ');

let signedOut = false;
let screen = {}; // { changed(), leave(), actions } of the page being shown
const changed = () => screen.changed?.();
root.addEventListener('click', (event) => {
    const target = event.target.closest('[data-do]');
    if (target && !target.disabled) screen.actions?.[target.dataset.do]?.(target.dataset.id, target, event);
});

/** A searchable list that loads more as it is scrolled. */
function listScreen({ tab, title, hint, path, card, none, cache, offline }) {
    let rows = cache ? disk.get(cache, []) : [], next = null, search = '', run = 0, loading = false, problem = '';
    root.innerHTML = `<main class="page with-tabs"><h1>${title}</h1><label class="field"><span>${hint}</span><input type="search" enterkeyhint="search" autocomplete="off"></label><div id="list" class="stack"></div><div id="end"></div></main>${tabs(tab)}`;
    const list = root.querySelector('#list');
    const draw = () => {
        list.innerHTML = (problem ? notice(problem, ['Retry', 'reload']) : '') + rows.map(card).join('')
            + (!rows.length && !problem ? (loading ? '<p class="loading" role="status">Loading…</p>' : empty(...none(search))) : '');
    };
    const load = async (more = false) => {
        if (more && loading) return;
        const mine = ++run;
        loading = true; problem = ''; draw();
        await attempt(async () => {
            const page = await query(path, search, more ? next : 1);
            if (mine !== run) return;
            const known = new Set(more ? rows.map((r) => r.id) : []);
            rows = more ? [...rows, ...page.data.filter((r) => !known.has(r.id))] : page.data;
            next = page.next_page;
            if (cache && !search && !more) disk.set(cache, page.data);
        }, () => { if (mine === run) problem = offline; });
        if (mine === run && list.isConnected) { loading = false; draw(); }
    };
    let timer;
    root.querySelector('input').oninput = (e) => { search = e.target.value.trim(); clearTimeout(timer); timer = setTimeout(load, 350); };
    const watcher = new IntersectionObserver(([entry]) => { if (entry.isIntersecting && next && !loading) load(true); }, { rootMargin: '400px' });
    watcher.observe(root.querySelector('#end'));
    load();
    return { changed: draw, leave: () => { watcher.disconnect(); clearTimeout(timer); run++; }, rows: () => rows, actions: { reload: () => load() } };
}

function billsScreen() {
    return listScreen({
        tab: 'bills', title: 'RA bills', hint: 'Search RA number or client', path: 'bills', cache: 'saved:list', offline: 'No connection. Showing the bills last loaded on this phone.',
        none: (search) => (search ? ['No matching bills', 'Try another RA number or client name.'] : ['No RA bills yet', 'Bills drafted from an approved purchase order appear here.']),
        card: (b) => {
            const mine = sync.pending(b.id);
            return `<a class="card" href="#/bill/${b.id}"><div class="row"><strong class="brand-text">${esc(b.ra_number)}</strong>${status(b.status)}</div><div>${esc(b.client)}</div>
                <small>${esc(join(`RA${b.sequence}${b.is_final ? ' (final)' : ''}`, b.project, b.po_number))}</small><div class="row total"><small>Total including GST</small><strong>${esc(b.total)}</strong></div>
                ${mine.length ? badge(mine.some((p) => p.problem) ? 'Needs attention' : `${mine.length} waiting to send`, 'warn') : ''}</a>`;
        },
    });
}

function newScreen() {
    const list = listScreen({
        tab: 'new', title: 'New RA bill', hint: 'Search approved PO or client', path: 'purchase-orders', offline: 'Drafting a bill needs a connection.',
        none: (search) => [search ? 'No matching purchase orders' : 'No approved purchase orders', 'Only approved purchase orders can be billed.'],
        card: (o) => `<button type="button" class="card" data-do="choose" data-id="${o.id}"><strong class="brand-text">${esc(o.po_number)}</strong><span>${esc(o.client)}</span><small>${esc(join(o.project, o.location, plural(o.item_count, 'item')))}</small></button>`,
    });
    list.actions.choose = (id) => {
        const order = list.rows().find((o) => o.id === Number(id));
        const token = crypto.randomUUID(); // One per confirmation: tapping again after a lost reply opens the same draft.
        dialog('Draft an RA bill?', `<p>A new draft will be created for ${esc(order.po_number)}, ${esc(order.client)}.</p>`, 'Draft RA bill', 'Drafting…', () => attempt(async () => {
            const bill = await (await request('POST', 'bills', { purchase_order_id: order.id, creation_token: token })).json();
            bills.save(bill);
            location.hash = `#/bill/${bill.id}`;
        }));
    };
    return list;
}

function dialog(title, body, confirm, busy, run, cancel = 'Cancel') {
    const box = document.createElement('dialog');
    box.innerHTML = `<form method="dialog"><h2>${esc(title)}</h2>${body}<button type="button" class="primary">${esc(confirm)}</button><button class="quiet">${esc(cancel)}</button></form>`;
    document.body.append(box);
    const button = box.querySelector('.primary');
    button.onclick = async () => {
        button.disabled = true; button.textContent = busy;
        if (await run(box)) box.close(); else { button.disabled = false; button.textContent = confirm; }
    };
    box.onclose = () => box.remove();
    box.showModal();
}

function accountScreen() {
    root.innerHTML = `<main class="page with-tabs"><h1>Account</h1><div class="stack" id="list"></div></main>${tabs('account')}`;
    const draw = () => {
        const all = sync.pending();
        const groups = Map.groupBy ? Map.groupBy(all, (p) => p.billId) : all.reduce((m, p) => m.set(p.billId, [...(m.get(p.billId) ?? []), p]), new Map());
        root.querySelector('#list').innerHTML = `<section class="card"><strong>${esc(me?.name)}</strong><small>Signed in on this phone</small></section>
            <section class="card"><strong>Unsent measurements</strong><small>${all.length ? 'They are sent while this app is open and online. Keep the app open until they are sent.' : 'Everything on this phone has been sent.'}</small>
            ${[...groups].map(([id, list]) => `<a class="link" href="#/bill/${id}">${esc(bills.get(id)?.ra_number ?? 'Bill')}: ${list.length} ${list.some((p) => p.problem) ? 'to check' : 'waiting'}</a>`).join('')}
            ${all.length ? '<button type="button" class="quiet" data-do="send">Send now</button>' : ''}</section>
            <button type="button" class="quiet" data-do="out">Sign out</button>`;
    };
    draw();
    return { changed: draw, actions: {
        send: () => attempt(() => sync.send()),
        out: () => {
            const n = sync.pending().length;
            dialog('Sign out?', `<p>${n ? `${plural(n, 'measurement')} not sent. They stay on this phone and are sent after you sign in again with this account.` : 'Saved bills will be removed from this phone.'}</p>`, 'Sign out', 'Signing out…', () => attempt(async () => {
                await request('POST', 'sign-out');
                disk.drop('saved:'); disk.drop('me'); me = null; signedOut = true; route();
            }));
        },
    } };
}

const itemCard = (bill, item, pending) => {
    const mine = pending.filter((p) => p.itemId === item.id);
    const count = shownLines(item, pending).length;
    return `<a class="card arrow" href="#/bill/${bill.id}/item/${item.id}"><div><strong>${esc(item.number)} · ${esc(item.title)}</strong><small>PO ${esc(item.po_quantity)} · ${esc(item.rate)}</small>
        <span class="${count ? '' : 'muted'}">${count ? esc(plural(count, 'line') + (mine.length ? '' : ` · claim ${item.claim}`)) : 'Not measured in this bill'}</span>
        ${mine.length ? badge(mine.some((p) => p.problem) ? 'Needs attention' : 'Waiting to send', 'warn') : ''}${item.over_limit ? badge('Above PO limit', 'warn') : ''}</div>${icon('next')}</a>`;
};

/** Loads a bill into the phone's storage; the page redraws itself from there. */
const refreshBill = async (id) => attempt(async () => { await sync.send(); bills.save(await get(`bills/${id}`)); changed(); },
    () => { if (!bills.get(id)) toast('Connect once to open this bill.'); });

function billScreen(id) {
    let search = '';
    root.innerHTML = `<div id="bar"></div><main class="page with-foot"><div class="stack" id="top"></div><label class="field"><span>Search items</span><input type="search" autocomplete="off"></label><div class="stack" id="list"></div></main><footer class="foot" id="foot"></footer>`;
    const draw = () => {
        const b = bills.get(id);
        root.querySelector('#bar').innerHTML = bar(b?.ra_number ?? 'RA bill', b ? join(b.client, b.po_number) : '', '#/bills');
        root.querySelector('.field').hidden = !b;
        if (!b) { root.querySelector('#top').innerHTML = empty('This bill is not on your phone yet', 'Connect to the internet once to open it.'); return; }
        const pending = sync.pending(id);
        root.querySelector('#top').innerHTML = `${pending.some((p) => p.problem) ? notice('Some measurements need your attention. Open the marked items.') : pending.length ? notice(`${pending.length} waiting to send. Totals update after sending.`, ['Send now', 'send']) : ''}
            <section class="card"><div class="row"><small>${esc(join(`RA${b.sequence}`, b.is_final && 'Final bill', b.project))}</small>${status(b.status)}</div><dl>${figure('Total including GST', b.total, true)}
            <div class="columns">${figure('This claim', b.claim)}${figure(b.tax_label, b.tax)}</div>${figure('Billed to date, before GST', b.cumulative)}</dl>
            ${b.has_excess ? `<p class="warn-text">${esc(b.excess)} is above the purchase order limit and is not in this claim. It is awaiting a PO amendment.</p>` : ''}</section>`;
        const term = search.toLowerCase();
        const items = b.items.filter((i) => !term || `${i.number} ${i.title} ${i.uom} ${i.description}`.toLowerCase().includes(term));
        root.querySelector('#list').innerHTML = (items.map((i) => itemCard(b, i, pending)).join('') || empty('No matching items', 'Try the item number or part of its name.'))
            + (b.history.length ? `<section class="card"><strong>History</strong>${b.history.map((h) => `<small>${esc(`${h.at}: ${h.status[0].toUpperCase() + h.status.slice(1)} by ${h.by}`)}${h.remark ? `<br>${esc(h.remark)}` : ''}</small>`).join('')}</section>` : '');
        root.querySelector('#foot').innerHTML = `<a class="quiet" href="#/bill/${id}/prepared">Prepared bill</a>${b.can.submit ? `<button type="button" class="primary" data-do="submit" ${pending.length ? 'disabled' : ''}>Submit</button>` : ''}`;
    };
    draw();
    root.querySelector('input').oninput = (e) => { search = e.target.value.trim(); draw(); };
    refreshBill(id);
    return { changed: draw, actions: {
        send: () => attempt(() => sync.send()),
        submit: () => {
            const b = bills.get(id);
            dialog(`Submit RA${b.sequence}?`, `<dl>${figure('Total including GST', b.total, true)}</dl><p>After you submit, the measurements, claims and printed details of this bill can no longer be changed.</p>
                <label class="field"><span>Note for the reviewer (optional)</span><textarea rows="3" maxlength="2000"></textarea></label>`, `Submit RA${b.sequence}`, 'Submitting…', (box) => attempt(async () => {
                bills.save(await (await request('POST', `bills/${id}/submit`, { lock_version: b.lock_version, remark: box.querySelector('textarea').value.trim() })).json());
                changed(); toast(`RA${b.sequence} submitted.`);
            }), 'Not yet');
        },
    } };
}

const dimensions = (line, mode) => fieldsFor(mode).filter((f) => line[f]).map((f) => (f === 'count' ? line[f] : `${line[f]} m${f === 'length' ? '' : ` ${f[0].toUpperCase()}`}`)).join(' × ');

function itemScreen(id, itemId) {
    let editing = null, field = 'location', replace = true, isNew = false, full = false, older = false;
    root.innerHTML = '<div id="bar"></div><main class="page with-foot" id="body"></main><footer class="foot" id="foot"></footer>';
    const body = root.querySelector('#body'), foot = root.querySelector('#foot');
    const find = () => { const b = bills.get(id); return [b, b?.items.find((i) => i.id === itemId)]; };
    const lines = () => shownLines(find()[1], sync.pending(id));

    const card = (shown, n, item, editable) => {
        const { line, state, pending: p } = shown;
        const say = (l) => `${l.location || 'No location'}, ${dimensions(l, item.mode)}`;
        const theirs = p?.theirs ? `Theirs: ${say(p.theirs)}` : 'Theirs: deleted';
        return `<section class="card line ${editing?.uuid === line.uuid ? 'on' : ''}"><div class="row"><button type="button" class="open" data-do="edit" data-id="${line.uuid}" ${editable ? '' : 'disabled'}><strong>${n}. ${esc(line.location || 'No location')}</strong>
            <small>${esc(dimensions(line, item.mode))}</small>${state === 'saved' ? `<b>${esc(line.quantity)}</b>` : ''}${{ saved: badge('Saved', 'good'), waiting: badge('Waiting to send', 'warn'), attention: badge('Needs attention', 'warn') }[state]}</button>
            ${editable ? `<button type="button" class="round" data-do="remove" data-id="${line.uuid}" aria-label="Delete measurement ${n}">${icon('trash')}</button>` : ''}</div>
            ${p?.problem ? `<p class="warn-text">${esc(p.problem)}</p>${p.conflict ? `<p>${p.delete ? 'You deleted this line.' : esc(`Yours: ${say(p.line)}`)}<br>${esc(theirs)}</p>
                <div class="columns"><button type="button" class="quiet" data-do="mine" data-id="${line.uuid}">${p.delete ? 'Delete it' : 'Keep mine'}</button><button type="button" class="quiet" data-do="theirs" data-id="${line.uuid}">Keep theirs</button></div>`
                : `<div class="columns"><button type="button" class="quiet" data-do="again" data-id="${line.uuid}">Try again</button><button type="button" class="quiet" data-do="theirs" data-id="${line.uuid}">Discard</button></div>`}` : ''}</section>`;
    };
    const draw = () => {
        const [b, item] = find();
        if (!item) { root.querySelector('#bar').innerHTML = bar('Item', '', `#/bill/${id}`); body.innerHTML = empty('This item is not on your phone yet', 'Go back and open the bill with a connection.'); return; }
        const at = b.items.indexOf(item), pending = sync.pending(id);
        root.querySelector('#bar').innerHTML = bar(`${item.number} · ${item.title}`, `${b.ra_number} · item ${at + 1} of ${b.items.length}`, `#/bill/${id}`);
        const shown = shownLines(item, pending);
        body.innerHTML = `<div class="stack"><section class="card">${pending.some((p) => p.itemId === itemId) ? '<small class="warn-text">Updates after sending</small>' : ''}<dl><div class="columns">${figure('This claim', item.claim, true)}${figure('Amount', item.amount, true)}</div>
            <div class="columns">${figure('PO limit', item.limit)}${figure('Claimed earlier', item.previous)}${figure('Measured', item.measured)}</div></dl>
            ${item.over_limit ? `<p class="warn-text">${esc(item.pending)} is above the PO limit and stays out of the claim until a PO amendment.</p>` : ''}${item.correction ? '<p class="warn-text">This claim is negative because it corrects an earlier bill.</p>' : ''}
            ${item.description ? `${full ? `<p class="spec">${esc(item.description)}</p>` : ''}<button type="button" class="link" data-do="spec">${full ? 'Hide' : 'Show'} specification</button>` : ''}</section>
            ${item.earlier.length ? `<section class="card"><button type="button" class="link" data-do="older" aria-expanded="${older}">Earlier bills: ${older ? 'hide' : 'show'}</button>${older ? item.earlier.map((o) => `<strong>RA${o.sequence} · claimed ${esc(o.claim)}</strong>${o.lines.map((l) => `<small>${esc(`${l.location || 'No location'}: ${dimensions(l, item.mode)} = ${l.quantity}`)}</small>`).join('')}`).join('') : ''}</section>` : ''}
            ${shown.map((s, i) => card(s, i + 1, item, b.can.edit)).join('') || empty('Nothing measured yet', b.can.edit ? 'Add a line for each room, wall or area.' : 'This bill has no lines for this item.')}</div>`;
        if (!editing) {
            const step = (to, i, label) => `<a class="round step" ${to ? `href="#/bill/${id}/item/${to.id}"` : 'aria-disabled="true"'} aria-label="${label}">${icon(i)}</a>`;
            foot.className = 'foot';
            foot.innerHTML = `${step(b.items[at - 1], 'previous', 'Previous item')}${b.can.edit ? '<button type="button" class="primary" data-do="add">Add measurement</button>' : '<span class="muted center">Read only</span>'}${step(b.items[at + 1], 'next', 'Next item')}`;
        }
    };
    /** The entry panel is drawn apart from the page, so an update from the server never disturbs typing. */
    const panel = () => {
        const [, item] = find(), fields = fieldsFor(item.mode), last = field === fields.at(-1);
        const ready = fields.some((f) => /\d/.test(editing[f])), both = item.mode === 'area' && /[1-9]/.test(editing.width) && /[1-9]/.test(editing.height);
        foot.className = 'foot entry';
        foot.innerHTML = `<div class="row"><label class="field"><span>Location</span><input id="location" maxlength="240" enterkeyhint="next" autocomplete="off" placeholder="e.g. Reception, north wall" value="${esc(editing.location)}"></label><button type="button" class="round" data-do="close" aria-label="Close without saving">${icon('close')}</button></div>
            <div class="boxes">${fields.map((f) => `<button type="button" data-do="field" data-id="${f}" aria-pressed="${f === field}"><small>${FIELDS[f].label}${FIELDS[f].unit ? ` ${FIELDS[f].unit}` : ''}</small><b>${esc(editing[f]) || '–'}</b></button>`).join('')}</div>
            ${both ? `<div class="basis"><span class="muted">Area uses</span><button type="button" data-do="basis" data-id="height" aria-pressed="${editing.basis !== 'width'}">Length × Height</button><button type="button" data-do="basis" data-id="width" aria-pressed="${editing.basis === 'width'}">Length × Width</button></div>` : ''}
            ${field === 'location' ? '' : `<div class="pad">${[...'123'].map(key).join('')}<button type="button" data-do="key" data-id="<" aria-label="Delete last digit">${icon('erase')}</button>${[...'456'].map(key).join('')}<button type="button" class="next" data-do="next" ${last ? 'disabled' : ''}>Next</button>${[...'789'].map(key).join('')}
                <button type="button" data-do="key" data-id="-" aria-label="Minus, for a deduction" ${field === 'count' ? '' : 'disabled'}>−</button>${key('0')}<button type="button" data-do="key" data-id="." aria-label="Decimal point">.</button></div>`}
            <div class="columns wide"><button type="button" class="quiet" data-do="save" ${ready ? '' : 'disabled'}>Save</button>${isNew ? `<button type="button" class="primary" data-do="another" ${ready ? '' : 'disabled'}>Save and add another</button>` : ''}</div>`;
        const input = foot.querySelector('#location');
        input.oninput = () => { editing.location = input.value; };
        input.onfocus = () => { if (field !== 'location') { field = 'location'; panel(); foot.querySelector('#location').focus(); } };
        input.onkeydown = (e) => { if (e.key === 'Enter') { e.preventDefault(); actions.next(); } };
        document.documentElement.style.setProperty('--foot', `${foot.offsetHeight}px`);
    };
    const key = (k) => `<button type="button" data-do="key" data-id="${k}">${k}</button>`;
    const start = (line, fresh) => {
        const mode = find()[1].mode;
        editing = { ...line }; isNew = fresh; replace = true;
        field = !line.location ? 'location' : mode === 'count' || !fresh ? 'count' : 'length';
        draw(); panel();
        if (field === 'location') foot.querySelector('#location').focus({ preventScroll: true });
    };
    const blank = (location) => ({ uuid: crypto.randomUUID(), revision: null, location, count: find()[1].mode === 'count' ? '' : '1', length: '', width: '', height: '', basis: 'auto', quantity: '' });
    const close = () => { editing = null; draw(); };
    const save = (another) => {
        const line = cleaned(editing);
        editing = null;
        sync.save(id, itemId, line);
        if (another) { start(blank(line.location), true); window.scrollTo({ top: document.body.scrollHeight }); } else draw();
        send();
    };
    const pendingOf = (uuid) => sync.find(uuid);
    const actions = {
        add: () => start(blank(lines().at(-1)?.line.location ?? ''), true), edit: (uuid) => start(lines().find((s) => s.line.uuid === uuid).line, false), close,
        field: (f) => { field = f; replace = true; panel(); }, basis: (value) => { editing.basis = value; panel(); },
        next: () => { const all = ['location', ...fieldsFor(find()[1].mode)]; field = all[all.indexOf(field) + 1] ?? field; replace = true; panel(); },
        key: (k) => { editing[field] = typeKey(editing[field], k, field, replace); if (k !== '-') replace = false; if (field === 'width' || field === 'height') editing.basis = 'auto'; panel(); },
        save: () => save(false), another: () => save(true),
        remove: (uuid) => {
            const { line } = lines().find((s) => s.line.uuid === uuid);
            editing = null;
            sync.delete(id, itemId, line); draw(); send();
            toast('Measurement deleted.', 'Undo', () => { sync.undoDelete(id, itemId, line, crypto.randomUUID()); send(); });
        },
        mine: (uuid) => { sync.keepMine(pendingOf(uuid)); send(); }, theirs: (uuid) => { sync.remove(uuid); refreshBill(id); }, again: (uuid) => { sync.retry(pendingOf(uuid)); send(); },
        spec: () => { full = !full; draw(); }, older: () => { older = !older; draw(); },
    };
    draw();
    if (!bills.get(id)) refreshBill(id);
    return { changed: draw, actions, editing: () => editing !== null };
}

function preparedScreen(id) {
    const b = bills.get(id);
    if (!b) { root.innerHTML = `${bar('Prepared bill', '', `#/bill/${id}`)}<main class="page">${empty('This bill is not on your phone yet', 'Go back and open it with a connection.')}</main>`; return {}; }
    let tab = b.sheets[0], zoom = 0.8, run = 0, file = null, busy = '';
    root.innerHTML = `${bar('Prepared bill', join(b.ra_number, b.client), `#/bill/${id}`)}<div class="sheets" role="tablist" aria-label="Bill sheets"></div><main class="page with-foot flush"><div id="sheet"></div></main><footer class="foot"></footer>`;
    const draw = () => {
        root.querySelector('.sheets').innerHTML = b.sheets.map((s) => `<button type="button" role="tab" data-do="tab" data-id="${esc(s)}" aria-selected="${s === tab}">${esc(s)}</button>`).join('');
        root.querySelector('.foot').innerHTML = `<button type="button" class="quiet small" data-do="zoom" data-id="0.8" aria-label="Zoom out">−</button><button type="button" class="quiet small" data-do="zoom" data-id="1.25" aria-label="Zoom in">+</button>
            ${!b.can.download ? '' : file ? `<button type="button" class="primary" data-do="share">Share ${file.name.endsWith('pdf') ? 'PDF' : 'Excel'}</button>` : ['pdf', 'xlsx'].map((f) => `<button type="button" class="${f === 'pdf' ? 'primary' : 'quiet'}" data-do="file" data-id="${f}" ${busy ? 'disabled' : ''}>${busy === f ? 'Preparing…' : f === 'pdf' ? 'PDF' : 'Excel'}</button>`).join('')}`;
    };
    const table = (s) => {
        const spans = new Map(s.merges.map(([r, c, rr, cc]) => [`${r}.${c}`, [rr - r + 1, cc - c + 1]])), covered = new Set();
        s.merges.forEach(([r, c, rr, cc]) => { for (let y = r; y <= rr; y++) for (let x = c; x <= cc; x++) if (y !== r || x !== c) covered.add(`${y}.${x}`); });
        const total = s.widths.reduce((a, w) => a + w, 0);
        return `<table style="width:${s.portrait ? 860 : 1440}px"><colgroup>${s.widths.map((w) => `<col style="width:${(w * 100) / total}%">`).join('')}</colgroup>${s.rows.map((row, r) => `<tr>${row.map(([value, style], c) => {
            if (covered.has(`${r}.${c}`)) return '';
            const [down, across] = spans.get(`${r}.${c}`) ?? [1, 1];
            return `<td class="c-${style}" rowspan="${down}" colspan="${across}">${esc(value).replace(/\n/g, '<br>')}</td>`;
        }).join('')}</tr>`).join('')}</table>`;
    };
    const load = async () => {
        const mine = ++run, box = root.querySelector('#sheet');
        box.innerHTML = '<p class="loading" role="status">Loading…</p>';
        let html = empty('The sheet could not be shown', 'The prepared bill needs a connection.');
        await attempt(async () => { html = `<div class="paper" tabindex="0"><div style="zoom:${zoom}">${table(await get(`bills/${id}/sheets/${encodeURIComponent(tab)}`))}</div></div>`; }, () => {});
        if (mine === run && box.isConnected) box.innerHTML = (sync.pending(id).length ? notice('Unsent measurements are not in this bill yet.') : '') + html;
    };
    draw(); load();
    return { leave: () => { run++; }, actions: {
        tab: (name) => { tab = name; draw(); load(); },
        zoom: (by) => { zoom = Math.min(2, Math.max(0.35, zoom * by)); const inner = root.querySelector('.paper > div'); if (inner) inner.style.zoom = zoom; },
        // iPhone only opens its share sheet straight after a tap, so the file is fetched first and shared with a second tap.
        file: async (format) => {
            busy = format; draw();
            await attempt(async () => {
                const blob = await (await request('GET', `bills/${id}/download/${format}`)).blob();
                file = new File([blob], `${`${b.po_number}-RA${b.sequence}`.replace(/[^A-Za-z0-9]+/g, '-')}.${format}`, { type: blob.type.split(';')[0] });
            });
            busy = ''; if (root.querySelector('.sheets')) draw();
        },
        share: async () => {
            const ready = file; file = null; draw();
            if (navigator.canShare?.({ files: [ready] })) { try { await navigator.share({ files: [ready], title: ready.name }); } catch (e) { if (e.name !== 'AbortError') toast('The file could not be shared.'); } return; }
            const url = URL.createObjectURL(ready);
            Object.assign(document.createElement('a'), { href: url, download: ready.name }).click();
            setTimeout(() => URL.revokeObjectURL(url), 60000);
        },
    } };
}

function signInScreen() {
    root.innerHTML = `<main class="page sign-in"><img src="/images/ra-bills-180.png" width="72" height="72" alt=""><h1>Elite RA Bills</h1><p>Measure on site, check the claim and submit your running bills.</p>
        ${sync.pending().length ? notice('Your unsent entries are still on this phone. Sign in to send them.') : ''}
        <a class="primary" href="${ROOT}/sign-in"><svg viewBox="0 0 16 16" width="16" height="16" fill="currentColor" aria-hidden="true"><path d="M0 0h7v7H0zM9 0h7v7H9zM0 9h7v7H0zM9 9h7v7H9z"/></svg>Continue with Microsoft</a><p class="muted center">Sign in with your organization account. Workspace access requires administrator approval.</p>${installHelp()}</main>`;
    return {};
}
const standalone = () => navigator.standalone === true || matchMedia('(display-mode: standalone)').matches;
const installHelp = () => (standalone() ? '' : `<section class="card install"><strong>Add to your iPhone</strong><ol><li>Open this page in Safari.</li><li>Tap the Share button, then “Add to Home Screen”.</li><li>Tap Add. Open Elite RA Bills from your home screen.</li></ol></section>`);

function route() {
    screen.leave?.();
    document.documentElement.style.removeProperty('--foot');
    document.querySelectorAll('dialog').forEach((d) => d.close());
    window.scrollTo(0, 0);
    if (signedOut || !me) { screen = signInScreen(); return; }
    const [, page, id, part, item] = location.hash.split('/');
    screen = {};
    if (page === 'bill' && part === 'item') screen = itemScreen(Number(id), Number(item));
    else if (page === 'bill' && part === 'prepared') screen = preparedScreen(Number(id));
    else if (page === 'bill') screen = billScreen(Number(id));
    else if (page === 'new' && me.can.create) screen = newScreen();
    else if (page === 'account') screen = accountScreen();
    else {
        screen = billsScreen();
        if (!standalone() && !disk.get('install-seen')) {
            root.querySelector('#list').insertAdjacentHTML('beforebegin', `<div id="install">${installHelp()}<button type="button" class="link" data-do="seen">Got it</button></div>`);
            screen.actions.seen = () => { disk.set('install-seen', true); root.querySelector('#install')?.remove(); };
        }
    }
}

async function start() {
    if (me) route(); // Show what is on the phone at once, then check the account.
    const known = me;
    await attempt(async () => {
        const now = await get('me');
        if (known && known.id !== now.id) disk.drop('saved:');
        me = now; signedOut = false; disk.set('me', me);
    }, () => {});
    if (!known || known.id !== me?.id || known.can.create !== me?.can.create) route();
    send();
}

window.addEventListener('hashchange', route);
window.addEventListener('online', send);
document.addEventListener('visibilitychange', () => { if (!document.hidden && !signedOut) send(); });
window.addEventListener('beforeunload', (e) => { if (screen.editing?.()) e.preventDefault(); });
setInterval(() => { if (!document.hidden && !signedOut) send(); }, 30000);
if ('serviceWorker' in navigator) navigator.serviceWorker.register(`${ROOT}/sw.js`, { scope: ROOT }).catch(() => {});
start();
