// Run with: node --test tests/js
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { Offline, Refused, Sync, cleaned, shownLines, typeKey } from '../../resources/js/mobile/sync.js';

const type = (keys, field = 'length', start = '') => [...keys].reduce((v, k, i) => typeKey(v, k, field, i === 0), start);
const line = { uuid: 'u1', revision: null, location: 'Lobby', count: '2', length: '', width: '', height: '', basis: 'auto' };

function setup() {
    let rows = [];
    const lines = new Map();
    const server = { online: true, loseReply: false, during: null, refuse: null };
    const bill = () => ({ id: 1, items: [{ id: 7, lines: [...lines.values()] }] });
    const check = () => { if (!server.online) throw new Offline(); if (server.refuse) throw server.refuse; const run = server.during; server.during = null; run?.(); };
    const reply = () => { if (server.loseReply) { server.loseReply = false; throw new Offline(); } return bill(); };
    const remote = {
        bill: async () => { check(); return reply(); },
        save: async (p) => {
            check();
            const now = lines.get(p.line.uuid);
            if (!now) { if (p.base !== null) throw new Refused(409, 'Deleted'); lines.set(p.line.uuid, { ...p.line, revision: 1 }); }
            else if (now.count !== p.line.count) { if (p.base !== now.revision) throw new Refused(409, 'Changed', now); lines.set(p.line.uuid, { ...p.line, revision: now.revision + 1 }); }
            return reply();
        },
        delete: async (p, revision) => { check(); const now = lines.get(p.line.uuid); if (now && now.revision !== revision) throw new Refused(409, 'Changed', now); lines.delete(p.line.uuid); return reply(); },
    };
    const sync = new Sync({ read: () => structuredClone(rows), write: (all) => { rows = structuredClone(all); }, saveBill() {} }, remote);
    return { sync, server, lines, states: () => shownLines(bill().items[0], sync.pending()).map((s) => s.state) };
}

test('number pad', () => {
    assert.equal(type('3.125'), '3.125'); assert.equal(type('.5'), '0.5'); assert.equal(type('05'), '5'); assert.equal(type('7', 'length', '12'), '7');
    assert.equal(type('2-', 'count'), '-2'); assert.equal(type('2-', 'width'), '2'); assert.equal(type('999999'), '99999'); assert.equal(type('1.12345', 'count'), '1.1234');
    assert.deepEqual([cleaned({ ...line, count: '-', length: '2.' }).count, cleaned({ ...line, length: '2.' }).length], ['0', '2']);
});
test('entries wait offline and are sent once', async () => {
    const { sync, server, lines, states } = setup();
    server.online = false; sync.save(1, 7, line); sync.save(1, 7, { ...line, count: '3' });
    await assert.rejects(sync.send(), Offline); assert.deepEqual(states(), ['waiting']);
    server.online = true; await Promise.all([sync.send(), sync.send()]);
    assert.deepEqual([...lines.values()].map((l) => [l.count, l.revision]), [['3', 1]]); assert.deepEqual(states(), ['saved']);
});
test('a lost reply does not duplicate the line', async () => {
    const { sync, server, lines } = setup();
    server.loseReply = true; sync.save(1, 7, line); await assert.rejects(sync.send(), Offline); await sync.send();
    assert.equal(lines.size, 1); assert.equal(sync.pending().length, 0);
});
test('an edit made while sending is not lost', async () => {
    const { sync, server, lines } = setup();
    sync.save(1, 7, line); server.during = () => sync.save(1, 7, { ...line, count: '9' }); await sync.send();
    assert.deepEqual([lines.get('u1').count, lines.get('u1').revision, sync.pending().length], ['9', 2, 0]);
});
test('a conflict asks which version to keep', async () => {
    const { sync, lines, states } = setup();
    lines.set('u1', { ...line, count: '5', revision: 4 }); sync.save(1, 7, { ...line, count: '8', revision: 3 }); await sync.send(); await sync.send();
    assert.deepEqual([lines.get('u1').count, states()], ['5', ['attention']]);
    sync.keepMine(sync.find('u1')); await sync.send(); assert.equal(lines.get('u1').count, '8');
});
test('deleting works before and after sending, with undo', async () => {
    const { sync, server, lines, states } = setup();
    server.loseReply = true; sync.save(1, 7, line); await assert.rejects(sync.send(), Offline);
    sync.delete(1, 7, line); assert.deepEqual(states(), []); await sync.send(); assert.equal(lines.size, 0);
    sync.undoDelete(1, 7, line, 'new'); await sync.send(); assert.equal(lines.get('new').location, 'Lobby');
});
test('refused entries stay on the phone', async () => {
    const { sync, server, lines } = setup();
    server.refuse = new Refused(422, 'Only a draft RA bill can be edited.'); sync.save(1, 7, line); await sync.send();
    assert.equal(sync.find('u1').problem, 'Only a draft RA bill can be edited.');
    server.refuse = null; sync.retry(sync.find('u1')); await sync.send(); assert.equal(lines.size, 1);
});
