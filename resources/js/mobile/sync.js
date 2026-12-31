// Measurement changes made on this phone, and sending them. No page or network code, so it is tested with Node.
// Same rules as mobile/android/.../Sync.kt: one unsent change per line; editing again replaces it.

export class Offline extends Error {}
export class SignedOut extends Error {}
export class Refused extends Error {
    constructor(status, message, current = null) { super(message); this.status = status; this.current = current; }
}

export const FIELDS = {
    location: { label: 'Location', decimals: 0 }, count: { label: 'No.', decimals: 4 }, length: { label: 'Length', unit: 'm', decimals: 6 },
    width: { label: 'Width', unit: 'm', decimals: 6 }, height: { label: 'Height', unit: 'm', decimals: 6 },
};

export const fieldsFor = (mode) => ({ area: ['count', 'length', 'width', 'height'], volume: ['count', 'length', 'width', 'height'], length: ['count', 'length'] })[mode] ?? ['count'];

/** Number-pad typing. "-" marks a deduction and works in the count only; "<" deletes. */
export function typeKey(current, key, field, replace) {
    if (key === '-') return field !== 'count' ? current : current.startsWith('-') ? current.slice(1) : `-${current}`;
    if (key === '<') return replace ? '' : current.slice(0, -1);
    const start = replace ? (current.startsWith('-') ? '-' : '') : current;
    if (key === '.') return start.includes('.') ? start : start === '' || start === '-' ? `${start}0.` : `${start}.`;
    const next = start === '0' || start === '-0' ? start.slice(0, -1) + key : start + key;
    const [whole, fraction = ''] = next.replace('-', '').split('.');
    return whole.length > (field === 'count' ? 6 : 5) || fraction.length > FIELDS[field].decimals ? current : next;
}

const tidy = (value) => { const text = String(value ?? '').trim().replace(/\.$/, ''); return text === '-' ? '' : text; };
export const cleaned = (line) => ({ ...line, location: line.location.trim(), count: tidy(line.count) || '0', length: tidy(line.length), width: tidy(line.width), height: tidy(line.height) });

/** The server's lines with this phone's unsent changes laid over them. */
export function shownLines(item, pending) {
    const mine = new Map(pending.filter((p) => p.itemId === item.id).map((p) => [p.line.uuid, p]));
    const state = (p) => (p.problem ? 'attention' : 'waiting');
    const shown = [];
    for (const line of item.lines) {
        const p = mine.get(line.uuid);
        mine.delete(line.uuid);
        if (!p) shown.push({ line, state: 'saved' });
        else if (!p.delete || p.problem) shown.push({ line: p.delete ? line : p.line, state: state(p), pending: p });
    }
    for (const p of mine.values()) if (!p.delete || p.problem) shown.push({ line: p.line, state: state(p), pending: p });
    return shown;
}

/** @param store { read(): Pending[], write(Pending[]), saveBill(bill) } synchronous storage of the signed-in account */
export class Sync {
    constructor(store, remote) { this.store = store; this.remote = remote; this.running = null; }

    pending(billId) { return this.store.read().filter((p) => billId === undefined || p.billId === billId); }
    find(uuid) { return this.store.read().find((p) => p.line.uuid === uuid); }
    put(change) {
        const all = this.store.read();
        const at = all.findIndex((p) => p.line.uuid === change.line.uuid);
        if (at < 0) all.push(change); else all[at] = change;
        this.store.write(all);
    }
    remove(uuid) { this.store.write(this.store.read().filter((p) => p.line.uuid !== uuid)); }

    save(billId, itemId, line) { this.#queue(billId, itemId, line, false); }
    delete(billId, itemId, line) { this.#queue(billId, itemId, line, true); }
    #queue(billId, itemId, line, remove) {
        const before = this.find(line.uuid);
        this.put({ billId, itemId, line, delete: remove, base: before ? before.base : line.revision ?? null, edit: (before?.edit ?? 0) + 1, problem: null, conflict: false, theirs: null });
    }
    undoDelete(billId, itemId, line, newUuid) {
        const before = this.find(line.uuid);
        if (before?.delete) this.put({ ...before, line, delete: false, edit: before.edit + 1 });
        else this.save(billId, itemId, { ...line, uuid: newUuid, revision: null });
    }
    keepMine(p) { this.put({ ...p, base: p.theirs?.revision ?? null, problem: null, theirs: null, conflict: false, edit: p.edit + 1 }); }
    retry(p) { this.put({ ...p, problem: null, edit: p.edit + 1 }); }

    /** Sends everything waiting, oldest first. Calls made while sending join the same run. */
    send() {
        this.running ??= this.#sendAll().finally(() => { this.running = null; });
        return this.running;
    }
    async #sendAll() {
        const seen = new Set();
        for (;;) {
            const change = this.pending().find((p) => !p.problem && !seen.has(`${p.line.uuid}:${p.edit}`));
            if (!change) return;
            seen.add(`${change.line.uuid}:${change.edit}`);
            try {
                await this.#sendOne(change);
            } catch (e) {
                if (!(e instanceof Refused)) throw e;
                if (this.find(change.line.uuid)?.edit !== change.edit) continue;
                const conflict = e.status === 409;
                if (conflict && change.delete && !e.current) this.remove(change.line.uuid);
                else this.put({ ...change, problem: e.message, theirs: e.current, conflict });
            }
        }
    }
    async #sendOne(change) {
        const { uuid } = change.line;
        const line = (bill) => bill?.items.flatMap((item) => item.lines).find((l) => l.uuid === uuid);
        let bill = null;
        if (!change.delete) bill = await this.remote.save(change);
        else {
            // A line deleted before its first send was confirmed may or may not have reached the server.
            let known = change.base;
            if (known === null) { const now = await this.remote.bill(change.billId); this.store.saveBill(now); known = line(now)?.revision ?? null; }
            if (known !== null) bill = await this.remote.delete(change, known);
        }
        if (bill) this.store.saveBill(bill);
        const now = this.find(uuid);
        if (!now) return;
        if (now.edit === change.edit) this.remove(uuid);
        // Edited again while sending: the newer version is based on what the server just stored.
        else this.put({ ...now, base: line(bill)?.revision ?? null });
    }
}
